<?php

namespace DogByteMarketing\User_Notifications\Backend;

use DogByteMarketing\User_Notifications\Admin_Notifications;
use DogByteMarketing\User_Notifications\Notifications;
use DogByteMarketing\User_Notifications\Utils;

class Notification_Hooks {

  /**
   * Prefix on the post slug of every admin notification saved by other plugins.
   *
   * It stops WordPress from renaming reserved slugs such as "feed", which would break the lookup.
   *
   * @var string
   */
  const SLUG_PREFIX = 'admin-';

  /**
   * Init
   *
   * @return void
   */
  public function init() {
    add_action('add_admin_notification_dbm', array($this, 'add_notification'));
    add_action('remove_admin_notification_dbm', array($this, 'remove_notification'));
    add_action('update_admin_notification_dbm', array($this, 'update_notification'));
    add_filter('get_admin_notification_dbm', array($this, 'get_notification'), 10, 2);
  }

  /**
   * Action callback that stores one notification for admins.
   *
   * Other plugins call do_action('add_admin_notification_dbm', $notification).
   *
   * @param  array $notification Needs plugin, id and title. message, url and time are optional.
   * @return void
   */
  public function add_notification($notification) {
    // Other plugins add items through this action. This setting turns that off without touching this plugin's own notices.
    if (Utils::get_option('advanced', 'disable_third_party')) {
      return;
    }

    $item = Notifications::prepare_notification($notification);

    if (!$item) {
      return;
    }

    $slug = self::get_slug($item['plugin'], $item['id']);

    // Plugin + id is the post slug, so the same pair is only ever stored once.
    if (self::find_post_id($slug)) {
      return;
    }

    $post = array(
      'post_type'    => Admin_Notifications::POST_TYPE,
      'post_status'  => 'publish',
      'post_name'    => $slug,
      'post_title'   => $item['title'],
      'post_content' => $item['message'],
      'meta_input'   => array(Admin_Notifications::URL_META => $item['url']),
    );

    // A future date would make WordPress schedule the post instead of publishing it.
    if ($item['time']) {
      $post['post_date'] = wp_date('Y-m-d H:i:s', min($item['time'], time()));
    }

    // wp_insert_post() expects slashed data.
    wp_insert_post(wp_slash($post));

    Admin_Notifications::clear_cache();
  }

  /**
   * Action callback that removes one stored notification for every admin.
   *
   * Other plugins call do_action('remove_admin_notification_dbm', array('plugin' => '...', 'id' => '...')).
   *
   * @param  array $notification Needs plugin and id.
   * @return void
   */
  public function remove_notification($notification) {
    if (!is_array($notification) || !isset($notification['plugin'], $notification['id'])) {
      return;
    }

    // The lookup is limited to this post type, so nothing else can be deleted.
    $post_id = self::find_post_id(self::get_slug(sanitize_key($notification['plugin']), sanitize_key($notification['id'])));

    if (!$post_id) {
      return;
    }

    wp_delete_post($post_id, true);

    Admin_Notifications::clear_cache();
  }

  /**
   * Filter callback that returns one stored notification.
   *
   * Other plugins call apply_filters('get_admin_notification_dbm', null, array('plugin' => '...', 'id' => '...')).
   * A filter is used because an action cannot return anything.
   *
   * @param  mixed $notification The value returned when nothing is found.
   * @param  array $args         Needs plugin and id.
   * @return mixed Array with plugin, id, title, message, url and time, or the value passed in.
   */
  public function get_notification($notification, $args) {
    if (!is_array($args) || !isset($args['plugin'], $args['id'])) {
      return $notification;
    }

    $plugin  = sanitize_key($args['plugin']);
    $id      = sanitize_key($args['id']);
    $post_id = self::find_post_id(self::get_slug($plugin, $id));

    if (!$post_id) {
      return $notification;
    }

    $item = Admin_Notifications::format_notification(get_post($post_id));

    // Developers know it by the plugin + id they added it with, not the post ID.
    $item['plugin'] = $plugin;
    $item['id']     = $id;

    return $item;
  }

  /**
   * Action callback that updates one stored notification for every admin.
   *
   * Other plugins call do_action('update_admin_notification_dbm', $notification). Only the fields passed in are changed.
   *
   * @param  array $notification Needs plugin and id. title, message, url and time are optional.
   * @return void
   */
  public function update_notification($notification) {
    if (!is_array($notification) || !isset($notification['plugin'], $notification['id'])) {
      return;
    }

    $plugin  = sanitize_key($notification['plugin']);
    $id      = sanitize_key($notification['id']);
    $post_id = self::find_post_id(self::get_slug($plugin, $id));

    // Updating never creates a notification. The add action does that.
    if (!$post_id) {
      return;
    }

    $changes = array_intersect_key($notification, array_flip(array('title', 'message', 'url', 'time')));

    // Running the merged result through the same cleaning as the add action keeps the rules in one place.
    $item = Notifications::prepare_notification(array_merge(Admin_Notifications::format_notification(get_post($post_id)), $changes, array(
      'plugin' => $plugin,
      'id'     => $id,
    )));

    if (!$item) {
      return;
    }

    $post = array(
      'ID'           => $post_id,
      'post_title'   => $item['title'],
      'post_content' => $item['message'],
      'meta_input'   => array(Admin_Notifications::URL_META => $item['url']),
    );

    // A future date would make WordPress schedule the post instead of publishing it.
    if (isset($changes['time']) && $item['time']) {
      $time = min($item['time'], time());

      $post['post_date']     = wp_date('Y-m-d H:i:s', $time);
      $post['post_date_gmt'] = gmdate('Y-m-d H:i:s', $time);
    }

    // wp_update_post() expects slashed data.
    wp_update_post(wp_slash($post));

    Admin_Notifications::clear_cache();
  }

  /**
   * Post slug for a plugin + notification id.
   *
   * The prefix stops WordPress from renaming reserved slugs such as "feed", which would break the lookup.
   *
   * @param  string $plugin Plugin slug.
   * @param  string $id     Notification id.
   * @return string
   */
  private static function get_slug($plugin, $id) {
    return substr(self::SLUG_PREFIX . Notifications::storage_id($plugin, $id), 0, 190);
  }

  /**
   * Find a stored notification by its slug.
   *
   * @param  string $slug Notification slug.
   * @return int Post ID or 0.
   */
  private static function find_post_id($slug) {
    $ids = get_posts(array(
      'post_type'      => Admin_Notifications::POST_TYPE,
      'post_status'    => 'any',
      'name'           => $slug,
      'posts_per_page' => 1,
      'fields'         => 'ids',
      'no_found_rows'  => true,
    ));

    return $ids ? (int) $ids[0] : 0;
  }

}

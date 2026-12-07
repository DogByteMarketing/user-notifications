<?php

namespace DogByteMarketing\User_Notifications\Frontend;

use DogByteMarketing\User_Notifications\Notifications;
use DogByteMarketing\User_Notifications\Utils;

class Notification_Hooks {

  /**
   * Post type the notification panel already reads.
   *
   * @var string
   */
  const POST_TYPE = 'user_notification';

  /**
   * Post meta key that limits a notification to one user. The panel already uses it.
   *
   * @var string
   */
  const USER_META = '_user_id';

  /**
   * Post meta key for the notification link.
   *
   * @var string
   */
  const URL_META = '_notification_url';

  /**
   * Prefix on the post slug of every notification saved by other plugins.
   *
   * It keeps these apart from notifications created by hand, and stops WordPress from renaming reserved slugs such as "feed".
   *
   * @var string
   */
  const SLUG_PREFIX = 'dbm-';

  /**
   * Init
   *
   * @return void
   */
  public function init() {
    add_action('add_user_notification_dbm', array($this, 'add_notification'));
    add_action('update_user_notification_dbm', array($this, 'update_notification'));
    add_action('remove_user_notification_dbm', array($this, 'remove_notification'));
    add_filter('get_user_notification_dbm', array($this, 'get_notification'), 10, 2);
  }

  /**
   * Saved notifications the current visitor can see, newest first.
   *
   * @return array
   */
  public static function get_saved_notifications() {
    $posts = get_posts(array(
      'post_type'      => self::POST_TYPE,
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'orderby'        => 'date',
      'order'          => 'DESC',
    ));

    $current_user_id = get_current_user_id();
    $saved           = array();

    foreach ($posts as $post) {
      if (0 !== strpos($post->post_name, self::SLUG_PREFIX)) {
        continue;
      }

      $parts = self::parse_slug($post->post_name);

      if (!$parts) {
        continue;
      }

      $user_id = (int) get_post_meta($post->ID, self::USER_META, true);

      // A notification meant for one user must never show for anyone else.
      if ($user_id && $user_id !== $current_user_id) {
        continue;
      }

      $item = self::format_notification($post);

      // The panel and the dismiss logic know it by plugin + id, not the post ID.
      $item['plugin'] = $parts['plugin'];
      $item['id']     = $parts['id'];

      $saved[] = $item;
    }

    return $saved;
  }

  /**
   * Action callback that saves one notification for the front end.
   *
   * Other plugins call do_action('add_user_notification_dbm', $notification).
   *
   * @param  array $notification Needs plugin, id and title. message, url, time and user_id are optional.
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

    $user_id = 0;

    if (isset($notification['user_id'])) {
      $user_id = absint($notification['user_id']);

      // A notification meant for one user must never fall back to showing for everyone.
      if (!$user_id || !Utils::get_option('privacy', 'user_targeting') || !get_userdata($user_id)) {
        return;
      }
    }

    $slug = self::get_slug($item['plugin'], $item['id']);

    // Plugin + id is the post slug, so the same pair is only ever saved once.
    if (self::find_post_id($slug)) {
      return;
    }

    $post = array(
      'post_type'    => self::POST_TYPE,
      'post_status'  => 'publish',
      'post_name'    => $slug,
      'post_title'   => $item['title'],
      'post_content' => $item['message'],
    );

    $post['meta_input'] = array(self::URL_META => $item['url']);

    if ($user_id) {
      $post['meta_input'][self::USER_META] = $user_id;
    }

    // A future date would make WordPress schedule the post instead of publishing it.
    if ($item['time']) {
      $post['post_date'] = wp_date('Y-m-d H:i:s', min($item['time'], time()));
    }

    // wp_insert_post() expects slashed data.
    wp_insert_post(wp_slash($post));
  }

  /**
   * Action callback that updates one saved notification.
   *
   * Other plugins call do_action('update_user_notification_dbm', $notification). Only the fields passed in are changed.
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
    $item = Notifications::prepare_notification(array_merge(self::format_notification(get_post($post_id)), $changes, array(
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
      'meta_input'   => array(self::URL_META => $item['url']),
    );

    // A future date would make WordPress schedule the post instead of publishing it.
    if (isset($changes['time']) && $item['time']) {
      $time = min($item['time'], time());

      $post['post_date']     = wp_date('Y-m-d H:i:s', $time);
      $post['post_date_gmt'] = gmdate('Y-m-d H:i:s', $time);
    }

    // wp_update_post() expects slashed data.
    wp_update_post(wp_slash($post));
  }

  /**
   * Action callback that removes one saved notification.
   *
   * Other plugins call do_action('remove_user_notification_dbm', array('plugin' => '...', 'id' => '...')).
   *
   * @param  array $notification Needs plugin and id.
   * @return void
   */
  public function remove_notification($notification) {
    if (!is_array($notification) || !isset($notification['plugin'], $notification['id'])) {
      return;
    }

    // The slug prefix means notifications created by hand are never matched.
    $post_id = self::find_post_id(self::get_slug(sanitize_key($notification['plugin']), sanitize_key($notification['id'])));

    if (!$post_id) {
      return;
    }

    wp_delete_post($post_id, true);
  }

  /**
   * Filter callback that returns one saved notification.
   *
   * Other plugins call apply_filters('get_user_notification_dbm', null, array('plugin' => '...', 'id' => '...')).
   * A filter is used because an action cannot return anything.
   *
   * @param  mixed $notification The value returned when nothing is found.
   * @param  array $args         Needs plugin and id.
   * @return mixed Array with plugin, id, title, message, url, time and user_id, or the value passed in.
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

    $item = self::format_notification(get_post($post_id));

    // Developers know it by the plugin + id they added it with, not the post ID.
    $item['plugin'] = $plugin;
    $item['id']     = $id;

    return $item;
  }

  /**
   * Turn a saved post into a notification array.
   *
   * @param  \WP_Post $post Saved notification post.
   * @return array
   */
  private static function format_notification($post) {
    return array(
      'id'      => (int) $post->ID,
      'title'   => $post->post_title,
      'message' => $post->post_content,
      'url'     => (string) get_post_meta($post->ID, self::URL_META, true),
      'time'    => (int) get_post_timestamp($post),
      'user_id' => (int) get_post_meta($post->ID, self::USER_META, true),
    );
  }

  /**
   * Post slug for a plugin + notification id.
   *
   * The prefix keeps these apart from notifications created by hand, and stops WordPress from renaming reserved slugs such as "feed".
   *
   * @param  string $plugin Plugin slug.
   * @param  string $id     Notification id.
   * @return string
   */
  private static function get_slug($plugin, $id) {
    return substr(self::SLUG_PREFIX . Notifications::storage_id($plugin, $id), 0, 190);
  }

  /**
   * Plugin and id from a saved post slug.
   *
   * @param  string $slug Post slug.
   * @return array|null
   */
  private static function parse_slug($slug) {
    if (0 !== strpos($slug, self::SLUG_PREFIX)) {
      return null;
    }

    $parts = explode('--', substr($slug, strlen(self::SLUG_PREFIX)), 2);

    if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
      return null;
    }

    return array(
      'plugin' => $parts[0],
      'id'     => $parts[1],
    );
  }

  /**
   * Find a saved notification by its slug.
   *
   * @param  string $slug Notification slug.
   * @return int Post ID or 0.
   */
  private static function find_post_id($slug) {
    $ids = get_posts(array(
      'post_type'      => self::POST_TYPE,
      'post_status'    => 'any',
      'name'           => $slug,
      'posts_per_page' => 1,
      'fields'         => 'ids',
      'no_found_rows'  => true,
    ));

    return $ids ? (int) $ids[0] : 0;
  }

}

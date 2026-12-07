<?php

namespace DogByteMarketing\User_Notifications;

class Admin_Notifications {

  /**
   * Post type that stores notifications meant for admins only.
   *
   * WordPress limits post type names to 20 characters.
   *
   * @var string
   */
  const POST_TYPE = 'user_admin_notice';

  /**
   * Post meta key for the notification link.
   *
   * @var string
   */
  const URL_META = '_notification_url';

  /**
   * User meta key for the admin notification ids an admin marked read.
   *
   * @var string
   */
  const READ_META = '_read_admin_notifications';

  /**
   * How many days a notification is kept.
   *
   * @var int
   */
  const MAX_AGE_DAYS = 30;

  /**
   * Transient that limits the cleanup to once a day.
   *
   * @var string
   */
  const CLEANUP_TRANSIENT = 'user_notifications_admin_cleanup';

  /**
   * Notifications loaded during this request.
   *
   * @var array|null
   */
  private static $notifications = null;

  /**
   * Init
   *
   * @return void
   */
  public function init() {
    add_action('init', array($this, 'register_post_type'));
    add_action('admin_init', array($this, 'cleanup_old_notifications'));
    add_action('wp_ajax_user_notifications_mark_read', array($this, 'mark_notification_read'));
    add_action('wp_ajax_user_notifications_mark_all_read', array($this, 'mark_all_notifications_read'));
  }

  /**
   * Register the post type. It is not public so visitors and regular users can never reach it.
   *
   * @return void
   */
  public function register_post_type() {
    register_post_type(self::POST_TYPE, array(
      'label'     => __('Admin Notifications', 'user-notifications'),
      'public'    => false,
      'show_ui'   => false,
      'rewrite'   => false,
      'query_var' => false,
      'supports'  => array('title', 'editor'),
    ));
  }

  /**
   * Whether the current user can see admin notifications.
   *
   * @return bool
   */
  public static function user_can_view() {
    return current_user_can('manage_options');
  }

  /**
   * Delete notifications older than the keep time. Runs at most once a day.
   *
   * @return void
   */
  public function cleanup_old_notifications() {
    if (!self::user_can_view() || get_transient(self::CLEANUP_TRANSIENT)) {
      return;
    }

    set_transient(self::CLEANUP_TRANSIENT, 1, DAY_IN_SECONDS);

    $old_ids = get_posts(array(
      'post_type'      => self::POST_TYPE,
      'post_status'    => 'any',
      'posts_per_page' => -1,
      'fields'         => 'ids',
      'date_query'     => array(
        array('before' => self::MAX_AGE_DAYS . ' days ago'),
      ),
    ));

    foreach ($old_ids as $old_id) {
      wp_delete_post($old_id, true);
    }
  }

  /**
   * Stored admin notifications, newest first.
   *
   * @return array
   */
  public static function get_notifications() {
    if (null !== self::$notifications) {
      return self::$notifications;
    }

    $posts = get_posts(array(
      'post_type'      => self::POST_TYPE,
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'orderby'        => 'date',
      'order'          => 'DESC',
    ));

    self::$notifications = array();

    foreach ($posts as $post) {
      self::$notifications[] = self::format_notification($post);
    }

    return self::$notifications;
  }

  /**
   * Forget the notifications loaded during this request, so the next read sees changes made by the hooks.
   *
   * @return void
   */
  public static function clear_cache() {
    self::$notifications = null;
  }

  /**
   * Turn a stored post into a notification array.
   *
   * @param  \WP_Post $post Stored notification post.
   * @return array
   */
  public static function format_notification($post) {
    return array(
      'id'      => (int) $post->ID,
      'title'   => $post->post_title,
      'message' => $post->post_content,
      'url'     => (string) get_post_meta($post->ID, self::URL_META, true),
      'time'    => (int) get_post_timestamp($post),
    );
  }

  /**
   * Admin notification ids the current user has marked read.
   *
   * @return array
   */
  public static function get_read_ids() {
    if (!is_user_logged_in()) {
      return array();
    }

    $stored = get_user_meta(get_current_user_id(), self::READ_META, true);

    if (!is_array($stored)) {
      return array();
    }

    return array_values(array_unique(array_filter(array_map('absint', $stored))));
  }

  /**
   * Admin notifications the current user has not marked read.
   *
   * @return int
   */
  public static function count_unread() {
    $read_ids = self::get_read_ids();
    $count    = 0;

    foreach (self::get_notifications() as $notification) {
      if (!in_array($notification['id'], $read_ids, true)) {
        $count++;
      }
    }

    return $count;
  }

  /**
   * Ajax callback for marking one admin notification read.
   *
   * @return void
   */
  public function mark_notification_read() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

    if (!wp_verify_nonce($nonce, 'user-notifications-nonce')) {
      Utils::send_error(__('Authentication failed.', 'user-notifications'), 401);
    }

    if (!self::user_can_view()) {
      Utils::send_error(__('Authentication failed.', 'user-notifications'), 403);
    }

    $id = isset($_POST['id']) && is_string($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;

    if (!$id || !in_array($id, wp_list_pluck(self::get_notifications(), 'id'), true)) {
      Utils::send_error(__('Notification not found.', 'user-notifications'), 404);
    }

    self::store_read_ids(array($id));

    Utils::send_success(__('Notification marked as read.', 'user-notifications'));
  }

  /**
   * Ajax callback for marking every admin notification read.
   *
   * @return void
   */
  public function mark_all_notifications_read() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

    if (!wp_verify_nonce($nonce, 'user-notifications-nonce')) {
      Utils::send_error(__('Authentication failed.', 'user-notifications'), 401);
    }

    if (!self::user_can_view()) {
      Utils::send_error(__('Authentication failed.', 'user-notifications'), 403);
    }

    self::store_read_ids(wp_list_pluck(self::get_notifications(), 'id'));

    Utils::send_success(__('Your notifications have been marked as read.', 'user-notifications'));
  }

  /**
   * Store the ids the current user has marked read.
   *
   * Ids of notifications that no longer exist are dropped so the list cannot grow forever.
   *
   * @param  array $ids Notification ids.
   * @return void
   */
  private static function store_read_ids($ids) {
    $existing = wp_list_pluck(self::get_notifications(), 'id');
    $stored   = array_values(array_unique(array_intersect(array_merge(self::get_read_ids(), $ids), $existing)));

    update_user_meta(get_current_user_id(), self::READ_META, $stored);
  }

}

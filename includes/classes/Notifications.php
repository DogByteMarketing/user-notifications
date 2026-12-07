<?php

namespace DogByteMarketing\User_Notifications;

class Notifications {

  /**
   * User meta key for dismissed notification ids.
   *
   * @var string
   */
  const DISMISSED_META = '_dismissed_user_notifications';

  /**
   * Guest cookie that stores dismissed notification ids.
   *
   * @var string
   */
  const DISMISSED_COOKIE = 'user_notifications_dismissed';

  /**
   * How long the guest cookie lasts.
   *
   * @var int
   */
  const COOKIE_TTL = YEAR_IN_SECONDS;

  /**
   * Cap stored ids so meta and the cookie stay small.
   *
   * @var int
   */
  const DISMISSED_LIMIT = 50;

  /**
   * Init
   *
   * @return void
   */
  public function init() {
    add_action('wp_ajax_user_notifications_dismiss', array($this, 'dismiss_notification'));
    add_action('wp_ajax_nopriv_user_notifications_dismiss', array($this, 'dismiss_notification'));
    add_action('wp_ajax_user_notifications_dismiss_all', array($this, 'dismiss_all_notifications'));
    add_action('wp_ajax_nopriv_user_notifications_dismiss_all', array($this, 'dismiss_all_notifications'));
  }

  /**
   * Saved frontend notifications from other plugins.
   *
   * @return array
   */
  public static function get_notifications() {
    static $cache = null;

    if (null !== $cache) {
      return $cache;
    }

    // Other plugins add items through the actions. This setting turns that off without touching this plugin's own notices.
    if (Utils::get_option('advanced', 'disable_third_party')) {
      $cache = array();

      return $cache;
    }

    $prepared = array();
    $seen     = array();

    foreach (Frontend\Notification_Hooks::get_saved_notifications() as $notification) {
      $item = self::prepare_notification($notification);

      if (!$item) {
        continue;
      }

      // Plugin + id is the unique key, so two plugins can reuse the same id.
      $key = self::storage_id($item['plugin'], $item['id']);

      if (isset($seen[$key])) {
        continue;
      }

      $seen[$key] = true;
      $prepared[] = $item;
    }

    $cache = $prepared;

    return $cache;
  }

  /**
   * Saved frontend notifications the current visitor has not dismissed.
   *
   * @return array
   */
  public static function get_visible_notifications() {
    $dismissed = self::get_dismissed_ids();
    $visible   = array();

    foreach (self::get_notifications() as $notification) {
      if (!in_array(self::storage_id($notification['plugin'], $notification['id']), $dismissed, true)) {
        $visible[] = $notification;
      }
    }

    return $visible;
  }

  /**
   * Ids this visitor has dismissed.
   *
   * Logged-in users are stored on the account. Guests are stored in the cookie.
   *
   * @return array
   */
  public static function get_dismissed_ids() {
    if (is_user_logged_in()) {
      $stored = get_user_meta(get_current_user_id(), self::DISMISSED_META, true);
      $ids    = is_array($stored) ? $stored : array();
    } else {
      $ids = self::get_cookie_ids();
    }

    return self::sanitize_ids($ids);
  }

  /**
   * Ajax callback for dismissing one hooked notification.
   *
   * @return void
   */
  public function dismiss_notification() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

    if (!wp_verify_nonce($nonce, 'user-notifications-nonce')) {
      Utils::send_error(__('Authentication failed.', 'user-notifications'), 401);
    }

    $id = isset($_POST['id']) && is_string($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';

    if (!$id || !self::is_registered_id($id)) {
      Utils::send_error(__('Notification not found.', 'user-notifications'), 404);
    }

    self::store_dismissed_ids(array($id));

    Utils::send_success(__('Notification dismissed.', 'user-notifications'));
  }

  /**
   * Ajax callback for dismissing every visible frontend notification from other plugins.
   *
   * @return void
   */
  public function dismiss_all_notifications() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

    if (!wp_verify_nonce($nonce, 'user-notifications-nonce')) {
      Utils::send_error(__('Authentication failed.', 'user-notifications'), 401);
    }

    $ids = array();

    foreach (self::get_visible_notifications() as $notification) {
      $ids[] = self::storage_id($notification['plugin'], $notification['id']);
    }

    if ($ids) {
      self::store_dismissed_ids($ids);
    }

    Utils::send_success(__('Notification dismissed.', 'user-notifications'));
  }

  /**
   * Clean one notification from another plugin. Returns an empty array when it is not valid.
   *
   * @param  mixed $notification Raw filter or action item.
   * @return array
   */
  public static function prepare_notification($notification) {
    if (!is_array($notification)) {
      return array();
    }

    $plugin = isset($notification['plugin']) ? sanitize_key($notification['plugin']) : '';
    $id     = isset($notification['id']) ? sanitize_key($notification['id']) : '';
    $title  = isset($notification['title']) ? sanitize_text_field($notification['title']) : '';

    // Plugin slug is required so two developers cannot collide on the same id.
    if (!$plugin || !$id || '' === $title) {
      return array();
    }

    $message = isset($notification['message']) ? wp_kses_post($notification['message']) : '';
    $url     = isset($notification['url']) ? esc_url_raw($notification['url']) : '';
    $time    = isset($notification['time']) ? absint($notification['time']) : 0;

    return array(
      'plugin'  => $plugin,
      'id'      => $id,
      'title'   => $title,
      'message' => $message,
      'url'     => $url,
      'time'    => $time,
    );
  }

  /**
   * Unique key for one notification from one plugin.
   *
   * Double hyphen keeps plugin and id apart even when either side has hyphens.
   *
   * @param  string $plugin Plugin slug.
   * @param  string $id     Notification id.
   * @return string
   */
  public static function storage_id($plugin, $id) {
    return sanitize_key($plugin) . '--' . sanitize_key($id);
  }

  /**
   * Whether a plugin currently registered this storage id.
   *
   * @param  string $id Storage id (plugin--notification-id).
   * @return bool
   */
  private static function is_registered_id($id) {
    foreach (self::get_notifications() as $notification) {
      if (self::storage_id($notification['plugin'], $notification['id']) === $id) {
        return true;
      }
    }

    return false;
  }

  /**
   * Store dismissed ids for the current visitor.
   *
   * Logged-in users are stored on the account. Guests are stored in the cookie.
   *
   * @param  array $ids Notification ids.
   * @return void
   */
  private static function store_dismissed_ids($ids) {
    $stored = self::limit_ids(array_merge(self::get_dismissed_ids(), $ids));

    if (is_user_logged_in()) {
      update_user_meta(get_current_user_id(), self::DISMISSED_META, $stored);
      return;
    }

    $value   = implode(',', $stored);
    $options = array(
      'expires'  => time() + self::COOKIE_TTL,
      'path'     => COOKIEPATH ? COOKIEPATH : '/',
      'secure'   => is_ssl(),
      'httponly' => true,
      'samesite' => 'Lax',
    );

    if (COOKIE_DOMAIN) {
      $options['domain'] = COOKIE_DOMAIN;
    }

    setcookie(self::DISMISSED_COOKIE, $value, $options);

    $_COOKIE[self::DISMISSED_COOKIE] = $value;
  }

  /**
   * Dismissed ids from the guest cookie.
   *
   * @return array
   */
  private static function get_cookie_ids() {
    if (!isset($_COOKIE[self::DISMISSED_COOKIE]) || !is_string($_COOKIE[self::DISMISSED_COOKIE])) {
      return array();
    }

    $raw = sanitize_text_field(wp_unslash($_COOKIE[self::DISMISSED_COOKIE]));

    if ('' === $raw) {
      return array();
    }

    return self::sanitize_ids(explode(',', $raw));
  }

  /**
   * Sanitize a list of notification ids.
   *
   * @param  array $ids Raw ids.
   * @return array
   */
  private static function sanitize_ids($ids) {
    $clean = array();

    if (!is_array($ids)) {
      return $clean;
    }

    foreach ($ids as $id) {
      $id = sanitize_key($id);

      if ($id) {
        $clean[] = $id;
      }
    }

    return array_values(array_unique($clean));
  }

  /**
   * Keep the newest ids when the list grows past the cap.
   *
   * @param  array $ids Notification ids.
   * @return array
   */
  private static function limit_ids($ids) {
    $ids = self::sanitize_ids($ids);

    if (count($ids) > self::DISMISSED_LIMIT) {
      $ids = array_slice($ids, -1 * self::DISMISSED_LIMIT);
    }

    return $ids;
  }

}

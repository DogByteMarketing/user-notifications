<?php

namespace DogByteMarketing\User_Notifications;

class Dependency_Loader {

  /**
	 * Full path and filename of plugin.
	 *
	 * @var string $version Full path and filename of plugin.
	 */
  private $plugin;

	/**
	 * The version of this plugin.
	 *
	 * @var   string $version The current version of this plugin.
	 */
	private $version;
  
  /**
   * __construct
   *
   * @return void
   */
  public function __construct($plugin, $version) {
    $this->plugin  = $plugin;
    $this->version = $version;
  }
  
  /**
   * Init
   *
   * @return void
   */
  public function init() {
    $this->load_notifications();
    $this->load_frontend();
    $this->load_backend();
  }

  /**
   * Load notification hooks
   *
   * Loaded even when frontend notifications are disabled so the admin bell still works.
   *
   * @return void
   */
  public function load_notifications() {
    $notifications = new Notifications();
    $notifications->init();

    $admin_notifications = new Admin_Notifications();
    $admin_notifications->init();

    $backend_notification_hooks = new Backend\Notification_Hooks();
    $backend_notification_hooks->init();

    $frontend_notification_hooks = new Frontend\Notification_Hooks();
    $frontend_notification_hooks->init();
  }
  
  /**
   * Load Frontend
   *
   * @return void
   */
  public function load_frontend() {
    $frontend_loader = new Frontend_Loader($this->plugin, $this->version);
    $frontend_loader->init();
  }
  
  /**
   * Load Backend
   *
   * @return void
   */
  public function load_backend() {
    $backend_loader = new Backend_Loader($this->plugin, $this->version);
    $backend_loader->init();
  }
  
}
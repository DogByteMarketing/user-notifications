=== User Notifications ===
Contributors: dogbytemarketing
Tags: notifications, alerts, marketing, user engagement, woocommerce
Tested up to: 7.1
Stable tag: 1.2.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Easily display a notification bell with a badge count in your WordPress menu to notify users of new updates, promotions, and more.


== Description ==

User Notifications lets you seamlessly inform WordPress & WooCommerce users about updates, sales, and more via the site navigation menu. You can add a notification menu easily by using the [notifications_dogbytemarketing] shortcode to inject a notification bell into your menu. The bell displays a badge when new notifications are available, ensuring users never miss an update. If you use something other than BootStrap icons, you can do [notifications_dogbytemarketing class="your-icon-class"] to use your own icons. You can also use the "class_container" attribute to add additional classes to the notification-container element.

This plugin is ideal for websites and WooCommerce stores looking to improve user engagement and streamline notification delivery.


## Features

* Supports WooCommerce
* Send notifications when a WooCommerce order is completed (shipped)
* Custom post type for creating and managing notifications.
* Integration with WordPress menus using a shortcode.
* Dynamic badge to highlight unread notifications.
* Sidebar notifications for detailed views of messages.
* Clean and modern design with customizable icons and styles.
* Privacy settings
* Admin toolbar bell for notifications from other plugins, shown to administrators only, in wp-admin and on the frontend wherever the toolbar shows
* Action for other plugins to add notifications for administrators, saved in the database and removed after 30 days
* Actions and filters for other plugins to add, update, get, and remove frontend notifications, saved in the database
* Allows other plugins to integrate with User Notifications and send custom notifications, with an optional setting to disable notifications from external plugins.
* Mark one notification as read, or mark all as read
* Relative time on notification rows

Want to help? Submit a PR on [Github](https://github.com/DogByteMarketing/user-notifications/).


## Roadmap

* Add ability to manually send notifications to individual users
* EDD integration


## For developers

Other plugins can add their own notifications when User Notifications is active. If this plugin is not active, nothing runs.

### Admin notifications

Use the `add_admin_notification_dbm` action to add a notification for administrators. It is saved in the database and shown in the admin toolbar bell, next to the username, in wp-admin and on the frontend wherever the toolbar shows. Only users who can `manage_options` see the bell. Each administrator marks notifications read on their own, and the badge shows how many they have not read. When that number is zero, the bell stays and the badge is hidden. Notifications are removed after 30 days.

Each item needs a `plugin` (your plugin slug), an `id`, and a `title`. `message`, `url`, and `time` are optional. `time` is a unix timestamp. If it is left out, the time the notification was added is used. `plugin` and `id` are saved with `sanitize_key`, so use lowercase letters, numbers, hyphens, and underscores. Together they keep a notification from being added twice, and they keep two plugins from colliding on the same `id`, so calling the action again with the same plugin and id does nothing.

    do_action('add_admin_notification_dbm', array(
        'plugin'  => 'my-plugin',
        'id'      => 'update',
        'title'   => 'My Plugin needs attention',
        'message' => 'Optional details.',
        'url'     => admin_url('admin.php?page=my-plugin'),
    ));

Use the `remove_admin_notification_dbm` action with the same plugin and id to remove a notification for every administrator, for example when the problem is fixed. If no notification has that pair, nothing happens.

    do_action('remove_admin_notification_dbm', array(
        'plugin' => 'my-plugin',
        'id'     => 'update',
    ));

Use the `update_admin_notification_dbm` action to change a notification that was already added. It needs `plugin` and `id`. Only the fields you pass (`title`, `message`, `url`, `time`) are changed. Nothing is created if the pair does not exist, so use the add action for that. Administrators who already read the notification keep it marked as read.

    do_action('update_admin_notification_dbm', array(
        'plugin'  => 'my-plugin',
        'id'      => 'update',
        'message' => 'The update is now ready to install.',
    ));

Use the `get_admin_notification_dbm` filter to read a notification. It is a filter because an action cannot return a value. The second argument needs `plugin` and `id`. It returns an array with `plugin`, `id`, `title`, `message`, `url`, and `time`. If nothing is found, it returns the first value you passed in, so pass `null` and check for it.

    $notification = apply_filters('get_admin_notification_dbm', null, array(
        'plugin' => 'my-plugin',
        'id'     => 'update',
    ));

### Frontend notifications

Use the `add_user_notification_dbm` action to add a notification to the notification sidebar. It is saved in the database and shown in the sidebar and the badge for everyone. Every visitor can dismiss it. Logged-in dismissals are saved on the user account, and guest dismissals are saved in the `user_notifications_dismissed` cookie. It stays until it is removed.

Each item needs a `plugin` (your plugin slug), an `id`, and a `title`. `message`, `url`, `time`, and `user_id` are optional. `time` is a unix timestamp. If it is left out, the time the notification was added is used. `plugin` and `id` are saved with `sanitize_key`, so use lowercase letters, numbers, hyphens, and underscores. Together they keep a notification from being added twice, and they keep two plugins from colliding on the same `id`, so calling the action again with the same plugin and id does nothing. The pair is also stored when a visitor dismisses the notification, so keep both stable.

`user_id` shows the notification to that user only. It needs the User Targeting setting under Privacy. If that setting is off or the user does not exist, the notification is not added, so it can never show for everyone by mistake.

    do_action('add_user_notification_dbm', array(
        'plugin'  => 'my-plugin',
        'id'      => 'sale',
        'title'   => 'Spring sale',
        'message' => 'Take 20% off until Friday.',
    ));

Use the `remove_user_notification_dbm` action with the same plugin and id to remove a notification. If no notification has that pair, nothing happens. Notifications you created by hand are never matched.

    do_action('remove_user_notification_dbm', array(
        'plugin' => 'my-plugin',
        'id'     => 'sale',
    ));

Use the `update_user_notification_dbm` action to change a notification that was already added. It needs `plugin` and `id`. Only the fields you pass (`title`, `message`, `url`, `time`) are changed. Nothing is created if the pair does not exist, so use the add action for that. The user it is limited to cannot be changed, so remove it and add it again for that.

    do_action('update_user_notification_dbm', array(
        'plugin'  => 'my-plugin',
        'id'      => 'sale',
        'message' => 'Take 25% off until Friday.',
    ));

Use the `get_user_notification_dbm` filter to read a notification. It is a filter because an action cannot return a value. The second argument needs `plugin` and `id`. It returns an array with `plugin`, `id`, `title`, `message`, `url`, `time`, and `user_id` (`0` when it is for everyone). If nothing is found, it returns the first value you passed in, so pass `null` and check for it.

    $notification = apply_filters('get_user_notification_dbm', null, array(
        'plugin' => 'my-plugin',
        'id'     => 'sale',
    ));

The Advanced setting Disable Third-Party Notifications turns off adding notifications through the add actions.


## GDPR

We are not lawyers and always recommend doing your own compliance research into third party plugins, libraries, ect, as we've seen other plugins not be in compliance with these regulations.

This plugin uses the Bootstrap, BootStrap Icons, and SweetAlert2 3rd party libraries. These libraries are loaded locally to be compliant with data protection regulations.

This plugin collects and stores certain data on your server to ensure proper functionality. This includes:

* Storing plugin settings
* Remembering which notices have been dismissed
* Storing dismissed notification IDs from other plugins in user meta on the logged-in user's account (`_dismissed_user_notifications`)
* Storing notifications that other plugins add for administrators in the database as `user_admin_notice` posts (title, message, link, and time). They are deleted after 30 days. They only contain personal data if the plugin that adds them puts it in the message.
* Storing which admin notifications an administrator has marked read in user meta (`_read_admin_notifications`)
* Storing notifications that other plugins add for the front end in the database as `user_notification` posts (title, message, link, and time). When User Targeting is enabled, one can be linked to a single user ID in post meta (`_user_id`). They stay until the plugin that added them removes them, and they only contain personal data if that plugin puts it in the message.
* For guests, storing those dismissed notification IDs in a first-party cookie named `user_notifications_dismissed`. The cookie lasts one year, stays on this site, and is not shared with other sites. It only remembers which notifications a guest dismissed.


== Installation ==

1. Backup WordPress
1. Upload the plugin files to the `/wp-content/plugins/` directory, or install the plugin through the WordPress plugins screen directly
1. Activate the plugin through the 'Plugins' screen in WordPress


== Screenshots ==

1. Preview
2. General Settings
3. WooCommerce Settings
4. Privacy Settings
5. Advanced Settings


== Changelog ==

= 1.2.0 =
* Added: Actions and filters so other plugins can add, update, get, and remove saved admin and frontend notifications
* Added: Daily cleanup that removes admin notifications older than 30 days
* Added: Required plugin slug on admin and frontend notification hooks so ids cannot collide across plugins
* Updated: Admin toolbar bell also shows on the frontend wherever the admin toolbar shows
* Updated: Admin notifications are marked read per administrator by notification
* Removed: user_notifications_notifications filter for admin and frontend notifications

= 1.1.0 =
* Added: Admin toolbar bell next to the username for notifications from other plugins
* Added: Filter so other plugins can add dismissible notifications to the admin bar and the frontend
* Added: Guest cookie that remembers dismissed frontend notifications from other plugins
* Added: Setting to turn off notifications from other plugins
* Added: Mark one notification as read, and mark all as read
* Added: Relative time on notification rows
* Updated: Notification sidebar layout
* Updated: Tested up to WordPress 7.1

= 1.0.4 =
* Added: Translations
* Added: Shortcode attribute "class_container" in order to add additional classes to the notification-container
* Added: Toggle for disabling automatic adding of "no-scroll" class on click of notification icon as it can conflict with some themes
* Bugfix: Notification bar empty when no notifications
* Bugfix: Settings need to be saved twice after initial install

= 1.0.3 =
* Added: Security enhancements.
* Bugfix: When marking notifications as read, if there's an error it would be stuck on loading icon.

= 1.0.2 =
* Added: Settings to Notifications admin menu
* Added: Enabled setting under general to disable notifications on frontend
* Added: Bootstrap Icon setting under general section
* Added: WooCommerce and Privacy sections
* Added: Order notifications under WooCommerce section
* Added: Read Tracking and User Targeting under privacy section
* Added: SweetAlert2 for nice alerts on setting page (Modified)
* Added: Handling for if order notifications are not enabled then it won't send order notifications
* Updated: Notification bar to have handling notifications for specific users
* Bugfix: Notification expandable if no description
* Replaced: Font Awesome icons with Bootstrap icons since they are lighter than Font Awesome and don't require additional JS


= 1.0.1 =
* Bugfix: Notifications not showing
* Optimized: Code base for ease of extending in the future

= 1.0.0 =
* Initial Release


<?php
/**
 * Plugin Name:       Zivra Booking
 * Plugin URI:        https://zivradigital.com/zivra-booking
 * Update URI:        https://github.com/hasib49/zivra-booking
 * Description:       Online appointment booking for clinics. Patients pick a genuinely free slot in four taps and move or cancel from a link in their email, with no account to create. Your team gets a front-desk dashboard, a week calendar, and automatic confirmations and reminders. Add it with the [zivra_booking] shortcode or the Elementor widget.
 * Version:           1.0.6
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Zivra Digital
 * Author URI:        https://zivradigital.com
 * License:           GPL-2.0-or-later
 * Text Domain:       zivra-booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZB_VERSION', '1.0.6' );
define( 'ZB_FILE', __FILE__ );
define( 'ZB_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZB_URL', plugin_dir_url( __FILE__ ) );

require_once ZB_DIR . 'includes/class-zb-db.php';
require_once ZB_DIR . 'includes/class-zb-settings.php';
require_once ZB_DIR . 'includes/class-zb-availability.php';
require_once ZB_DIR . 'includes/class-zb-bookings.php';
require_once ZB_DIR . 'includes/class-zb-emails.php';
require_once ZB_DIR . 'includes/class-zb-rest.php';
require_once ZB_DIR . 'includes/class-zb-frontend.php';
require_once ZB_DIR . 'includes/class-zb-admin.php';
require_once ZB_DIR . 'includes/class-zb-cron.php';
require_once ZB_DIR . 'includes/class-zb-updater.php';

register_activation_hook( __FILE__, array( 'ZB_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ZB_Cron', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
	ZB_DB::maybe_upgrade();
	ZB_Rest::init();
	ZB_Frontend::init();
	ZB_Cron::init();
	ZB_Updater::init();
	ZB_Emails::init_smtp();
	if ( is_admin() ) {
		ZB_Admin::init();
	}
} );

add_action( 'elementor/widgets/register', function ( $widgets_manager ) {
	require_once ZB_DIR . 'includes/class-zb-elementor.php';
	$widgets_manager->register( new ZB_Elementor_Widget() );
} );

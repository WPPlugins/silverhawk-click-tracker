<?php
/**
 * Plugin Name:       SilverHawk Click Tracker
 * Plugin URI:        https://silverhawkdigital.com/plugins/click-tracker/
 * Description:       See which phone, email and button clicks your website gets. No cookies, no IP addresses, and the data stays on your own server. Includes an optional tap-to-call bar for phones.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            SilverHawk Digital
 * Author URI:        https://silverhawkdigital.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       silverhawk-click-tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHCTR_VERSION', '1.0.1' );
define( 'SHCTR_FILE', __FILE__ );
define( 'SHCTR_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHCTR_URL', plugin_dir_url( __FILE__ ) );
define( 'SHCTR_OPTION', 'shctr_settings' );

require_once SHCTR_DIR . 'includes/class-shctr-settings.php';
require_once SHCTR_DIR . 'includes/class-shctr-db.php';
require_once SHCTR_DIR . 'includes/class-shctr-callbar.php';
require_once SHCTR_DIR . 'includes/class-shctr-tracker.php';
require_once SHCTR_DIR . 'includes/class-shctr-elementor.php';
require_once SHCTR_DIR . 'includes/class-shctr-admin.php';
require_once SHCTR_DIR . 'includes/class-shctr-reports.php';

register_activation_hook( __FILE__, array( 'SHCTR_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SHCTR_DB', 'deactivate' ) );

add_action(
	'plugins_loaded',
	function () {
		SHCTR_DB::maybe_upgrade();
		SHCTR_Callbar::init();
		SHCTR_Tracker::init();
		SHCTR_Elementor::init();
		if ( is_admin() ) {
			SHCTR_Admin::init();
			SHCTR_Reports::init();
		}
	}
);

/**
 * Settings link on the Plugins screen.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$url = admin_url( 'admin.php?page=shctr-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'silverhawk-click-tracker' ) . '</a>' );
		return $links;
	}
);

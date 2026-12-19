<?php
/**
 * Plugin Name:       XllenTech Lightweight Site Essentials
 * Description:       Contact form with spam protection and an enquiries inbox, SMTP email, opt-in cookie consent for Google Analytics, a custom (hidden) login URL with your logo on the login page, redirects, a 404 error log and post revision cleanup — in one small, fast plugin.
 * Version:           1.7.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            XllenTech
 * Author URI:        https://xllentech.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       xllentech-lightweight-site-essentials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'XLSE_VERSION', '1.7.0' );
define( 'XLSE_DB_VERSION', '3' );
define( 'XLSE_FILE', __FILE__ );
define( 'XLSE_DIR', plugin_dir_path( __FILE__ ) );

require_once XLSE_DIR . 'includes/assets.php';
require_once XLSE_DIR . 'includes/crypto.php';
require_once XLSE_DIR . 'includes/smtp.php';
require_once XLSE_DIR . 'includes/reply-to.php';
require_once XLSE_DIR . 'includes/consent.php';
require_once XLSE_DIR . 'includes/login.php';
require_once XLSE_DIR . 'includes/branding.php';
require_once XLSE_DIR . 'includes/redirects.php';
require_once XLSE_DIR . 'includes/contact.php';
require_once XLSE_DIR . 'includes/enquiries.php';
require_once XLSE_DIR . 'includes/log404.php';
require_once XLSE_DIR . 'includes/revisions.php';
require_once XLSE_DIR . 'includes/uninstall-settings.php';
require_once XLSE_DIR . 'includes/admin.php';
require_once XLSE_DIR . 'includes/admin-style.php';

/** Create/upgrade the 404 log table and make sure the scheduled jobs exist. */
function xlse_install() {
	xlse_404_create_table();
	xlse_redirects_create_table();
	if ( ! wp_next_scheduled( 'xlse_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'xlse_daily' );
	}
	if ( ! wp_next_scheduled( 'xlse_weekly' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'xlse_weekly' );
	}
	update_option( 'xlse_db_version', XLSE_DB_VERSION, false );
}

register_activation_hook( __FILE__, 'xlse_install' );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'xlse_daily' );
	wp_clear_scheduled_hook( 'xlse_weekly' );
} );

/* Self-heal after manual file updates (activation hooks don't run then). */
add_action( 'admin_init', function () {
	if ( get_option( 'xlse_db_version' ) !== XLSE_DB_VERSION || ! wp_next_scheduled( 'xlse_daily' ) || ! wp_next_scheduled( 'xlse_weekly' ) ) {
		xlse_install();
	}
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=xlse' ) ) . '">' . esc_html__( 'Settings', 'xllentech-lightweight-site-essentials' ) . '</a>' );
	return $links;
} );

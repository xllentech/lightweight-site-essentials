<?php
/**
 * Plugin Name:       Lightweight Site Essentials
 * Description:       Contact form with spam protection and an enquiries inbox, SMTP email, region-aware cookie consent with Google Analytics, a custom (hidden) login URL with your logo on the login page, redirects, a 404 error log and post revision cleanup — in one small, fast plugin.
 * Version:           1.6.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            XllenTech
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lightweight-site-essentials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSE_VERSION', '1.6.3' );
define( 'LSE_DB_VERSION', '3' );
define( 'LSE_FILE', __FILE__ );
define( 'LSE_DIR', plugin_dir_path( __FILE__ ) );

require_once LSE_DIR . 'includes/crypto.php';
require_once LSE_DIR . 'includes/smtp.php';
require_once LSE_DIR . 'includes/reply-to.php';
require_once LSE_DIR . 'includes/consent.php';
require_once LSE_DIR . 'includes/login.php';
require_once LSE_DIR . 'includes/branding.php';
require_once LSE_DIR . 'includes/redirects.php';
require_once LSE_DIR . 'includes/contact.php';
require_once LSE_DIR . 'includes/enquiries.php';
require_once LSE_DIR . 'includes/log404.php';
require_once LSE_DIR . 'includes/revisions.php';
require_once LSE_DIR . 'includes/admin.php';

/** Create/upgrade the 404 log table and make sure the scheduled jobs exist. */
function lse_install() {
	lse_404_create_table();
	lse_redirects_create_table();
	lse_cf_migrate_from_theme();
	if ( ! wp_next_scheduled( 'lse_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'lse_daily' );
	}
	if ( ! wp_next_scheduled( 'lse_weekly' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'lse_weekly' );
	}
	update_option( 'lse_db_version', LSE_DB_VERSION, false );
}

register_activation_hook( __FILE__, function () {
	// Import settings from earlier versions (plugin "Lightweight SMTP & Cookie Consent", or the
	// VerifiableLetter theme's built-in settings). Encrypted values use the same key, so they carry over.
	$map = [
		'lse_smtp'    => [ 'lscc_smtp', 'vlc_smtp' ],
		'lse_consent' => [ 'lscc_consent', 'vlc_consent' ],
	];
	foreach ( $map as $new => $olds ) {
		if ( false !== get_option( $new, false ) ) {
			continue;
		}
		foreach ( $olds as $old ) {
			$legacy = get_option( $old, null );
			if ( is_array( $legacy ) ) {
				add_option( $new, $legacy );
				break;
			}
		}
	}
	lse_install();
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'lse_daily' );
	wp_clear_scheduled_hook( 'lse_weekly' );
} );

/* Self-heal after manual file updates (activation hooks don't run then). */
add_action( 'admin_init', function () {
	if ( get_option( 'lse_db_version' ) !== LSE_DB_VERSION || ! wp_next_scheduled( 'lse_daily' ) || ! wp_next_scheduled( 'lse_weekly' ) ) {
		lse_install();
	}
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=lse' ) ) . '">' . esc_html__( 'Settings', 'lightweight-site-essentials' ) . '</a>' );
	return $links;
} );

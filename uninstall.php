<?php
/**
 * Runs when the plugin is deleted (not when it is merely deactivated).
 * Removes only what the site owner chose under Site Essentials → Uninstall:
 * - tables:   the 404 log and redirects tables;
 * - settings: every option and transient with the plugin's prefix (including these choices).
 * Scheduled jobs are always cleared. Saved enquiries are always kept.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$xlse_choice = get_option( 'xlse_uninstall', [] );

if ( ! empty( $xlse_choice['tables'] ) ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}xlse_404, {$wpdb->prefix}xlse_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'xlse_db_version' ); // So a new install creates the tables again.
}

if ( ! empty( $xlse_choice['settings'] ) ) {
	$xlse_options = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'xlse_' ) . '%',
			$wpdb->esc_like( '_transient_xlse_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_xlse_' ) . '%'
		)
	);
	foreach ( $xlse_options as $xlse_option ) {
		delete_option( $xlse_option );
	}
}

wp_clear_scheduled_hook( 'xlse_daily' );
wp_clear_scheduled_hook( 'xlse_weekly' );

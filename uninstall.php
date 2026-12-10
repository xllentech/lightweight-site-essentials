<?php
/** Remove the plugin's settings and 404 log when it is deleted (not when merely deactivated). Saved enquiries are kept. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( [ 'lse_smtp', 'lse_consent', 'lse_login', 'lse_404', 'lse_revisions', 'lse_db_version', 'lse_login_changed', 'lse_redirect_map', 'lse_contact', 'lse_contact_stats', 'lse_login_brand', 'lse_reply_to' ] as $opt ) {
	delete_option( $opt );
}
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lse_404, {$wpdb->prefix}lse_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
wp_clear_scheduled_hook( 'lse_daily' );
wp_clear_scheduled_hook( 'lse_weekly' );

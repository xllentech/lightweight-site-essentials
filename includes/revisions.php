<?php
/**
 * Post revision cleanup.
 * - Keep the latest N revisions per post/page; delete older ones now or automatically every week.
 * - Optionally apply N as the limit for new revisions (wp_revisions_to_keep).
 * Autosaves (unsaved changes in progress) are never deleted.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_rev_settings() {
	return wp_parse_args( (array) get_option( 'xlse_revisions', [] ), [
		'keep'   => 5,
		'limit'  => 0,   // apply "keep" as the limit for new revisions
		'weekly' => 0,   // automatic weekly cleanup
	] );
}

/* Limit future revisions. */
add_filter( 'wp_revisions_to_keep', function ( $num ) {
	$s = xlse_rev_settings();
	return ! empty( $s['limit'] ) ? max( 0, (int) $s['keep'] ) : $num;
}, 20 );

function xlse_rev_autosave_like() {
	global $wpdb;
	return '%' . $wpdb->esc_like( '-autosave-v1' );
}

/** [ parent post type => count ] of non-autosave revisions. */
function xlse_rev_stats() {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare(
		"SELECT p.post_type, COUNT(r.ID) AS n, COALESCE(SUM(LENGTH(r.post_content)),0) AS bytes
		 FROM {$wpdb->posts} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.post_parent
		 WHERE r.post_type = 'revision' AND r.post_name NOT LIKE %s
		 GROUP BY p.post_type ORDER BY n DESC",
		xlse_rev_autosave_like()
	) );
}

/** How many revisions a cleanup keeping $keep per post would delete. */
function xlse_rev_deletable( $keep ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COALESCE(SUM(GREATEST(c - %d, 0)),0) FROM (
			SELECT COUNT(*) AS c FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_name NOT LIKE %s GROUP BY post_parent
		) t",
		max( 0, (int) $keep ), xlse_rev_autosave_like()
	) );
}

/**
 * Delete all but the newest $keep revisions of every post (or only of $only_parent). Time-boxed; returns [ deleted, finished ].
 */
function xlse_rev_cleanup( $keep, $seconds = 20, $only_parent = 0 ) {
	global $wpdb;
	$keep    = max( 0, (int) $keep );
	$like    = xlse_rev_autosave_like();
	$start   = microtime( true );
	$deleted = 0;
	$parents = $only_parent ? [ (int) $only_parent ] : $wpdb->get_col( $wpdb->prepare(
		"SELECT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_name NOT LIKE %s GROUP BY post_parent HAVING COUNT(*) > %d",
		$like, $keep
	) );
	foreach ( $parents as $pid ) {
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d AND post_name NOT LIKE %s ORDER BY post_date DESC, ID DESC",
			$pid, $like
		) );
		foreach ( array_slice( $ids, $keep ) as $rid ) {
			$r = wp_delete_post_revision( (int) $rid );
			if ( $r && ! is_wp_error( $r ) ) {
				$deleted++;
			}
			if ( microtime( true ) - $start > $seconds ) {
				return [ $deleted, false ];
			}
		}
	}
	return [ $deleted, true ];
}

add_action( 'xlse_weekly', function () {
	$s = xlse_rev_settings();
	if ( ! empty( $s['weekly'] ) ) {
		xlse_rev_cleanup( $s['keep'], 50 );
	}
} );

add_action( 'admin_init', function () {
	register_setting( 'xlse_rev_group', 'xlse_revisions', [ 'type' => 'array', 'sanitize_callback' => function ( $in ) {
		return [
			'keep'   => max( 0, min( 100, (int) ( $in['keep'] ?? 5 ) ) ),
			'limit'  => empty( $in['limit'] ) ? 0 : 1,
			'weekly' => empty( $in['weekly'] ) ? 0 : 1,
		];
	}, 'default' => [] ] );
} );

add_action( 'admin_post_xlse_rev_cleanup', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'xlse_rev_cleanup' );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 60 );
	}
	list( $n, $done ) = xlse_rev_cleanup( xlse_rev_settings()['keep'] );
	set_transient( 'xlse_rev_msg_' . get_current_user_id(), [ $n, $done ], 60 );
	wp_safe_redirect( admin_url( 'admin.php?page=xlse&tab=revisions' ) );
	exit;
} );

function xlse_render_revisions_tab() {
	$s     = xlse_rev_settings();
	$stats = xlse_rev_stats();
	$total = array_sum( wp_list_pluck( $stats, 'n' ) );
	$bytes = array_sum( wp_list_pluck( $stats, 'bytes' ) );
	$del   = xlse_rev_deletable( $s['keep'] );
	$msg   = get_transient( 'xlse_rev_msg_' . get_current_user_id() );
	if ( is_array( $msg ) ) {
		delete_transient( 'xlse_rev_msg_' . get_current_user_id() );
		printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html( sprintf( '%s revisions deleted.%s', number_format_i18n( $msg[0] ), $msg[1] ? '' : ' Some remain — click “Clean up now” again to continue.' ) ) );
	}
	$wp_limit = defined( 'WP_POST_REVISIONS' ) ? ( true === WP_POST_REVISIONS ? 'unlimited' : (string) (int) WP_POST_REVISIONS ) : 'unlimited';
	?>
	<p style="max-width:850px">WordPress saves a revision every time a page or post is updated. Over time these pile up in the database. Keep only the most recent ones you might want to restore.</p>

	<table class="widefat striped" style="max-width:520px;margin:1rem 0">
		<thead><tr><th>Content type</th><th>Revisions</th><th>Size</th></tr></thead>
		<tbody>
		<?php if ( ! $stats ) : ?><tr><td colspan="3">No revisions stored.</td></tr><?php endif; ?>
		<?php foreach ( $stats as $r ) : $obj = $r->post_type ? get_post_type_object( $r->post_type ) : null; ?>
			<tr><td><?php echo esc_html( $obj ? $obj->labels->name : ( $r->post_type ?: '(deleted content)' ) ); ?></td><td><?php echo esc_html( number_format_i18n( $r->n ) ); ?></td><td><?php echo esc_html( size_format( $r->bytes, 1 ) ?: '0 B' ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
		<?php if ( $stats ) : ?><tfoot><tr><th>Total</th><th><?php echo esc_html( number_format_i18n( $total ) ); ?></th><th><?php echo esc_html( size_format( $bytes, 1 ) ?: '0 B' ); ?></th></tr></tfoot><?php endif; ?>
	</table>

	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'xlse_rev_group' ); ?>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row"><label for="xlse-keep">Keep per page/post</label></th>
				<td><input id="xlse-keep" class="small-text" type="number" min="0" max="100" name="xlse_revisions[keep]" value="<?php echo esc_attr( $s['keep'] ); ?>"> most recent revisions
				<p class="description">0 deletes all revisions. Unsaved autosaves are never deleted.</p></td></tr>
			<tr><th scope="row">Limit new revisions</th>
				<td><label><input type="checkbox" name="xlse_revisions[limit]" value="1" <?php checked( $s['limit'], 1 ); ?>> Also keep no more than this many from now on</label>
				<p class="description">WordPress then removes the oldest revision automatically when a new one is saved. Current WordPress limit: <?php echo esc_html( $wp_limit ); ?>.</p></td></tr>
			<tr><th scope="row">Weekly cleanup</th>
				<td><label><input type="checkbox" name="xlse_revisions[weekly]" value="1" <?php checked( $s['weekly'], 1 ); ?>> Delete older revisions automatically once a week</label></td></tr>
		</table>
		<?php submit_button( 'Save revision settings' ); ?>
	</form>

	<h2 class="title">Clean up now</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="xlse_rev_cleanup">
		<?php wp_nonce_field( 'xlse_rev_cleanup' ); ?>
		<p>Keeping the latest <strong><?php echo (int) $s['keep']; ?></strong> per page/post deletes <strong><?php echo esc_html( number_format_i18n( $del ) ); ?></strong> revision<?php echo 1 === $del ? '' : 's'; ?>. This can&rsquo;t be undone — take a backup first if unsure.</p>
		<?php submit_button( 'Clean up now', 'primary', 'submit', false, $del ? [ 'onclick' => "return confirm('Permanently delete " . (int) $del . " revisions?')" ] : [ 'disabled' => 'disabled' ] ); ?>
	</form>
	<?php
}

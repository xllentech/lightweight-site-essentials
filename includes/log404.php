<?php
/**
 * 404 log: records URLs that returned "not found" — one row per URL with a hit counter,
 * first/last seen, last referrer and user agent (no IP addresses are stored).
 * One INSERT … ON DUPLICATE KEY UPDATE per 404, so it is cheap. Pruned daily by age and size.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lse_404_table() {
	global $wpdb;
	return $wpdb->prefix . 'lse_404';
}

function lse_404_create_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = lse_404_table();
	dbDelta( "CREATE TABLE {$t} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		url_hash char(32) NOT NULL,
		url text NOT NULL,
		hits int(10) unsigned NOT NULL DEFAULT 1,
		first_seen datetime NOT NULL,
		last_seen datetime NOT NULL,
		referrer text NULL,
		user_agent varchar(255) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY url_hash (url_hash),
		KEY last_seen (last_seen),
		KEY hits (hits)
	) {$wpdb->get_charset_collate()};" );
}

function lse_404_settings() {
	return wp_parse_args( (array) get_option( 'lse_404', [] ), [
		'enabled'  => 1,
		'days'     => 90,
		'max_rows' => 5000,
		'ignore'   => '',
	] );
}

/* Record 404s (late, so redirects that fix the URL run first). */
add_action( 'template_redirect', function () {
	if ( ! is_404() || ! empty( $GLOBALS['lse_skip_404_log'] ) ) {
		return;
	}
	$s = lse_404_settings();
	if ( empty( $s['enabled'] ) ) {
		return;
	}
	$url = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$url = substr( preg_replace( '/[\x00-\x1F\x7F]/', '', $url ), 0, 1024 );
	if ( '' === $url ) {
		return;
	}
	foreach ( preg_split( '/\R/', (string) $s['ignore'] ) as $pattern ) {
		$pattern = trim( $pattern );
		if ( '' !== $pattern && false !== stripos( $url, $pattern ) ) {
			return;
		}
	}
	global $wpdb;
	$ref = isset( $_SERVER['HTTP_REFERER'] ) ? substr( preg_replace( '/[\x00-\x1F\x7F]/', '', (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 1024 ) : '';
	$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( preg_replace( '/[\x00-\x1F\x7F]/', '', (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
	$now = current_time( 'mysql', true );
	$t   = lse_404_table();
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$t} (url_hash, url, hits, first_seen, last_seen, referrer, user_agent) VALUES (%s, %s, 1, %s, %s, %s, %s)
		 ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), user_agent = VALUES(user_agent),
		 referrer = IF(VALUES(referrer) = '', referrer, VALUES(referrer))",
		md5( $url ), $url, $now, $now, $ref, $ua
	) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}, 9999 );

/* Daily pruning: drop rows older than N days, then keep only the most recent max_rows. */
add_action( 'lse_daily', 'lse_404_prune' );
function lse_404_prune() {
	global $wpdb;
	$s = lse_404_settings();
	$t = lse_404_table();
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * max( 1, (int) $s['days'] ) ) ) );
	$max   = max( 100, (int) $s['max_rows'] );
	$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
	if ( $count > $max ) {
		$cutoff = $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM {$t} ORDER BY last_seen DESC LIMIT 1 OFFSET %d", $max ) );
		if ( $cutoff ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE last_seen <= %s", $cutoff ) );
		}
	}
}

/* ---------- Settings + actions ---------- */
add_action( 'admin_init', function () {
	register_setting( 'lse_404_group', 'lse_404', [ 'type' => 'array', 'sanitize_callback' => function ( $in ) {
		return [
			'enabled'  => empty( $in['enabled'] ) ? 0 : 1,
			'days'     => max( 1, min( 3650, (int) ( $in['days'] ?? 90 ) ) ),
			'max_rows' => max( 100, min( 100000, (int) ( $in['max_rows'] ?? 5000 ) ) ),
			'ignore'   => implode( "\n", array_filter( array_map( 'sanitize_text_field', preg_split( '/\R/', (string) ( $in['ignore'] ?? '' ) ) ) ) ),
		];
	}, 'default' => [] ] );
} );

add_action( 'admin_post_lse_404_action', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'lse_404_action' );
	global $wpdb;
	$t  = lse_404_table();
	$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$msg = '';
	if ( 'delete' === $do && ! empty( $_POST['ids'] ) ) {
		$ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) );
		if ( $ids ) {
			$n   = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( [ $t ], $ids ) ) );
			$msg = sprintf( '%d entr%s deleted.', $n, 1 === (int) $n ? 'y' : 'ies' );
		}
	} elseif ( 'clear' === $do ) {
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $t ) );
		$msg = 'The 404 log was cleared.';
	}
	set_transient( 'lse_404_msg_' . get_current_user_id(), $msg, 60 );
	wp_safe_redirect( admin_url( 'admin.php?page=lse&tab=notfound' ) );
	exit;
} );

add_action( 'admin_post_lse_404_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'lse_404_export' );
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT url, hits, first_seen, last_seen, referrer, user_agent FROM %i ORDER BY hits DESC, last_seen DESC', lse_404_table() ), ARRAY_N );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="404-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, [ 'URL', 'Hits', 'First seen (UTC)', 'Last seen (UTC)', 'Last referrer', 'Last user agent' ] );
	foreach ( $rows as $r ) {
		$r = array_map( function ( $v ) {
			return preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v; // no spreadsheet formula injection
		}, $r );
		fputcsv( $out, $r );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream for the download, not a file.
	exit;
} );

function lse_render_404_tab() {
	global $wpdb;
	$s     = lse_404_settings();
	$t     = lse_404_table();
	$msg   = get_transient( 'lse_404_msg_' . get_current_user_id() );
	if ( $msg ) {
		delete_transient( 'lse_404_msg_' . get_current_user_id() );
		echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>';
	}
	$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$orderby = isset( $_GET['orderby'] ) && 'hits' === $_GET['orderby'] ? 'hits' : 'last_seen';
	$paged   = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
	$per     = 50;
	$where   = $search ? $wpdb->prepare( 'WHERE url LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' ) : '';
	$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} {$where}" );
	$hits    = (int) $wpdb->get_var( "SELECT COALESCE(SUM(hits),0) FROM {$t} {$where}" );
	$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} {$where} ORDER BY {$orderby} DESC, id DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) );
	$pages   = max( 1, (int) ceil( $total / $per ) );
	$base    = admin_url( 'admin.php?page=lse&tab=notfound' );
	$link    = function ( $args ) use ( $base, $search, $orderby ) {
		return add_query_arg( array_merge( [ 's' => $search ?: null, 'orderby' => $orderby ], $args ), $base );
	};
	$tz = wp_timezone();
	$fmt = function ( $gmt ) use ( $tz ) {
		return wp_date( 'M j, Y g:i a', strtotime( $gmt . ' UTC' ), $tz );
	};
	?>
	<p style="max-width:850px">Pages visitors and crawlers asked for that don&rsquo;t exist. Fix broken links, or add redirects for frequently-hit old URLs. <?php echo $s['enabled'] ? '' : '<strong>Logging is currently off.</strong>'; ?></p>

	<form method="get" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;margin:1rem 0">
		<input type="hidden" name="page" value="lse"><input type="hidden" name="tab" value="notfound">
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search URLs" class="regular-text">
		<?php submit_button( 'Search', 'secondary', '', false ); ?>
		<span style="margin-left:auto"><?php echo esc_html( number_format_i18n( $total ) ); ?> URLs · <?php echo esc_html( number_format_i18n( $hits ) ); ?> hits ·
			Sort: <a href="<?php echo esc_url( $link( [ 'orderby' => 'last_seen', 'paged' => null ] ) ); ?>"<?php echo 'last_seen' === $orderby ? ' style="font-weight:600"' : ''; ?>>Latest</a> |
			<a href="<?php echo esc_url( $link( [ 'orderby' => 'hits', 'paged' => null ] ) ); ?>"<?php echo 'hits' === $orderby ? ' style="font-weight:600"' : ''; ?>>Most hits</a></span>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lse_404_action">
		<?php wp_nonce_field( 'lse_404_action' ); ?>
		<table class="widefat striped">
			<thead><tr><td class="check-column" style="padding:8px 0 0 3px"><input type="checkbox" onclick="document.querySelectorAll('.lse-404-id').forEach(function(c){c.checked=this.checked}.bind(this))" aria-label="Select all"></td>
				<th>URL</th><th style="width:60px">Hits</th><th style="width:150px">Last seen</th><th style="width:150px">First seen</th><th>Last referrer / user agent</th><th style="width:70px"></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7">No 404s logged<?php echo $search ? ' for this search' : ' yet'; ?>.</td></tr>
			<?php else : foreach ( $rows as $r ) : ?>
				<tr>
					<th scope="row" class="check-column" style="padding:9px 0 0 3px"><input class="lse-404-id" type="checkbox" name="ids[]" value="<?php echo (int) $r->id; ?>"></th>
					<td style="word-break:break-all"><a href="<?php echo esc_url( home_url( $r->url ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $r->url ); ?></a></td>
					<td><strong><?php echo esc_html( number_format_i18n( $r->hits ) ); ?></strong></td>
					<td><?php echo esc_html( $fmt( $r->last_seen ) ); ?></td>
					<td><?php echo esc_html( $fmt( $r->first_seen ) ); ?></td>
					<td style="word-break:break-all;font-size:12px;color:#50575e"><?php echo $r->referrer ? esc_html( $r->referrer ) . '<br>' : ''; ?><?php echo esc_html( $r->user_agent ); ?></td>
					<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=lse&tab=redirects&source=' . rawurlencode( strtok( $r->url, '?' ) ) ) ); ?>">Redirect</a></td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody>
		</table>
		<div style="display:flex;gap:.5rem;align-items:center;margin:.75rem 0;flex-wrap:wrap">
			<button type="submit" name="do" value="delete" class="button">Delete selected</button>
			<button type="submit" name="do" value="clear" class="button" onclick="return confirm('Delete every entry in the 404 log?')">Clear log</button>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lse_404_export' ), 'lse_404_export' ) ); ?>">Export CSV</a>
			<?php if ( $pages > 1 ) : ?>
				<span style="margin-left:auto">
					<?php if ( $paged > 1 ) : ?><a class="button" href="<?php echo esc_url( $link( [ 'paged' => $paged - 1 ] ) ); ?>">‹ Prev</a><?php endif; ?>
					Page <?php echo (int) $paged; ?> of <?php echo (int) $pages; ?>
					<?php if ( $paged < $pages ) : ?><a class="button" href="<?php echo esc_url( $link( [ 'paged' => $paged + 1 ] ) ); ?>">Next ›</a><?php endif; ?>
				</span>
			<?php endif; ?>
		</div>
	</form>

	<h2 class="title">Log settings</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'lse_404_group' ); ?>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row">Logging</th>
				<td><label><input type="checkbox" name="lse_404[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> Record 404 errors</label></td></tr>
			<tr><th scope="row"><label for="lse-404-days">Keep entries for</label></th>
				<td><input id="lse-404-days" class="small-text" type="number" min="1" max="3650" name="lse_404[days]" value="<?php echo esc_attr( $s['days'] ); ?>"> days since last hit, up to
					<input class="small-text" style="width:6rem" type="number" min="100" max="100000" name="lse_404[max_rows]" value="<?php echo esc_attr( $s['max_rows'] ); ?>" aria-label="Maximum entries"> URLs
					<p class="description">Older entries are removed automatically once a day.</p></td></tr>
			<tr><th scope="row"><label for="lse-404-ignore">Ignore URLs containing</label></th>
				<td><textarea id="lse-404-ignore" class="large-text code" rows="4" name="lse_404[ignore]" placeholder="/wp-content/plugins/&#10;.php"><?php echo esc_textarea( $s['ignore'] ); ?></textarea>
					<p class="description">One text fragment per line, e.g. common bot probes you don&rsquo;t care about. Direct hits on the hidden <code>wp-login.php</code> are never logged.</p></td></tr>
		</table>
		<?php submit_button( 'Save log settings' ); ?>
	</form>
	<?php
}

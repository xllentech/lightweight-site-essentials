<?php
/**
 * Redirect manager: 301 / 302 / 307 redirects and 410 Gone, for old, moved or deleted pages and posts.
 *
 * - Source is a path on this site, e.g. /old-page/ (case-insensitive, trailing slash optional, query string ignored).
 * - Wildcard: a source ending in * matches everything below it; a * in the target is replaced with the rest,
 *   e.g. /old-blog/*  →  /blog/*
 * - Target can be a path on this site or a full URL. 410 needs no target.
 * - The query string of the request is passed on when the target has none.
 * - Rules are cached in one option, so a normal page view costs a single cached lookup.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_redirects_table() {
	global $wpdb;
	return $wpdb->prefix . 'xlse_redirects';
}

function xlse_redirects_create_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = xlse_redirects_table();
	dbDelta( "CREATE TABLE {$t} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		source varchar(768) NOT NULL,
		target text NOT NULL,
		code smallint(3) unsigned NOT NULL DEFAULT 301,
		hits int(10) unsigned NOT NULL DEFAULT 0,
		last_hit datetime NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY source (source(191))
	) {$wpdb->get_charset_collate()};" );
}

/** Normalise a source/request path: leading slash, no trailing slash, lowercase, decoded, no query/host. */
function xlse_redirect_normalize( $path ) {
	$path = trim( (string) $path );
	if ( preg_match( '#^https?://#i', $path ) ) {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );
	}
	$path = strtok( $path, '?#' );
	$path = rawurldecode( (string) $path );
	$path = '/' . ltrim( $path, '/' );
	$star = '*' === substr( $path, -1 );
	$path = rtrim( $star ? substr( $path, 0, -1 ) : $path, '/' );
	$path = function_exists( 'mb_strtolower' ) ? mb_strtolower( $path ) : strtolower( $path );
	return ( '' === $path ? '/' : $path ) . ( $star ? ( '/' === $path ? '' : '/' ) . '*' : '' );
}

/** Rebuild the cached rule map: [ 'exact' => [path => [id, target, code]], 'wild' => [[prefix, id, target, code], …] ]. */
function xlse_redirects_rebuild_cache() {
	global $wpdb;
	$map = [ 'exact' => [], 'wild' => [] ];
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, target, code FROM %i ORDER BY id ASC', xlse_redirects_table() ) ) as $r ) {
		if ( '*' === substr( $r->source, -1 ) ) {
			$map['wild'][] = [ substr( $r->source, 0, -1 ), (int) $r->id, $r->target, (int) $r->code ];
		} else {
			$map['exact'][ $r->source ] = [ (int) $r->id, $r->target, (int) $r->code ];
		}
	}
	// Longest wildcard prefix wins.
	usort( $map['wild'], function ( $a, $b ) {
		return strlen( $b[0] ) - strlen( $a[0] );
	} );
	update_option( 'xlse_redirect_map', $map, true );
	return $map;
}

/* Match the request and redirect (early, before the theme loads; works for existing and missing URLs). */
add_action( 'template_redirect', function () {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$map = get_option( 'xlse_redirect_map', null );
	if ( null === $map ) {
		$map = xlse_redirects_rebuild_cache();
	}
	if ( empty( $map['exact'] ) && empty( $map['wild'] ) ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	if ( '' !== $base && 0 === stripos( $path, $base ) ) {
		$path = substr( $path, strlen( $base ) );
	}
	$req   = xlse_redirect_normalize( $path );
	$rule  = null;
	$rest  = '';
	if ( isset( $map['exact'][ $req ] ) ) {
		$rule = $map['exact'][ $req ];
	} else {
		foreach ( $map['wild'] as $w ) {
			if ( '' === $w[0] || 0 === strpos( $req . '/', $w[0] ) ) {
				$rule = [ $w[1], $w[2], $w[3] ];
				$rest = ltrim( (string) substr( $req, strlen( $w[0] ) ), '/' );
				break;
			}
		}
	}
	if ( ! $rule ) {
		return;
	}
	list( $id, $target, $code ) = $rule;

	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', xlse_redirects_table(), current_time( 'mysql', true ), $id ) );
	$GLOBALS['xlse_skip_404_log'] = true;

	if ( 410 === $code ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 410 );
		nocache_headers();
		return; // theme's 404 template renders, with a 410 status
	}

	$target = str_replace( '*', $rest, $target );
	// Keep the visitor's trailing slash for wildcard paths (avoids an extra canonical redirect).
	if ( '' !== $rest && '/' === substr( $path, -1 ) && '/' !== substr( strtok( $target, '?#' ), -1 ) && false === strpos( $target, '?' ) ) {
		$target .= '/';
	}
	if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
		$target = home_url( $target );
	}
	$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	if ( '' !== $query && false === strpos( $target, '?' ) ) {
		$target .= '?' . $query;
	}
	// Loop guard: never redirect a URL to itself.
	if ( wp_parse_url( $target, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
		$tpath = (string) wp_parse_url( $target, PHP_URL_PATH );
		if ( '' !== $base && 0 === stripos( $tpath, $base ) ) {
			$tpath = substr( $tpath, strlen( $base ) );
		}
		if ( xlse_redirect_normalize( $tpath ) === $req ) {
			return;
		}
	}
	// Admin-configured redirect rules may point to other sites by design, so wp_safe_redirect() can't be used.
	wp_redirect( $target, in_array( $code, [ 301, 302, 307, 308 ], true ) ? $code : 301, 'XllenTech Lightweight Site Essentials' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- target set by an administrator (manage_options) and sanitized on save.
	exit;
}, 0 );

/** Validate and insert/update one rule. Returns id or WP_Error. */
function xlse_redirect_save( $source, $target, $code, $id = 0 ) {
	global $wpdb;
	$code   = in_array( (int) $code, [ 301, 302, 307, 410 ], true ) ? (int) $code : 301;
	$source = xlse_redirect_normalize( $source );
	$target = trim( (string) $target );
	if ( '/' === $source ) {
		return new WP_Error( 'source', __( 'The home page can’t be redirected here.', 'xllentech-lightweight-site-essentials' ) );
	}
	if ( 410 !== $code ) {
		if ( '' === $target ) {
			return new WP_Error( 'target', __( 'Enter where the old URL should go.', 'xllentech-lightweight-site-essentials' ) );
		}
		if ( ! preg_match( '#^(https?://|/)#i', $target ) ) {
			$target = '/' . $target;
		}
		$target = preg_match( '#^https?://#i', $target ) ? esc_url_raw( $target ) : '/' . ltrim( preg_replace( '/[\s<>"]/', '', $target ), '/' );
		$own    = preg_match( '#^https?://#i', $target ) ? ( wp_parse_url( $target, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) : true;
		if ( $own && '*' !== substr( $source, -1 ) && xlse_redirect_normalize( $target ) === $source ) {
			return new WP_Error( 'loop', __( 'The old and new URLs are the same.', 'xllentech-lightweight-site-essentials' ) );
		}
	} else {
		$target = '';
	}
	$t        = xlse_redirects_table();
	$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE source = %s", $source ) );
	if ( $existing && $existing !== (int) $id ) {
		$id = $existing; // one rule per source: update it
	}
	if ( $id ) {
		$wpdb->update( $t, [ 'source' => $source, 'target' => $target, 'code' => $code ], [ 'id' => (int) $id ] );
	} else {
		$wpdb->insert( $t, [ 'source' => $source, 'target' => $target, 'code' => $code, 'created' => current_time( 'mysql', true ) ] );
		$id = (int) $wpdb->insert_id;
	}
	// The URL is handled now: drop it from the 404 log.
	if ( function_exists( 'xlse_404_table' ) && '*' !== substr( $source, -1 ) ) {
		foreach ( [ $source, $source . '/' ] as $u ) {
			$wpdb->delete( xlse_404_table(), [ 'url_hash' => md5( $u ) ] );
		}
	}
	return (int) $id;
}

/* ---------- Admin actions ---------- */
add_action( 'admin_post_xlse_redirect_action', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'xlse_redirect_action' );
	global $wpdb;
	$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$msgs = [];
	$type = 'success';

	if ( 'save' === $do ) {
		$r = xlse_redirect_save(
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- xlse_sanitize_url_path() sanitizes with esc_url_raw() (keeps %-encoding, adds the leading slash for relative paths).
			xlse_sanitize_url_path( wp_unslash( $_POST['source'] ?? '' ) ),
			xlse_sanitize_url_path( wp_unslash( $_POST['target'] ?? '' ) ),
			// phpcs:enable
			absint( $_POST['code'] ?? 301 ),
			absint( $_POST['id'] ?? 0 )
		);
		if ( is_wp_error( $r ) ) {
			$msgs[] = $r->get_error_message();
			$type   = 'error';
		} else {
			$msgs[] = __( 'Redirect saved.', 'xllentech-lightweight-site-essentials' );
		}
	} elseif ( 'bulk' === $do ) {
		$ok = 0;
		// Lines are split here, and each URL is sanitized below; the line text is only used (sanitized) in messages.
		$bulk = isset( $_POST['bulk'] ) ? (string) wp_unslash( $_POST['bulk'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		foreach ( preg_split( '/\R/', $bulk ) as $n => $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			$shown = sanitize_text_field( $line ); // for messages only
			$parts = preg_split( '/[\s,]+/', $line );
			$src   = $parts[0] ?? '';
			$code  = 301;
			$tgt   = $parts[1] ?? '';
			if ( '410' === $tgt && count( $parts ) === 2 ) {
				$code = 410;
				$tgt  = '';
			} elseif ( count( $parts ) > 3 || ( isset( $parts[2] ) && ! preg_match( '/^(301|302|307|410)$/', $parts[2] ) ) ) {
				$msgs[] = sprintf( 'Line %d (%s): use “old-url new-url [301|302|307]” or “old-url 410”.', $n + 1, $shown );
				$type   = 'warning';
				continue;
			} elseif ( isset( $parts[2] ) ) {
				$code = (int) $parts[2];
			}
			$r = xlse_redirect_save( xlse_sanitize_url_path( $src ), xlse_sanitize_url_path( $tgt ), $code );
			if ( is_wp_error( $r ) ) {
				$msgs[] = sprintf( 'Line %d (%s): %s', $n + 1, $shown, $r->get_error_message() );
				$type   = 'warning';
			} else {
				$ok++;
			}
		}
		/* translators: %d: number of redirects saved. */
		array_unshift( $msgs, sprintf( _n( '%d redirect saved.', '%d redirects saved.', $ok, 'xllentech-lightweight-site-essentials' ), $ok ) );
	} elseif ( 'delete' === $do && ! empty( $_POST['ids'] ) ) {
		$ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) );
		if ( $ids ) {
			$n      = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( [ xlse_redirects_table() ], $ids ) ) );
			/* translators: %d: number of redirects deleted. */
			$msgs[] = sprintf( _n( '%d redirect deleted.', '%d redirects deleted.', (int) $n, 'xllentech-lightweight-site-essentials' ), (int) $n );
		}
	}
	xlse_redirects_rebuild_cache();
	set_transient( 'xlse_redirect_msg_' . get_current_user_id(), [ $type, $msgs ], 60 );
	wp_safe_redirect( admin_url( 'admin.php?page=xlse&tab=redirects' ) );
	exit;
} );

add_action( 'admin_post_xlse_redirect_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'xlse_redirect_export' );
	global $wpdb;
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, [ 'Old URL', 'New URL', 'Type', 'Hits', 'Last hit (UTC)' ] );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT source, target, code, hits, last_hit FROM %i ORDER BY source', xlse_redirects_table() ), ARRAY_N ) as $r ) {
		fputcsv( $out, array_map( function ( $v ) {
			return preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v;
		}, $r ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream for the download, not a file.
	exit;
} );

function xlse_render_redirects_tab() {
	global $wpdb;
	$t   = xlse_redirects_table();
	$msg = get_transient( 'xlse_redirect_msg_' . get_current_user_id() );
	if ( is_array( $msg ) ) {
		delete_transient( 'xlse_redirect_msg_' . get_current_user_id() );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $msg[0] ), implode( '<br>', array_map( 'esc_html', $msg[1] ) ) );
	}
	$edit = isset( $_GET['edit'] ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", absint( $_GET['edit'] ) ) ) : null;
	$pre  = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$where  = $search ? $wpdb->prepare( 'WHERE source LIKE %s OR target LIKE %s', '%' . $wpdb->esc_like( $search ) . '%', '%' . $wpdb->esc_like( $search ) . '%' ) : '';
	$rows   = $wpdb->get_results( "SELECT * FROM {$t} {$where} ORDER BY id DESC LIMIT 500" );
	$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
	$labels = [ 301 => '301 Permanent', 302 => '302 Temporary', 307 => '307 Temporary', 410 => '410 Gone (deleted)' ];
	$tz     = wp_timezone();
	?>
	<p style="max-width:850px">Send visitors and search engines from old or deleted URLs to the right page. Use <strong>301</strong> when a page has moved for good (keeps its search ranking), <strong>302</strong> for temporary moves, and <strong>410</strong> for content removed on purpose with no replacement. Tip: the <a href="<?php echo esc_url( admin_url( 'admin.php?page=xlse&tab=notfound&orderby=hits' ) ); ?>">404 Log</a> shows which missing URLs are worth redirecting.</p>

	<h2 class="title"><?php echo $edit ? 'Edit redirect' : 'Add a redirect'; ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="xlse_redirect_action"><input type="hidden" name="do" value="save">
		<input type="hidden" name="id" value="<?php echo $edit ? (int) $edit->id : 0; ?>">
		<?php wp_nonce_field( 'xlse_redirect_action' ); ?>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row"><label for="xlse-r-src">Old URL</label></th>
				<td><input id="xlse-r-src" class="regular-text code" style="width:100%;max-width:34rem" type="text" name="source" required value="<?php echo esc_attr( $edit ? $edit->source : $pre ); ?>" placeholder="/old-page/">
				<p class="description">A path on this site (or a full URL on it). End with <code>*</code> to match everything below it, e.g. <code>/old-blog/*</code>.</p></td></tr>
			<tr><th scope="row"><label for="xlse-r-tgt">New URL</label></th>
				<td><input id="xlse-r-tgt" class="regular-text code" style="width:100%;max-width:34rem" type="text" name="target" value="<?php echo esc_attr( $edit ? $edit->target : '' ); ?>" placeholder="/new-page/  or  https://example.com/page/">
				<p class="description">With a wildcard, <code>*</code> here is replaced by the rest of the old path, e.g. <code>/blog/*</code>. Leave empty for 410.</p></td></tr>
			<tr><th scope="row"><label for="xlse-r-code">Type</label></th>
				<td><select id="xlse-r-code" name="code"><?php foreach ( $labels as $c => $l ) : ?><option value="<?php echo (int) $c; ?>" <?php selected( $edit ? (int) $edit->code : 301, $c ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></td></tr>
		</table>
		<?php submit_button( $edit ? 'Update redirect' : 'Add redirect', 'primary', 'submit', false ); ?>
		<?php if ( $edit ) : ?> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=xlse&tab=redirects' ) ); ?>">Cancel</a><?php endif; ?>
	</form>

	<h2 class="title" style="margin-top:2rem">Redirects (<?php echo esc_html( number_format_i18n( $total ) ); ?>)</h2>
	<form method="get" style="margin:.5rem 0">
		<input type="hidden" name="page" value="xlse"><input type="hidden" name="tab" value="redirects">
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search redirects" class="regular-text"> <?php submit_button( 'Search', 'secondary', '', false ); ?>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="xlse_redirect_action">
		<?php wp_nonce_field( 'xlse_redirect_action' ); ?>
		<table class="widefat striped">
			<thead><tr><td class="check-column" style="padding:8px 0 0 3px"><input type="checkbox" onclick="document.querySelectorAll('.xlse-r-id').forEach(function(c){c.checked=this.checked}.bind(this))" aria-label="Select all"></td>
				<th>Old URL</th><th>New URL</th><th style="width:130px">Type</th><th style="width:60px">Hits</th><th style="width:150px">Last used</th><th style="width:60px"></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7">No redirects<?php echo $search ? ' match this search' : ' yet'; ?>.</td></tr>
			<?php else : foreach ( $rows as $r ) : ?>
				<tr>
					<th scope="row" class="check-column" style="padding:9px 0 0 3px"><input class="xlse-r-id" type="checkbox" name="ids[]" value="<?php echo (int) $r->id; ?>"></th>
					<td style="word-break:break-all"><code><?php echo esc_html( $r->source ); ?></code></td>
					<td style="word-break:break-all"><?php echo 410 === (int) $r->code ? '<em>— gone —</em>' : '<a href="' . esc_url( 0 === strpos( $r->target, '/' ) ? home_url( str_replace( '*', '', $r->target ) ) : $r->target ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $r->target ) . '</a>'; ?></td>
					<td><?php echo esc_html( $labels[ (int) $r->code ] ?? $r->code ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $r->hits ) ); ?></td>
					<td><?php echo $r->last_hit ? esc_html( wp_date( 'M j, Y g:i a', strtotime( $r->last_hit . ' UTC' ), $tz ) ) : '—'; ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=xlse&tab=redirects&edit=' . (int) $r->id ) ); ?>">Edit</a></td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody>
		</table>
		<p style="display:flex;gap:.5rem;flex-wrap:wrap">
			<button type="submit" name="do" value="delete" class="button" onclick="return confirm('Delete the selected redirects?')">Delete selected</button>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=xlse_redirect_export' ), 'xlse_redirect_export' ) ); ?>">Export CSV</a>
		</p>
	</form>

	<h2 class="title" style="margin-top:2rem">Add many at once</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="xlse_redirect_action"><input type="hidden" name="do" value="bulk">
		<?php wp_nonce_field( 'xlse_redirect_action' ); ?>
		<textarea class="large-text code" rows="6" name="bulk" placeholder="/old-page/ /new-page/&#10;/old-blog/* /blog/* 301&#10;/summer-promo/ /pricing/ 302&#10;/discontinued-product/ 410"></textarea>
		<p class="description">One per line: <code>old-url new-url [301|302|307]</code>, or <code>old-url 410</code>. Spaces or commas between columns — a CSV exported from a spreadsheet works. Existing rules for the same old URL are updated.</p>
		<?php submit_button( 'Add redirects', 'secondary' ); ?>
	</form>
	<?php
}

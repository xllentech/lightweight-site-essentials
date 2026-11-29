<?php
/**
 * Custom login URL ("hide login").
 *
 * When a login word is set (and pretty permalinks are on):
 * - https://site/<word>/ shows the normal WordPress login page.
 * - Direct requests to wp-login.php / wp-register.php show the theme's 404 page.
 * - Logged-out requests to /wp-admin/ are sent to a 404 (admin-ajax.php and admin-post.php keep working).
 * - All URLs WordPress builds for login, logout, lost/reset password, password-protected posts, etc.
 *   are rewritten to the new address, so emails and forms keep working.
 * - WordPress's /login, /admin and /dashboard shortcuts no longer redirect to the login page.
 *
 * Locked out? Add  define( 'LSE_DISABLE_HIDE_LOGIN', true );  to wp-config.php, or rename the plugin folder.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lse_login_settings() {
	return wp_parse_args( (array) get_option( 'lse_login', [] ), [ 'slug' => '' ] );
}

/** The active login word, or '' when the feature is off/unavailable. */
function lse_login_slug() {
	if ( defined( 'LSE_DISABLE_HIDE_LOGIN' ) && LSE_DISABLE_HIDE_LOGIN ) {
		return '';
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		return '';
	}
	return (string) lse_login_settings()['slug'];
}

function lse_login_url( $scheme = null ) {
	return home_url( user_trailingslashit( lse_login_slug() ), $scheme );
}

/** Words that can't be used as a login word. */
function lse_login_reserved() {
	return [ 'wp-admin', 'wp-login', 'wp-login-php', 'login', 'admin', 'dashboard', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'xmlrpc', 'register', 'signup', 'wp-signup', 'wp-register', 'logout', 'user', 'users', 'account', 'my-account', 'sitemap', 'robots-txt', 'search', 'comments', 'page', 'category', 'tag', 'author', 'embed', 'trackback' ];
}

/* Classify the request as early as possible. */
add_action( 'plugins_loaded', function () {
	$slug = lse_login_slug();
	if ( '' === $slug || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
		return;
	}
	global $pagenow;
	$path = rawurldecode( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ) );
	$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$rel  = trim( '' !== $base && 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path, '/' );

	if ( strtolower( $rel ) === $slug ) {
		$GLOBALS['lse_login_request'] = 'login';
		$pagenow                      = 'wp-login.php';
	} elseif ( 'wp-login.php' === $pagenow || preg_match( '#(^|/)wp-(login|register)\.php$#i', $rel ) ) {
		$GLOBALS['lse_login_request'] = 'blocked';
	}
}, 1 );

/* Serve the login page at the new address, block the old ones. */
add_action( 'wp_loaded', function () {
	$req = $GLOBALS['lse_login_request'] ?? '';
	if ( 'login' === $req ) {
		// wp-login.php expects these in the global scope.
		global $error, $interim_login, $action, $user_login, $user, $redirect_to, $errors, $wp_error;
		require_once ABSPATH . 'wp-login.php';
		exit;
	}
	if ( 'blocked' === $req ) {
		lse_login_not_found();
	}
	global $pagenow;
	if ( '' !== lse_login_slug() && is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron()
		&& ! in_array( $pagenow, [ 'admin-post.php', 'admin-ajax.php' ], true ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		wp_safe_redirect( home_url( user_trailingslashit( 'not-found' ) ), 302 );
		exit;
	}
}, 9999 );

/** Render the theme's 404 page (used for direct wp-login.php hits). */
function lse_login_not_found() {
	if ( ! defined( 'WP_USE_THEMES' ) ) {
		define( 'WP_USE_THEMES', true );
	}
	$GLOBALS['lse_skip_404_log'] = true;
	global $pagenow;
	$pagenow = 'index.php';
	wp();
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	require ABSPATH . WPINC . '/template-loader.php';
	exit;
}

/** Rewrite any wp-login.php URL to the custom address. */
function lse_login_filter_url( $url, $scheme = null ) {
	if ( false === strpos( (string) $url, 'wp-login.php' ) || '' === lse_login_slug() ) {
		return $url;
	}
	$parts = explode( '?', $url, 2 );
	if ( false === strpos( $parts[0], 'wp-login.php' ) ) {
		return $url;
	}
	$new = lse_login_url( $scheme ?: ( is_ssl() ? 'https' : null ) );
	return isset( $parts[1] ) ? $new . '?' . $parts[1] : $new;
}

add_filter( 'site_url', function ( $url, $path, $scheme ) {
	return lse_login_filter_url( $url, $scheme );
}, 100, 3 );
add_filter( 'network_site_url', function ( $url, $path, $scheme ) {
	return lse_login_filter_url( $url, $scheme );
}, 100, 3 );
add_filter( 'wp_redirect', function ( $location ) {
	return lse_login_filter_url( $location );
}, 100 );

/* Don't let /login, /admin, /dashboard reveal the login page. */
add_action( 'init', function () {
	if ( '' !== lse_login_slug() ) {
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
	}
} );

/* ---------- Settings ---------- */
add_action( 'admin_init', function () {
	register_setting( 'lse_login_group', 'lse_login', [ 'type' => 'array', 'sanitize_callback' => 'lse_login_sanitize', 'default' => [] ] );
} );

function lse_login_sanitize( $in ) {
	return lse_sanitize_once( 'lse_login', $in, 'lse_login_sanitize_inner' );
}

function lse_login_sanitize_inner( $in ) {
	$old  = (string) lse_login_settings()['slug'];
	$slug = strtolower( trim( (string) ( $in['slug'] ?? '' ), " /\t\n" ) );
	$slug = preg_replace( '/[^a-z0-9_-]/', '', $slug );
	if ( '' !== $slug ) {
		$error = '';
		if ( strlen( $slug ) < 4 ) {
			$error = __( 'Use at least 4 characters for the login word.', 'lightweight-site-essentials' );
		} elseif ( in_array( $slug, lse_login_reserved(), true ) ) {
			$error = __( 'That word is reserved or too easy to guess. Choose another.', 'lightweight-site-essentials' );
		} elseif ( get_page_by_path( $slug, OBJECT, [ 'page', 'post' ] ) ) {
			$error = __( 'A page or post already uses that address. Choose another word.', 'lightweight-site-essentials' );
		}
		if ( $error ) {
			add_settings_error( 'lse_login', 'slug', $error );
			return [ 'slug' => $old ];
		}
	}
	if ( $slug !== $old ) {
		update_option( 'lse_login_changed', 1, false );
		if ( '' !== $slug ) {
			$url = home_url( user_trailingslashit( $slug ) );
			wp_mail( get_option( 'admin_email' ),
				/* translators: %s: site name */
				sprintf( __( '[%s] Your new login address', 'lightweight-site-essentials' ), get_bloginfo( 'name' ) ),
				"The login address for " . home_url( '/' ) . " has been changed to:\n\n{$url}\n\nBookmark it. wp-login.php and /wp-admin/ no longer show the login page to visitors who aren't logged in.\n\nIf you ever get locked out, add this line to wp-config.php:\ndefine( 'LSE_DISABLE_HIDE_LOGIN', true );"
			);
		}
	}
	return [ 'slug' => $slug ];
}

function lse_render_login_tab() {
	$s       = lse_login_settings();
	$active  = lse_login_slug();
	$noperma = ! get_option( 'permalink_structure' );
	settings_errors( 'lse_login' );
	if ( get_option( 'lse_login_changed' ) ) {
		delete_option( 'lse_login_changed' );
		echo '<div class="notice notice-success"><p>' . ( $active
			? 'Login address changed to <strong><a href="' . esc_url( lse_login_url() ) . '">' . esc_html( lse_login_url() ) . '</a></strong> — bookmark it. A copy was emailed to ' . esc_html( get_option( 'admin_email' ) ) . '.'
			: 'Custom login address removed. The standard <code>wp-login.php</code> works again.' ) . '</p></div>';
	}
	?>
	<p style="max-width:850px">Move the login page to a secret address so bots can&rsquo;t find it. Automated attacks on <code>wp-login.php</code> then get a &ldquo;not found&rdquo; page instead of a login form. You stay logged in when you change it.</p>
	<?php if ( $noperma ) : ?>
		<div class="notice notice-warning inline"><p>This needs pretty permalinks (Settings → Permalinks — anything except &ldquo;Plain&rdquo;).</p></div>
	<?php elseif ( defined( 'LSE_DISABLE_HIDE_LOGIN' ) && LSE_DISABLE_HIDE_LOGIN ) : ?>
		<div class="notice notice-warning inline"><p>Disabled by <code>LSE_DISABLE_HIDE_LOGIN</code> in wp-config.php.</p></div>
	<?php endif; ?>
	<p><strong>Current login address:</strong> <code><?php echo esc_html( $active ? lse_login_url() : site_url( 'wp-login.php' ) ); ?></code></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'lse_login_group' ); ?>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row"><label for="lse-slug">Login word</label></th>
				<td><code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input id="lse-slug" class="regular-text code" style="width:16rem" type="text" name="lse_login[slug]" value="<?php echo esc_attr( $s['slug'] ); ?>" placeholder="e.g. team-entrance-42" autocomplete="off" spellcheck="false">
				<p class="description">Letters, numbers, hyphens and underscores; at least 4 characters. Pick something not easy to guess. Leave empty to use the normal <code>wp-login.php</code>.</p>
				<p class="description">The new address is emailed to <?php echo esc_html( get_option( 'admin_email' ) ); ?> when you change it. <strong>Locked out?</strong> Add <code>define( 'LSE_DISABLE_HIDE_LOGIN', true );</code> to wp-config.php, or rename this plugin&rsquo;s folder.</p></td></tr>
		</table>
		<?php submit_button( 'Save login address' ); ?>
	</form>
	<?php
	if ( function_exists( 'lse_render_login_branding' ) ) {
		lse_render_login_branding();
	}
}

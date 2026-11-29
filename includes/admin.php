<?php
/**
 * Admin menu: top-level "Site Essentials" with Enquiries first, then one item per section.
 * Every section is also reachable from the tabs at the top of the page (admin.php?page=lse&tab=…).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lse_admin_tabs() {
	return [
		'contact'   => [ __( 'Contact Form', 'lightweight-site-essentials' ), 'lse_render_contact_tab' ],
		'spam'      => [ __( 'Spam Protection', 'lightweight-site-essentials' ), 'lse_render_spam_tab' ],
		'email'     => [ __( 'Email / SMTP', 'lightweight-site-essentials' ), 'lse_render_email_tab' ],
		'cookies'   => [ __( 'Cookies & Analytics', 'lightweight-site-essentials' ), 'lse_render_cookies_tab' ],
		'login'     => [ __( 'Login Page', 'lightweight-site-essentials' ), 'lse_render_login_tab' ],
		'redirects' => [ __( 'Redirects', 'lightweight-site-essentials' ), 'lse_render_redirects_tab' ],
		'notfound'  => [ __( '404 Log', 'lightweight-site-essentials' ), 'lse_render_404_tab' ],
		'revisions' => [ __( 'Revisions', 'lightweight-site-essentials' ), 'lse_render_revisions_tab' ],
	];
}

/** URL of a section. */
function lse_admin_url( $tab = '' ) {
	return admin_url( 'admin.php?page=lse' . ( $tab ? '&tab=' . $tab : '' ) );
}

/* Top-level menu (priority 9 so the Enquiries post type can attach to it). */
add_action( 'admin_menu', function () {
	add_menu_page(
		__( 'Lightweight Site Essentials', 'lightweight-site-essentials' ),
		__( 'Site Essentials', 'lightweight-site-essentials' ),
		'manage_options',
		'lse',
		'lse_render_settings',
		'dashicons-shield-alt',
		26
	);
	$first = true;
	foreach ( lse_admin_tabs() as $key => $t ) {
		// The first section uses the page's own slug; the rest link to its tab.
		add_submenu_page( 'lse', $t[0], $t[0], 'manage_options', $first ? 'lse' : 'admin.php?page=lse&tab=' . $key, $first ? 'lse_render_settings' : null );
		$first = false;
	}
}, 9 );

/* Put Enquiries first, and show the unread count on it and on the top-level item. */
add_action( 'admin_menu', function () {
	global $submenu, $menu;
	if ( empty( $submenu['lse'] ) ) {
		return;
	}
	$enq   = [];
	$other = [];
	foreach ( $submenu['lse'] as $item ) {
		if ( 'edit.php?post_type=lse_enquiry' === $item[2] ) {
			$enq[] = $item;
		} else {
			$other[] = $item;
		}
	}
	$n = function_exists( 'lse_enquiry_unread_count' ) ? lse_enquiry_unread_count() : 0;
	if ( $n ) {
		$badge = ' <span class="awaiting-mod"><span class="pending-count">' . (int) $n . '</span></span>';
		foreach ( $enq as $i => $item ) {
			$enq[ $i ][0] .= $badge;
		}
		foreach ( (array) $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'lse' === $item[2] ) {
				$menu[ $i ][0] .= $badge;
			}
		}
	}
	$submenu['lse'] = array_merge( $enq, $other ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
}, 999 );

/* Highlight the right submenu item for the current tab. */
add_filter( 'submenu_file', function ( $file, $parent ) {
	if ( 'lse' === $parent && isset( $_GET['page'] ) && 'lse' === $_GET['page'] ) {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$keys = array_keys( lse_admin_tabs() );
		if ( $tab && $tab !== $keys[0] && isset( lse_admin_tabs()[ $tab ] ) ) {
			return 'admin.php?page=lse&tab=' . $tab;
		}
		return 'lse';
	}
	return $file;
}, 10, 2 );

/* Every section shares the "lse" page, so WP titles them all after the first one; use the current tab's label instead. */
add_filter( 'admin_title', function ( $admin_title, $title ) {
	if ( ! isset( $_GET['page'] ) || 'lse' !== $_GET['page'] || empty( $_GET['tab'] ) ) {
		return $admin_title;
	}
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ) );
	$tabs = lse_admin_tabs();
	if ( ! isset( $tabs[ $tab ] ) || '' === (string) $title ) {
		return $admin_title;
	}
	$pos = strpos( $admin_title, $title );
	return false === $pos ? $admin_title : substr_replace( $admin_title, $tabs[ $tab ][0], $pos, strlen( $title ) );
}, 10, 2 );

/* Old location (Settings → Site Essentials): send bookmarks to the new one. */
add_action( 'admin_init', function () {
	global $pagenow;
	if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && 'lse' === $_GET['page'] ) {
		$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}, 1 );

/**
 * Shared page header: title on the left, "Lightweight Site Essentials v1.5.0 · by XllenTech Solutions" on the right,
 * then the section tabs. $active is a tab key, or 'enquiries'.
 */
function lse_admin_header( $title, $active ) {
	?>
	<div class="lse-head" style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:.25rem 1rem">
		<h1 style="margin-right:auto"><?php echo esc_html( $title ); ?></h1>
		<span class="lse-byline" style="font-size:13px;color:#646970">
			<?php esc_html_e( 'Lightweight Site Essentials', 'lightweight-site-essentials' ); ?> v<?php echo esc_html( LSE_VERSION ); ?>
			&middot; <?php esc_html_e( 'by', 'lightweight-site-essentials' ); ?>
			<a href="https://xllentech.com" target="_blank" rel="noopener" style="color:inherit">XllenTech Solutions</a>
		</span>
	</div>
	<nav class="nav-tab-wrapper" style="margin-bottom:1rem">
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=lse_enquiry' ) ); ?>" class="nav-tab<?php echo 'enquiries' === $active ? ' nav-tab-active' : ''; ?>"><?php esc_html_e( 'Enquiries', 'lightweight-site-essentials' ); ?></a>
		<?php foreach ( lse_admin_tabs() as $key => $t ) : ?>
			<a href="<?php echo esc_url( lse_admin_url( $key ) ); ?>" class="nav-tab<?php echo $active === $key ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $t[0] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php
}

function lse_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'lightweight-site-essentials' ) );
	}
	$tabs = lse_admin_tabs();
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	$tab  = isset( $tabs[ $tab ] ) ? $tab : array_key_first( $tabs );
	?>
	<div class="wrap">
		<?php lse_admin_header( $tabs[ $tab ][0], $tab ); ?>
		<?php call_user_func( $tabs[ $tab ][1] ); ?>
	</div>
	<?php
}

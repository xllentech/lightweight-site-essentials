<?php
/**
 * Admin menu: top-level "Site Essentials" with Enquiries first, then one item per section.
 * Every section is also reachable from the tabs at the top of the page (admin.php?page=xlse&tab=…).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_admin_tabs() {
	return [
		'contact'   => [ __( 'Contact Form', 'xllentech-lightweight-site-essentials' ), 'xlse_render_contact_tab' ],
		'spam'      => [ __( 'Spam Protection', 'xllentech-lightweight-site-essentials' ), 'xlse_render_spam_tab' ],
		'email'     => [ __( 'Email / SMTP', 'xllentech-lightweight-site-essentials' ), 'xlse_render_email_tab' ],
		'cookies'   => [ __( 'Cookies & Analytics', 'xllentech-lightweight-site-essentials' ), 'xlse_render_cookies_tab' ],
		'login'     => [ __( 'Login Page', 'xllentech-lightweight-site-essentials' ), 'xlse_render_login_tab' ],
		'redirects' => [ __( 'Redirects', 'xllentech-lightweight-site-essentials' ), 'xlse_render_redirects_tab' ],
		'notfound'  => [ __( '404 Log', 'xllentech-lightweight-site-essentials' ), 'xlse_render_404_tab' ],
		'revisions' => [ __( 'Revisions', 'xllentech-lightweight-site-essentials' ), 'xlse_render_revisions_tab' ],
		'uninstall' => [ __( 'Uninstall', 'xllentech-lightweight-site-essentials' ), 'xlse_render_uninstall_tab' ],
	];
}

/** URL of a section. */
function xlse_admin_url( $tab = '' ) {
	return admin_url( 'admin.php?page=xlse' . ( $tab ? '&tab=' . $tab : '' ) );
}

/* Top-level menu (priority 9 so the Enquiries post type can attach to it). */
add_action( 'admin_menu', function () {
	add_menu_page(
		__( 'XllenTech Lightweight Site Essentials', 'xllentech-lightweight-site-essentials' ),
		__( 'Site Essentials', 'xllentech-lightweight-site-essentials' ),
		'manage_options',
		'xlse',
		'xlse_render_settings',
		'dashicons-shield-alt',
		26
	);
	$first = true;
	foreach ( xlse_admin_tabs() as $key => $t ) {
		// The first section uses the page's own slug; the rest link to its tab.
		add_submenu_page( 'xlse', $t[0], $t[0], 'manage_options', $first ? 'xlse' : 'admin.php?page=xlse&tab=' . $key, $first ? 'xlse_render_settings' : null );
		$first = false;
	}
}, 9 );

/* Put Enquiries first, and show the unread count on it and on the top-level item. */
add_action( 'admin_menu', function () {
	global $submenu, $menu;
	if ( empty( $submenu['xlse'] ) ) {
		return;
	}
	$enq   = [];
	$other = [];
	foreach ( $submenu['xlse'] as $item ) {
		if ( 'edit.php?post_type=xlse_enquiry' === $item[2] ) {
			$enq[] = $item;
		} else {
			$other[] = $item;
		}
	}
	$n = function_exists( 'xlse_enquiry_unread_count' ) ? xlse_enquiry_unread_count() : 0;
	if ( $n ) {
		$badge = ' <span class="awaiting-mod"><span class="pending-count">' . (int) $n . '</span></span>';
		foreach ( $enq as $i => $item ) {
			$enq[ $i ][0] .= $badge;
		}
		foreach ( (array) $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'xlse' === $item[2] ) {
				$menu[ $i ][0] .= $badge;
			}
		}
	}
	$submenu['xlse'] = array_merge( $enq, $other ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
}, 999 );

/* Highlight the right submenu item for the current tab. */
add_filter( 'submenu_file', function ( $file, $parent ) {
	if ( 'xlse' === $parent && isset( $_GET['page'] ) && 'xlse' === $_GET['page'] ) {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$keys = array_keys( xlse_admin_tabs() );
		if ( $tab && $tab !== $keys[0] && isset( xlse_admin_tabs()[ $tab ] ) ) {
			return 'admin.php?page=xlse&tab=' . $tab;
		}
		return 'xlse';
	}
	return $file;
}, 10, 2 );

/* Every section shares the "xlse" page, so WP titles them all after the first one; use the current tab's label instead. */
add_filter( 'admin_title', function ( $admin_title, $title ) {
	if ( ! isset( $_GET['page'] ) || 'xlse' !== $_GET['page'] || empty( $_GET['tab'] ) ) {
		return $admin_title;
	}
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ) );
	$tabs = xlse_admin_tabs();
	if ( ! isset( $tabs[ $tab ] ) || '' === (string) $title ) {
		return $admin_title;
	}
	$pos = strpos( $admin_title, $title );
	return false === $pos ? $admin_title : substr_replace( $admin_title, $tabs[ $tab ][0], $pos, strlen( $title ) );
}, 10, 2 );

/* Old location (Settings → Site Essentials): send bookmarks to the new one. */
add_action( 'admin_init', function () {
	global $pagenow;
	if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && 'xlse' === $_GET['page'] ) {
		$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}, 1 );

/** Dashicon per section tab. */
function xlse_admin_tab_icons() {
	return [
		'enquiries' => 'email-alt',
		'contact'   => 'feedback',
		'spam'      => 'shield',
		'email'     => 'email',
		'cookies'   => 'privacy',
		'login'     => 'lock',
		'redirects' => 'randomize',
		'notfound'  => 'warning',
		'revisions' => 'backup',
		'uninstall' => 'trash',
	];
}

/**
 * Shared page header: a branded banner (plugin name, page title, version, credit) and the section tabs.
 * $active is a tab key, or 'enquiries'. The hr.wp-header-end tells WordPress to place admin notices below the tabs.
 */
function xlse_admin_header( $title, $active ) {
	$icons  = xlse_admin_tab_icons();
	$unread = function_exists( 'xlse_enquiry_unread_count' ) ? (int) xlse_enquiry_unread_count() : 0;
	$links  = [ 'enquiries' => [ __( 'Enquiries', 'xllentech-lightweight-site-essentials' ), admin_url( 'edit.php?post_type=xlse_enquiry' ) ] ];
	foreach ( xlse_admin_tabs() as $key => $t ) {
		$links[ $key ] = [ $t[0], xlse_admin_url( $key ) ];
	}
	?>
	<div class="xlse-hero">
		<div class="xlse-brand">
			<span class="xlse-logo" aria-hidden="true"><span class="dashicons dashicons-shield-alt"></span></span>
			<div>
				<p class="xlse-eyebrow"><?php esc_html_e( 'XllenTech Lightweight Site Essentials', 'xllentech-lightweight-site-essentials' ); ?></p>
				<h1><?php echo esc_html( $title ); ?></h1>
			</div>
		</div>
		<div class="xlse-meta">
			<span class="xlse-pill">v<?php echo esc_html( XLSE_VERSION ); ?></span>
			<span class="xlse-pill is-lime"><span class="dashicons dashicons-heart" aria-hidden="true"></span><?php esc_html_e( 'Free for life', 'xllentech-lightweight-site-essentials' ); ?></span>
			<a class="xlse-meta-link" href="https://xllentech.com" target="_blank" rel="noopener"><?php esc_html_e( 'by XllenTech Solutions', 'xllentech-lightweight-site-essentials' ); ?></a>
		</div>
	</div>
	<nav class="xlse-nav" aria-label="<?php esc_attr_e( 'Site Essentials sections', 'xllentech-lightweight-site-essentials' ); ?>">
		<?php foreach ( $links as $key => $l ) : ?>
			<a class="xlse-nav-link<?php echo $active === $key ? ' is-active' : ''; ?>" href="<?php echo esc_url( $l[1] ); ?>"<?php echo $active === $key ? ' aria-current="page"' : ''; ?>>
				<span class="dashicons dashicons-<?php echo esc_attr( $icons[ $key ] ?? 'admin-generic' ); ?>" aria-hidden="true"></span><?php echo esc_html( $l[0] ); ?>
				<?php if ( 'enquiries' === $key && $unread ) : ?><span class="xlse-count" title="<?php esc_attr_e( 'Unread', 'xllentech-lightweight-site-essentials' ); ?>"><?php echo (int) $unread; ?></span><?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<hr class="wp-header-end">
	<?php
}

function xlse_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'xllentech-lightweight-site-essentials' ) );
	}
	$tabs = xlse_admin_tabs();
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	$tab  = isset( $tabs[ $tab ] ) ? $tab : array_key_first( $tabs );
	?>
	<div class="wrap">
		<?php xlse_admin_header( $tabs[ $tab ][0], $tab ); ?>
		<?php call_user_func( $tabs[ $tab ][1] ); ?>
	</div>
	<?php
}

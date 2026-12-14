<?php
/**
 * Inline CSS/JS through the WordPress dependency system (wp_add_inline_style / wp_add_inline_script),
 * attached to file-less handles, so the plugin never prints its own style or script tags.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add inline CSS to a file-less style handle (registered and enqueued on first use).
 *
 * @param string $css    CSS code.
 * @param string $handle Style handle.
 */
function xlse_add_inline_css( $css, $handle = 'xlse-admin' ) {
	if ( ! wp_style_is( $handle, 'registered' ) ) {
		wp_register_style( $handle, false, [], XLSE_VERSION );
	}
	wp_enqueue_style( $handle );
	wp_add_inline_style( $handle, $css );
}

/**
 * Add inline JS to a file-less script handle printed in the footer (registered and enqueued on first use).
 *
 * @param string $js     JavaScript code.
 * @param string $handle Script handle.
 */
function xlse_add_inline_js( $js, $handle = 'xlse-admin' ) {
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		wp_register_script( $handle, false, [], XLSE_VERSION, true );
	}
	wp_enqueue_script( $handle );
	wp_add_inline_script( $handle, $js );
}

/** The current Site Essentials tab key on admin.php?page=xlse, or '' on any other screen. */
function xlse_admin_current_tab() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
	if ( ! is_admin() || ! isset( $_GET['page'] ) || 'xlse' !== sanitize_key( wp_unslash( $_GET['page'] ) ) || ! function_exists( 'xlse_admin_tabs' ) ) {
		return '';
	}
	$tabs = xlse_admin_tabs();
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	// phpcs:enable
	return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
}

/**
 * Sanitize a URL or site-relative path taken from a request ($_SERVER or a form).
 * Uses esc_url_raw(), which keeps %-encoding (sanitize_text_field() would strip it and break paths).
 * Relative values get a leading slash so esc_url_raw() treats them as paths, not host names.
 *
 * @param mixed $value Raw value (already unslashed).
 * @return string
 */
function xlse_sanitize_url_path( $value ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );
	if ( '' === $value ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $value ) ) {
		$value = '/' . ltrim( $value, '/' );
	}
	return esc_url_raw( $value );
}

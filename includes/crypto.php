<?php
/**
 * Secret storage: AES-256-CBC with a key derived from this site's auth salts.
 * If the salts change, stored secrets must be re-entered.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_key() {
	return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
}

function xlse_encrypt( $plain ) {
	$plain = (string) $plain;
	if ( '' === $plain ) {
		return '';
	}
	if ( ! function_exists( 'openssl_encrypt' ) ) {
		return 'plain:' . base64_encode( $plain );
	}
	$iv = random_bytes( 16 );
	$ct = openssl_encrypt( $plain, 'aes-256-cbc', xlse_key(), OPENSSL_RAW_DATA, $iv );
	return 'enc:' . base64_encode( $iv . $ct );
}

/** True when $value is already an encrypted/stored secret that decrypts on this site (never re-encrypt it). */
function xlse_is_stored_secret( $value ) {
	$value = (string) $value;
	return ( 0 === strpos( $value, 'enc:' ) || 0 === strpos( $value, 'plain:' ) ) && '' !== xlse_decrypt( $value );
}

/**
 * WordPress runs a setting's sanitize callback twice when the option is saved for the first time
 * (update_option → add_option). Remember the last result per option so the second pass is a no-op.
 */
function xlse_sanitize_once( $option, $in, callable $fn ) {
	static $last = [];
	if ( isset( $last[ $option ] ) && $in === $last[ $option ] ) {
		return $in;
	}
	return $last[ $option ] = $fn( $in );
}

function xlse_decrypt( $stored ) {
	$stored = (string) $stored;
	if ( 0 === strpos( $stored, 'plain:' ) ) {
		return (string) base64_decode( substr( $stored, 6 ) );
	}
	if ( 0 !== strpos( $stored, 'enc:' ) || ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}
	$raw = base64_decode( substr( $stored, 4 ) );
	$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', xlse_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
	return false === $out ? '' : $out;
}

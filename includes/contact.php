<?php
/**
 * Contact form: [xlse_contact_form]
 *
 * - Configurable fields (show/hide, required, label, placeholder, width, order, topic options).
 * - Designs: Design 1 (d1, rounded) and Design 2 (d2, follows the block theme's colour presets, incl. light/dark mode).
 *   Colours via CSS variables (--xlse-cf-*), so themes can match.
 * - Per-instance design: [xlse_contact_form design="d1"] or design="d2" (default: the saved setting).
 *   Older aliases ("rounded", "xllentech-corporate") still work so existing pages keep their design.
 * - Spam protection, no CAPTCHA needed: 1 honeypot, 2 signed timestamp (page-cache safe), 3 per-IP rate limit
 *   (real visitor IP behind Cloudflare), 4 input checks + length limits, 5 optional Cloudflare Turnstile.
 * - Every valid message is saved to the Enquiries inbox before it is emailed (see enquiries.php).
 * - Counters (bots / rate-limited / Turnstile / emailed) in one non-autoloaded option, written only on submit.
 * Admin: Site Essentials → Contact Form / Spam Protection.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Fields ---------- */

/** Built-in fields: key => [ type, defaults ]. Email is always shown and required. */
function xlse_cf_field_types() {
	return [
		'name'    => 'text',
		'company' => 'text',
		'email'   => 'email',
		'phone'   => 'tel',
		'subject' => 'text',
		'topic'   => 'select',
		'message' => 'textarea',
		'consent' => 'checkbox',
	];
}

function xlse_cf_default_fields() {
	return [
		'name'    => [ 'on' => 1, 'req' => 1, 'label' => 'Name', 'ph' => 'Your name', 'width' => 'half', 'order' => 10 ],
		'company' => [ 'on' => 1, 'req' => 1, 'label' => 'Company', 'ph' => 'Your company name', 'width' => 'half', 'order' => 20 ],
		'email'   => [ 'on' => 1, 'req' => 1, 'label' => 'Email', 'ph' => 'Your work email', 'width' => 'half', 'order' => 30 ],
		'phone'   => [ 'on' => 1, 'req' => 0, 'label' => 'Phone', 'ph' => 'Your phone number', 'width' => 'half', 'order' => 40 ],
		'subject' => [ 'on' => 1, 'req' => 0, 'label' => 'Subject', 'ph' => 'How can we help?', 'width' => 'full', 'order' => 50 ],
		'topic'   => [ 'on' => 0, 'req' => 0, 'label' => 'What can we help with?', 'ph' => 'Choose a topic', 'width' => 'full', 'order' => 55, 'options' => "Sales\nSupport\nPartnerships\nOther" ],
		'message' => [ 'on' => 1, 'req' => 0, 'label' => 'Inquiry details', 'ph' => 'Tell us a little about your inquiry', 'width' => 'full', 'order' => 60 ],
		'consent' => [ 'on' => 1, 'req' => 0, 'label' => 'I’m okay with getting emails to improve my experience.', 'ph' => '', 'width' => 'full', 'order' => 70 ],
	];
}

/** Max characters per field. */
function xlse_cf_limits() {
	return [ 'name' => 100, 'company' => 150, 'email' => 254, 'phone' => 40, 'subject' => 200, 'topic' => 100, 'message' => 5000, 'consent' => 3 ];
}

function xlse_cf_defaults() {
	return [
		'design'            => 'd1',
		'fields'            => xlse_cf_default_fields(),
		'button'            => 'Send Message',
		'note'              => '',
		'recipients'        => get_option( 'admin_email' ),
		'bcc'               => '',
		'from_name'         => get_bloginfo( 'name' ),
		'from_email'        => '',
		'subject_prefix'    => '[Website inquiry]',
		'success_message'   => 'Thank you! Your message has been sent. We’ll be in touch soon.',
		'autoreply'         => 0,
		'autoreply_subject' => 'We received your message',
		'autoreply_body'    => "Hi {name},\n\nThank you for contacting us. We have received your message and will get back to you shortly.\n\nBest regards,\n" . get_bloginfo( 'name' ),
		'turnstile'         => 0,
		'ts_site'           => '',
		'ts_secret'         => '',   // encrypted
		'rate'              => 5,    // messages per IP per 10 minutes
		'keep_days'         => 0,    // inbox retention (0 = keep)
	];
}

function xlse_cf_settings() {
	$s = wp_parse_args( (array) get_option( 'xlse_contact', [] ), xlse_cf_defaults() );
	// Merge field config with defaults so new built-in fields appear.
	$fields = [];
	foreach ( xlse_cf_default_fields() as $k => $def ) {
		$fields[ $k ] = wp_parse_args( (array) ( $s['fields'][ $k ] ?? [] ), $def );
	}
	$fields['email']['on']  = 1;
	$fields['email']['req'] = 1;
	uasort( $fields, function ( $a, $b ) {
		return (int) $a['order'] <=> (int) $b['order'];
	} );
	$s['fields'] = $fields;
	return $s;
}

/** Enabled fields in display order. */
function xlse_cf_active_fields( $s = null ) {
	$s = $s ?: xlse_cf_settings();
	return array_filter( $s['fields'], function ( $f ) {
		return ! empty( $f['on'] );
	} );
}

/** Designs: key => [ label, description ]. */
function xlse_cf_designs() {
	return [
		// [ label, description, legacy alias still accepted in the shortcode ].
		'd1' => [ 'Design 1', 'Soft tinted fields, rounded corners, labels with “(required)/(optional)”, pill button.', 'rounded' ],
		'd2' => [ 'Design 2', 'Monospace uppercase labels with * for required, crisp bordered fields, accent focus ring and the theme’s own button. Uses the theme’s colour presets, so it follows light/dark mode.', 'xllentech-corporate' ],
	];
}

/** Resolve a design key ("d1", "d2") or a legacy alias to a design key, falling back to $fallback. */
function xlse_cf_resolve_design( $want, $fallback = 'd1' ) {
	$want = sanitize_key( (string) $want );
	foreach ( xlse_cf_designs() as $k => $d ) {
		if ( $want === $k || ( isset( $d[2] ) && $want === $d[2] ) ) {
			return $k;
		}
	}
	return isset( xlse_cf_designs()[ $fallback ] ) ? $fallback : 'd1';
}

/* ---------- Helpers ---------- */

function xlse_cf_email_list( $raw ) {
	$out = [];
	foreach ( preg_split( '/[\s,;]+/', (string) $raw ) as $e ) {
		$e = sanitize_email( $e );
		if ( is_email( $e ) ) {
			$out[] = $e;
		}
	}
	return array_values( array_unique( $out ) );
}

/** Mail headers for messages from the form. Sender falls back to the Email / SMTP tab. */
function xlse_cf_headers( $s, $reply_to = '' ) {
	$h = [ 'Content-Type: text/plain; charset=UTF-8' ];
	if ( is_email( $s['from_email'] ) ) {
		$h[] = 'From: ' . str_replace( [ '"', "\r", "\n" ], '', $s['from_name'] ) . ' <' . $s['from_email'] . '>';
	}
	if ( $reply_to ) {
		$h[] = 'Reply-To: ' . $reply_to;
	}
	return $h;
}

function xlse_ip_in_cidr( $ip, $cidr ) {
	list( $net, $bits ) = explode( '/', $cidr );
	$ip  = @inet_pton( $ip );
	$net = @inet_pton( $net );
	if ( false === $ip || false === $net || strlen( $ip ) !== strlen( $net ) ) {
		return false;
	}
	$bits  = (int) $bits;
	$bytes = intdiv( $bits, 8 );
	if ( substr( $ip, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
		return false;
	}
	$rem = $bits % 8;
	if ( ! $rem ) {
		return true;
	}
	$mask = chr( ( 0xFF << ( 8 - $rem ) ) & 0xFF );
	return ( $ip[ $bytes ] & $mask ) === ( $net[ $bytes ] & $mask );
}

/** Visitor IP: CF-Connecting-IP only when the request really comes from Cloudflare (can't be forged). */
function xlse_client_ip() {
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
	if ( $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && $remote ) {
		foreach ( [ '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
			'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
			'2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' ] as $r ) {
			if ( xlse_ip_in_cidr( $remote, $r ) ) {
				return $cf;
			}
		}
	}
	return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : 'unknown';
}

function xlse_cf_turnstile_active( $s = null ) {
	$s = $s ?: xlse_cf_settings();
	return ! empty( $s['turnstile'] ) && '' !== $s['ts_site'] && '' !== $s['ts_secret'];
}

/** true, or an error code string. Fails closed. */
function xlse_cf_turnstile_verify( $token, $ip ) {
	if ( '' === $token ) {
		return 'missing-input-response';
	}
	// Server-side check of the visitor's Turnstile token (Cloudflare's siteverify API; see "External services" in readme.txt).
	$r = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [ // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- API call, not offloaded content.
		'timeout' => 8,
		'body'    => [ 'secret' => xlse_decrypt( xlse_cf_settings()['ts_secret'] ), 'response' => $token, 'remoteip' => $ip ],
	] );
	if ( is_wp_error( $r ) ) {
		return 'network-error';
	}
	$data = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( ! empty( $data['success'] ) ) {
		return true;
	}
	return ! empty( $data['error-codes'] ) ? implode( ',', (array) $data['error-codes'] ) : 'unknown';
}

/** Signed timestamp "<time>.<hmac>" — can't be forged without the site's keys; works with page caching. */
function xlse_cf_token( $t = null ) {
	$t = $t ?? time();
	return $t . '.' . substr( hash_hmac( 'sha256', 'xlse_contact|' . $t, wp_salt( 'nonce' ) ), 0, 24 );
}

/** ok | bad (missing/forged) | fast (< 3 s) | old (> 3 days) */
function xlse_cf_token_check( $token ) {
	if ( ! preg_match( '/^(\d{9,11})\.([a-f0-9]{24})$/', (string) $token, $m ) ) {
		return 'bad';
	}
	if ( ! hash_equals( substr( xlse_cf_token( (int) $m[1] ), -24 ), $m[2] ) ) {
		return 'bad';
	}
	$age = time() - (int) $m[1];
	if ( $age < 3 ) {
		return 'fast';
	}
	return $age > 3 * DAY_IN_SECONDS ? 'old' : 'ok';
}

/** Count an event: bot | rate | captcha | sent. */
function xlse_cf_count( $what ) {
	$s          = (array) get_option( 'xlse_contact_stats', [] );
	$s[ $what ] = (int) ( $s[ $what ] ?? 0 ) + 1;
	if ( 'sent' !== $what ) {
		$s['last'] = time();
	}
	if ( empty( $s['since'] ) ) {
		$s['since'] = time();
	}
	update_option( 'xlse_contact_stats', $s, false );
}

/**
 * Remember the last Turnstile failure (Cloudflare's error code + time) for the Spam protection tab.
 * A success is written only when it follows a failure, so normal submissions add no writes.
 *
 * @param true|string $verdict xlse_cf_turnstile_verify() result.
 */
function xlse_cf_turnstile_log( $verdict ) {
	$s = (array) get_option( 'xlse_contact_stats', [] );
	if ( true === $verdict ) {
		if ( empty( $s['ts_error'] ) || ( (int) ( $s['ts_ok'] ?? 0 ) ) >= (int) ( $s['ts_error']['time'] ?? 0 ) ) {
			return;
		}
		$s['ts_ok'] = time();
	} else {
		$s['ts_error'] = [ 'code' => substr( sanitize_text_field( (string) $verdict ), 0, 200 ), 'time' => time() ];
	}
	update_option( 'xlse_contact_stats', $s, false );
}

/** Plain-English meaning of a Turnstile error code (siteverify error-codes, plus this plugin's own). */
function xlse_cf_turnstile_explain( $codes ) {
	$map = [
		'missing-input-response' => 'No Turnstile token was sent with the form. Usually a bot posting directly; if real visitors see it, the widget did not load (blocked script, or the page was cached before Turnstile was turned on).',
		'invalid-input-response' => 'Cloudflare rejected the token. If this happens to real visitors, the site key and secret key almost certainly belong to different Turnstile widgets: copy the secret key of the same widget as the site key.',
		'invalid-input-secret'   => 'Cloudflare does not recognise the secret key. Re-enter it on the Contact Form tab (it must be re-entered if the site’s WordPress salts changed).',
		'missing-input-secret'   => 'No secret key was sent. The saved key could not be decrypted (e.g. the WordPress salts changed): re-enter it on the Contact Form tab.',
		'timeout-or-duplicate'   => 'The token expired (older than 5 minutes) or was already used, e.g. the form was submitted twice or left open too long. Occasional cases are normal.',
		'bad-request'            => 'Cloudflare could not read the verification request.',
		'internal-error'         => 'Temporary error at Cloudflare. Occasional cases are normal.',
		'network-error'          => 'This server could not reach Cloudflare’s Turnstile verification service (firewall, DNS or outbound connections blocked).',
		'unknown'                => 'Cloudflare answered without an error code.',
	];
	$out = [];
	foreach ( array_filter( array_map( 'trim', explode( ',', (string) $codes ) ) ) as $code ) {
		$out[] = $map[ $code ] ?? 'See Cloudflare’s Turnstile docs for this code.';
	}
	return implode( ' ', array_unique( $out ) );
}

/* ---------- Design CSS (printed once, only on pages with the form) ---------- */
function xlse_cf_css( $design ) {
	$base = '.xlse-cf{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.1rem 1.2rem;margin:0;scroll-margin-top:var(--xlse-cf-scroll-offset,7.5rem)}'
		. '.xlse-cf>*{margin:0}.xlse-cf .xlse-f{display:flex;flex-direction:column;gap:.4rem;min-width:0}.xlse-cf .is-full{grid-column:1/-1}'
		. '.xlse-cf .xlse-hp{position:absolute!important;left:-9999px;width:1px;height:1px;overflow:hidden}'
		. '.xlse-cf :is(input[type=text],input[type=email],input[type=tel],select,textarea){width:100%;box-sizing:border-box;font:inherit;margin:0}'
		. '.xlse-cf textarea{min-height:160px;resize:vertical}.xlse-cf .xlse-f-check{flex-direction:row;align-items:flex-start;gap:.6rem}.xlse-cf .xlse-f-check input{margin-top:.25rem;flex-shrink:0}'
		. '.xlse-cf .xlse-notice{grid-column:1/-1;margin:0;padding:.9rem 1.1rem}.xlse-cf .xlse-notice.is-success{background:#e8f6ee;color:#135c33}.xlse-cf .xlse-notice.is-error{background:#fdecee;color:#8a1424}'
		. '.xlse-cf .xlse-ts{grid-column:1/-1;min-height:65px}.xlse-cf .xlse-ts .cf-turnstile{width:100%}'
		. '.xlse-cf .xlse-actions{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap}.xlse-cf .xlse-note{margin:0;font-size:.88em;opacity:.8}'
		. '@media(max-width:640px){.xlse-cf{grid-template-columns:1fr}.xlse-cf .xlse-actions button{width:100%;justify-content:center}}';
	$d1 = '.xlse-cf.is-d1{--_bg:var(--xlse-cf-field-bg,#fff6f7);--_bd:var(--xlse-cf-border,rgba(82,27,33,.12));--_hv:var(--xlse-cf-hover,rgba(143,29,49,.3));--_ac:var(--xlse-cf-accent,#8f1d31);--_fb:var(--xlse-cf-focus-bg,#fff);--_lb:var(--xlse-cf-label,#2c1218);--_tx:var(--xlse-cf-text,inherit);--_btn:var(--xlse-cf-button,linear-gradient(135deg,#8f1d31 0%,#521b21 100%));--_sh:var(--xlse-cf-shadow,rgba(143,29,49,.85))}'
		. '.xlse-cf.is-d1 label{font-family:var(--xlse-cf-label-font,inherit);font-weight:500;font-size:.9rem;color:var(--_lb)}'
		. '.xlse-cf.is-d1 :is(input[type=text],input[type=email],input[type=tel],select,textarea){background:var(--_bg);color:var(--_tx);border:1.5px solid var(--_bd);border-radius:14px;padding:.9rem 1.05rem;transition:border-color .2s,box-shadow .2s,background-color .2s}'
		. '.xlse-cf.is-d1 :is(input,select,textarea):hover{border-color:var(--_hv)}'
		. '.xlse-cf.is-d1 :is(input,select,textarea):focus{outline:none;background:var(--_fb);border-color:var(--_ac);box-shadow:0 0 0 4px color-mix(in srgb,var(--_ac) 14%,transparent)}'
		. '.xlse-cf.is-d1 input[type=checkbox]{accent-color:var(--_ac);width:18px;height:18px}.xlse-cf.is-d1 .xlse-f-check label{font-family:inherit;font-weight:400;color:var(--_tx)}'
		. '.xlse-cf.is-d1 .xlse-notice{border-radius:14px}'
		. '.xlse-cf.is-d1 button{display:inline-flex;align-items:center;gap:.6rem;border:0;border-radius:999px;padding:1rem 1.9rem;font-family:var(--xlse-cf-label-font,inherit);font-weight:600;font-size:1rem;background:var(--_btn);color:#fff;cursor:pointer;box-shadow:0 12px 26px -12px var(--_sh);transition:transform .2s,box-shadow .2s}'
		. '.xlse-cf.is-d1 button:after{content:"";width:1.05em;height:1.05em;background:currentColor;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23000\' stroke-width=\'2.2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M4 12l16-8-6 16-3-7z\'/%3E%3C/svg%3E") center/contain no-repeat;mask:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23000\' stroke-width=\'2.2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M4 12l16-8-6 16-3-7z\'/%3E%3C/svg%3E") center/contain no-repeat}'
		. '.xlse-cf.is-d1 button:hover{transform:translateY(-2px);box-shadow:0 16px 30px -12px var(--_sh)}';
	// d2: Design 2. Falls back to the block theme's presets (--wp--preset--*), then to fixed colours.
	$d2 = '.xlse-cf.is-d2{gap:1rem 1.25rem;--_bg:var(--xlse-cf-field-bg,var(--wp--preset--color--base,#fff));--_bd:var(--xlse-cf-border,var(--wp--preset--color--line,#dfe4eb));--_ac:var(--xlse-cf-accent,var(--wp--preset--color--accent,#3f6d00));--_lb:var(--xlse-cf-label,var(--wp--preset--color--muted,#5b6678));--_tx:var(--xlse-cf-text,var(--wp--preset--color--contrast,inherit));--_fb:var(--xlse-cf-focus-bg,var(--_bg));--_lf:var(--xlse-cf-label-font,var(--wp--preset--font-family--mono,ui-monospace,SFMono-Regular,Menlo,Consolas,monospace))}'
		. '.xlse-cf.is-d2 label{font-family:var(--_lf);font-size:.8125rem;font-weight:400;letter-spacing:.06em;text-transform:uppercase;color:var(--_lb)}'
		. '.xlse-cf.is-d2 .is-req>label:after{content:" *";color:var(--_ac)}'
		. '.xlse-cf.is-d2 :is(input[type=text],input[type=email],input[type=tel],select,textarea){background:var(--_bg);color:var(--_tx);border:1px solid var(--_bd);border-radius:8px;padding:.8rem .95rem;font-size:1.0625rem;line-height:1.5;transition:border-color .2s,box-shadow .2s}'
		. '.xlse-cf.is-d2 textarea{min-height:8rem}'
		. '.xlse-cf.is-d2 .xlse-f select{appearance:none;-webkit-appearance:none;background-image:linear-gradient(45deg,transparent 50%,var(--_lb) 50%),linear-gradient(135deg,var(--_lb) 50%,transparent 50%);background-position:calc(100% - 18px) 50%,calc(100% - 13px) 50%;background-size:5px 5px;background-repeat:no-repeat;padding-right:2.5rem}'
		. '.xlse-cf.is-d2 :is(input,select,textarea):focus{outline:none;background-color:var(--_fb);border-color:var(--_ac);box-shadow:0 0 0 3px color-mix(in srgb,var(--_ac) 18%,transparent)}'
		. '.xlse-cf.is-d2 input[type=checkbox]{accent-color:var(--_ac);width:18px;height:18px}.xlse-cf.is-d2 .xlse-f-check label{font-family:inherit;font-size:.9375rem;letter-spacing:0;text-transform:none;color:var(--_tx)}'
		. '.xlse-cf.is-d2 .xlse-actions{flex-direction:row-reverse;margin-top:.5rem}.xlse-cf.is-d2 .xlse-actions .wp-block-button{margin:0}'
		. '.xlse-cf.is-d2 .xlse-note{font-size:.8125rem;color:var(--_lb);opacity:1}'
		. '.xlse-cf.is-d2 .xlse-notice{border:1px solid;border-radius:10px;font-size:.9375rem;padding:1rem 1.25rem}'
		. '.xlse-cf.is-d2 .xlse-notice.is-success{background:color-mix(in srgb,var(--_ac) 10%,transparent);border-color:color-mix(in srgb,var(--_ac) 45%,transparent);color:var(--_tx)}'
		. '.xlse-cf.is-d2 .xlse-notice.is-error{background:rgba(200,50,60,.08);border-color:rgba(200,50,60,.5);color:var(--_tx)}'
		. '.xlse-cf.is-d2 button{border:0;cursor:pointer}'
		. '.xlse-cf.is-d2 button:not(.wp-element-button){background:var(--xlse-cf-button,var(--_ac));color:#fff;border-radius:6px;padding:.9rem 1.5rem;font-family:var(--_lf);font-weight:600;font-size:.9375rem}'
		. '@media(max-width:640px){.xlse-cf.is-d2 .xlse-actions .wp-block-button{width:100%}}';
	$designs = [ 'd1' => $d1, 'd2' => $d2 ];
	return $base . ( $designs[ $design ] ?? $d1 );
}

/** Label text per design (d1: "Name (required)" / "Phone (optional)"). */
function xlse_cf_label( $key, $f, $design ) {
	$label = $f['label'];
	if ( 'd1' === $design && in_array( xlse_cf_field_types()[ $key ], [ 'text', 'email', 'tel', 'select' ], true ) ) {
		$label .= ! empty( $f['req'] ) ? ' (required)' : ' (optional)';
	}
	return $label;
}

/* ---------- Shortcode ---------- */
add_shortcode( 'xlse_contact_form', 'xlse_contact_form_shortcode' );

function xlse_contact_form_shortcode( $atts = [] ) {
	$s      = xlse_cf_settings();
	$atts   = shortcode_atts( [ 'design' => '' ], (array) $atts, 'xlse_contact_form' );
	$design = xlse_cf_resolve_design( '' !== $atts['design'] ? $atts['design'] : $s['design'] );
	$status = isset( $_GET['xlse_contact'] ) ? sanitize_key( wp_unslash( $_GET['xlse_contact'] ) ) : '';
	$types  = xlse_cf_field_types();
	if ( xlse_cf_turnstile_active( $s ) ) {
		// Cloudflare requires api.js to be loaded from its own servers (it may not be bundled or self-hosted).
		wp_enqueue_script( 'xlse-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, [ 'in_footer' => true, 'strategy' => 'defer' ] ); // phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent, WordPress.WP.EnqueuedResourceParameters.MissingVersion -- third-party service script, versioned by Cloudflare.
		// Match the widget to the theme's light/dark mode before Turnstile renders it.
		if ( ! wp_scripts()->get_data( 'xlse-turnstile', 'before' ) ) {
			wp_add_inline_script( 'xlse-turnstile', "(function(){var t=document.documentElement.getAttribute('data-theme');document.getElementById('xlse-turnstile').setAttribute('data-theme',t==='dark'||t==='light'?t:'auto');})();", 'before' );
		}
	}
	$msgs = [
		'sent'    => [ 'success', $s['success_message'] ],
		'invalid' => [ 'error', 'Please fill in the required fields and a valid email address.' ],
		'error'   => [ 'error', 'Sorry, your message could not be sent. Please email us directly.' ],
		'captcha' => [ 'error', 'Please complete the security check and try again.' ],
		'slow'    => [ 'error', 'Too many messages. Please try again in a few minutes.' ],
		'expired' => [ 'error', 'This page was open for a long time. Please send your message again.' ],
	];
	xlse_cf_enqueue_css( $design );
	ob_start();
	?>
	<form class="xlse-cf is-<?php echo esc_attr( $design ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="xlse-contact">
		<?php if ( isset( $msgs[ $status ] ) ) : ?>
			<p class="xlse-notice is-<?php echo esc_attr( $msgs[ $status ][0] ); ?>" role="<?php echo 'success' === $msgs[ $status ][0] ? 'status' : 'alert'; ?>"><?php echo esc_html( $msgs[ $status ][1] ); ?></p>
		<?php endif; ?>
		<input type="hidden" name="action" value="xlse_contact">
		<input type="hidden" name="xlse_back" value="<?php echo esc_url( get_permalink() ?: home_url( '/' ) ); ?>">
		<input type="hidden" name="xlse_ts" value="<?php echo esc_attr( xlse_cf_token() ); ?>">
		<?php
		if ( is_user_logged_in() ) {
			wp_nonce_field( 'xlse_contact_submit', 'xlse_nonce', false ); // Logged-in pages are not page-cached; see xlse_contact_handle().
		}
		?>
		<div class="xlse-hp" aria-hidden="true"><label>Website <input type="text" name="xlse_website" tabindex="-1" autocomplete="off"></label></div>
		<?php
		$auto = [ 'name' => 'name', 'company' => 'organization', 'email' => 'email', 'phone' => 'tel' ];
		foreach ( xlse_cf_active_fields( $s ) as $key => $f ) :
			$type = $types[ $key ];
			$id   = 'xlse-' . $key;
			$nm   = 'xlse_' . $key;
			$req  = ! empty( $f['req'] ) ? ' required' : '';
			$max  = (int) ( xlse_cf_limits()[ $key ] ?? 200 );
			$cls  = 'xlse-f xlse-f-' . $key . ( 'full' === $f['width'] || in_array( $type, [ 'textarea', 'checkbox' ], true ) ? ' is-full' : '' ) . ( ! empty( $f['req'] ) ? ' is-req' : '' );
			if ( 'checkbox' === $type ) :
				?>
				<p class="<?php echo esc_attr( $cls ); ?> xlse-f-check"><input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $nm ); ?>" value="1"<?php echo esc_attr( $req ); ?>><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $f['label'] ); ?></label></p>
			<?php elseif ( 'select' === $type ) : ?>
				<p class="<?php echo esc_attr( $cls ); ?>"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( xlse_cf_label( $key, $f, $design ) ); ?></label>
					<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $nm ); ?>"<?php echo esc_attr( $req ); ?>>
						<option value=""><?php echo esc_html( $f['ph'] ?: '—' ); ?></option>
						<?php
						$opts = array_filter( array_map( 'trim', preg_split( '/\R/', (string) ( $f['options'] ?? '' ) ) ) );
						// Pre-select from ?topic= (exact text or slug); themes can map their own links via the filter.
						$pre = (string) apply_filters( 'xlse_cf_selected_topic', isset( $_GET['topic'] ) ? sanitize_text_field( wp_unslash( $_GET['topic'] ) ) : '', $opts ); // phpcs:ignore WordPress.Security.NonceVerification
						foreach ( $opts as $o ) :
							$sel = '' !== $pre && ( $o === $pre || sanitize_title( $o ) === sanitize_title( $pre ) );
							?>
							<option<?php echo $sel ? ' selected' : ''; ?>><?php echo esc_html( $o ); ?></option>
						<?php endforeach; ?>
					</select></p>
			<?php elseif ( 'textarea' === $type ) : ?>
				<p class="<?php echo esc_attr( $cls ); ?>"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( xlse_cf_label( $key, $f, $design ) ); ?></label><textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $nm ); ?>" placeholder="<?php echo esc_attr( $f['ph'] ); ?>" maxlength="<?php echo (int) $max; ?>"<?php echo esc_attr( $req ); ?>></textarea></p>
			<?php else : ?>
				<p class="<?php echo esc_attr( $cls ); ?>"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( xlse_cf_label( $key, $f, $design ) ); ?></label><input id="<?php echo esc_attr( $id ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $nm ); ?>" placeholder="<?php echo esc_attr( $f['ph'] ); ?>" maxlength="<?php echo (int) $max; ?>"<?php echo isset( $auto[ $key ] ) ? ' autocomplete="' . esc_attr( $auto[ $key ] ) . '"' : ''; ?><?php echo esc_attr( $req ); ?>></p>
			<?php
			endif;
		endforeach;
		if ( xlse_cf_turnstile_active( $s ) ) :
			?>
			<div class="xlse-ts"><div class="cf-turnstile" id="xlse-turnstile" data-sitekey="<?php echo esc_attr( $s['ts_site'] ); ?>" data-size="flexible" data-action="contact"></div></div>
		<?php endif; ?>
		<div class="xlse-actions"><?php if ( 'd2' === $design ) : ?><div class="wp-block-button"><button type="submit" class="wp-block-button__link wp-element-button"><?php echo esc_html( $s['button'] ); ?></button></div><?php else : ?><button type="submit"><?php echo esc_html( $s['button'] ); ?></button><?php endif; ?><?php if ( '' !== $s['note'] ) : ?><p class="xlse-note"><?php echo esc_html( $s['note'] ); ?></p><?php endif; ?></div>
	</form>
	<?php
	return ob_get_clean();
}

/**
 * Contact form CSS for one design, through wp_add_inline_style (added once per design per page).
 *
 * @param string $design Design key.
 */
function xlse_cf_enqueue_css( $design ) {
	static $done = [];
	if ( ! empty( $done[ $design ] ) ) {
		return;
	}
	$done[ $design ] = true;
	xlse_add_inline_css( xlse_cf_css( $design ), 'xlse-contact-form' );
}

/* Load the form CSS in <head> when the page's content has the shortcode (a theme template calling it still gets it, in the footer). */
add_action( 'wp_enqueue_scripts', function () {
	$post = is_singular() ? get_post() : null;
	if ( ! $post || ! has_shortcode( (string) $post->post_content, 'xlse_contact_form' ) ) {
		return;
	}
	$default = xlse_cf_resolve_design( xlse_cf_settings()['design'] );
	preg_match_all( '/\[xlse_contact_form\b[^\]]*\bdesign=["\']?([a-z0-9_-]+)/i', (string) $post->post_content, $m );
	$designs = $m[1] ? array_map( fn( $d ) => xlse_cf_resolve_design( $d, $default ), $m[1] ) : [];
	if ( preg_match( '/\[xlse_contact_form(?![^\]]*\bdesign=)/i', (string) $post->post_content ) ) {
		$designs[] = $default;
	}
	foreach ( array_unique( $designs ) as $d ) {
		xlse_cf_enqueue_css( $d );
	}
} );

/* Spam Protection tab styles. */
add_action( 'admin_enqueue_scripts', function () {
	if ( 'spam' !== xlse_admin_current_tab() ) {
		return;
	}
	xlse_add_inline_css(
		<<<'CSS'
.xlse-spam .card{max-width:none;padding:1.25rem 1.5rem;margin:0 0 1.25rem}
.xlse-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.75rem;margin:1rem 0}
.xlse-stat{border:1px solid #dcdcde;border-radius:6px;padding:.8rem 1rem;background:#fff}.xlse-stat b{display:block;font-size:22px;line-height:1.3;font-weight:600}
.xlse-layers{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:.9rem}
.xlse-layer{border:1px solid #dcdcde;border-radius:6px;padding:.9rem 1.1rem;background:#f6f7f7}
.xlse-layer h3{display:flex;align-items:center;gap:.5rem;margin:.1rem 0 .5rem;font-size:14px}
.xlse-layer h3 span{display:inline-grid;place-items:center;width:22px;height:22px;border-radius:50%;background:#2271b1;color:#fff;font-size:12px}
.xlse-layer ul{list-style:disc;margin:.3rem 0 0 1.2rem}.xlse-layer p{margin:.3rem 0}.xlse-ok{color:#008a20;font-weight:600}.xlse-off{color:#787c82;font-weight:600}
.xlse-warn{color:#996800;font-weight:600}.xlse-opt{display:grid;grid-template-columns:200px 1fr;gap:.25rem 1.5rem;padding:.9rem 0;border-top:1px solid #f0f0f1}.xlse-opt:first-of-type{border-top:0}.xlse-opt p{margin:0}.xlse-ref{border-collapse:collapse;width:100%;max-width:900px}.xlse-ref th,.xlse-ref td{text-align:left;padding:.5rem .75rem;border-bottom:1px solid #f0f0f1;vertical-align:top}.xlse-ref th{width:170px;font-weight:400;color:#50575e}.xlse-ref code{font-size:12px}
CSS
	);
} );

/* ---------- Submission ---------- */
add_action( 'admin_post_nopriv_xlse_contact', 'xlse_contact_handle' );
add_action( 'admin_post_xlse_contact', 'xlse_contact_handle' );

/**
 * Public form submission (admin-post.php, logged-out visitors included).
 *
 * CSRF / nonces: a WordPress nonce protects a logged-in user's session, so it is verified for logged-in
 * submitters (their pages are not page-cached). Anonymous visitors have no session to protect, and a nonce
 * on cached pages expires after 12-24 hours and would block real visitors. For them the form carries a
 * signed timestamp (HMAC with the site's salts, see xlse_cf_token()), which can't be forged and is
 * checked below together with a honeypot, a rate limit and optional Cloudflare Turnstile.
 * Every field is sanitized as it is read.
 */
function xlse_contact_handle() {
	$back = isset( $_POST['xlse_back'] ) ? esc_url_raw( wp_unslash( $_POST['xlse_back'] ) ) : home_url( '/' );
	$back = wp_validate_redirect( $back, home_url( '/' ) );
	$go   = function ( $status ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'xlse_contact', $status, $back ) . '#xlse-contact' );
		exit;
	};

	// Layers 1 + 2: honeypot, signed timestamp. Bots get the normal "thank you".
	$check = xlse_cf_token_check( isset( $_POST['xlse_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['xlse_ts'] ) ) : '' );
	if ( ! empty( $_POST['xlse_website'] ) || 'bad' === $check || 'fast' === $check ) {
		xlse_cf_count( 'bot' );
		$go( 'sent' );
	}
	if ( 'old' === $check ) {
		$go( 'expired' );
	}
	if ( is_user_logged_in() && ( ! isset( $_POST['xlse_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['xlse_nonce'] ) ), 'xlse_contact_submit' ) ) ) {
		$go( 'expired' );
	}

	$s  = xlse_cf_settings();
	$ip = xlse_client_ip();
	// Layer 5 (optional): Turnstile.
	if ( xlse_cf_turnstile_active( $s ) ) {
		$token = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '';
		$verdict = xlse_cf_turnstile_verify( $token, $ip );
		xlse_cf_turnstile_log( $verdict );
		if ( true !== $verdict ) {
			xlse_cf_count( 'captcha' );
			$go( 'captcha' );
		}
	}
	// Layer 3: rate limit.
	$key  = 'xlse_cf_' . md5( $ip );
	$hits = (int) get_transient( $key );
	if ( $hits >= max( 1, (int) $s['rate'] ) ) {
		xlse_cf_count( 'rate' );
		$go( 'slow' );
	}
	set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );

	// Layer 4: input checks.
	$types  = xlse_cf_field_types();
	$limits = xlse_cf_limits();
	$f      = [];
	foreach ( xlse_cf_active_fields( $s ) as $k => $def ) {
		$key = 'xlse_' . $k;
		if ( 'checkbox' === $types[ $k ] ) {
			$v = empty( $_POST[ $key ] ) ? 'No' : 'Yes';
		} elseif ( 'textarea' === $types[ $k ] ) {
			$v = isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
		} elseif ( 'email' === $types[ $k ] ) {
			$v = isset( $_POST[ $key ] ) ? sanitize_email( wp_unslash( $_POST[ $key ] ) ) : '';
		} else {
			$v = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		if ( 'select' === $types[ $k ] && '' !== $v && ! in_array( $v, array_map( 'trim', preg_split( '/\R/', (string) ( $def['options'] ?? '' ) ) ), true ) ) {
			$v = '';
		}
		$v = mb_substr( $v, 0, $limits[ $k ] ?? 200 );
		if ( ! empty( $def['req'] ) && ( '' === $v || ( 'checkbox' === $types[ $k ] && 'No' === $v ) ) ) {
			$go( 'invalid' );
		}
		$f[ $k ] = [ 'label' => $def['label'], 'value' => $v ];
	}
	if ( ! is_email( $f['email']['value'] ?? '' ) ) {
		$go( 'invalid' );
	}

	$val     = function ( $k ) use ( $f ) {
		return $f[ $k ]['value'] ?? '';
	};
	$name    = $val( 'name' ) ?: $val( 'email' );
	$to      = apply_filters( 'xlse_contact_recipient', xlse_cf_email_list( $s['recipients'] ) ?: get_option( 'admin_email' ) );
	$subject = trim( $s['subject_prefix'] . ' ' . ( $val( 'subject' ) ?: ( $val( 'topic' ) ?: 'Message from ' . $name ) ) );
	$body    = '';
	foreach ( $f as $k => $row ) {
		if ( 'message' !== $k ) {
			$body .= ( 'consent' === $k ? 'OK with emails' : $row['label'] ) . ': ' . $row['value'] . "\n";
		}
	}
	$body   .= "\n" . $val( 'message' ) . "\n\n--\nSent from " . $back;
	$headers = xlse_cf_headers( $s, xlse_reply_to_address( 'xlse_contact', $f ) );
	foreach ( xlse_cf_email_list( $s['bcc'] ) as $b ) {
		$headers[] = 'Bcc: ' . $b;
	}

	// Save to the inbox first, so the message survives an email failure.
	$enquiry    = function_exists( 'xlse_enquiry_save' ) ? xlse_enquiry_save( $f, $back ) : 0;
	$mail_error = '';
	$catch      = function ( $e ) use ( &$mail_error ) {
		$mail_error = $e->get_error_message();
	};
	add_action( 'wp_mail_failed', $catch );
	$sent = wp_mail( $to, $subject, $body, $headers );
	remove_action( 'wp_mail_failed', $catch );
	if ( function_exists( 'xlse_enquiry_mail_status' ) ) {
		xlse_enquiry_mail_status( $enquiry, $sent, $mail_error );
	}
	if ( $sent ) {
		xlse_cf_count( 'sent' );
		if ( ! empty( $s['autoreply'] ) ) {
			$repl = [];
			foreach ( $f as $k => $row ) {
				$repl[ '{' . $k . '}' ] = $row['value'];
			}
			$reply_to = xlse_cf_email_list( $s['recipients'] );
			wp_mail( $val( 'email' ), $s['autoreply_subject'], strtr( $s['autoreply_body'], $repl ), xlse_cf_headers( $s, $reply_to ? $reply_to[0] : '' ) );
		}
	}
	$go( ( $sent || $enquiry ) ? 'sent' : 'error' );
}

/* ---------- Settings ---------- */
add_action( 'admin_init', function () {
	register_setting( 'xlse_contact_group', 'xlse_contact', [ 'type' => 'array', 'sanitize_callback' => 'xlse_cf_sanitize', 'default' => [] ] );
} );

function xlse_cf_sanitize( $in ) {
	return xlse_sanitize_once( 'xlse_contact', $in, 'xlse_cf_sanitize_inner' );
}

function xlse_cf_sanitize_inner( $in ) {
	$in  = is_array( $in ) ? $in : [];
	$old = xlse_cf_settings();
	$d   = xlse_cf_defaults();

	$fields = [];
	foreach ( xlse_cf_default_fields() as $k => $def ) {
		$r            = (array) ( $in['fields'][ $k ] ?? [] );
		$fields[ $k ] = [
			'on'    => 'email' === $k || ! empty( $r['on'] ) ? 1 : 0,
			'req'   => 'email' === $k || ! empty( $r['req'] ) ? 1 : 0,
			'label' => sanitize_text_field( $r['label'] ?? '' ) ?: $def['label'],
			'ph'    => sanitize_text_field( $r['ph'] ?? '' ),
			'width' => 'full' === ( $r['width'] ?? '' ) ? 'full' : 'half',
			'order' => (int) ( $r['order'] ?? $def['order'] ),
		];
		if ( 'select' === xlse_cf_field_types()[ $k ] ) {
			$fields[ $k ]['options'] = implode( "\n", array_filter( array_map( 'sanitize_text_field', preg_split( '/\R/', (string) ( $r['options'] ?? '' ) ) ) ) );
		}
	}

	$secret = $old['ts_secret'];
	$new    = trim( (string) wp_unslash( $in['ts_secret'] ?? '' ) );
	if ( ! empty( $in['ts_secret_clear'] ) ) {
		$secret = '';
	} elseif ( '' !== $new ) {
		$secret = xlse_is_stored_secret( $new ) ? $new : xlse_encrypt( preg_replace( '/[^A-Za-z0-9_\-.]/', '', $new ) );
	}
	$from = sanitize_email( $in['from_email'] ?? '' );
	if ( '' !== trim( (string) ( $in['from_email'] ?? '' ) ) && ! is_email( $from ) ) {
		add_settings_error( 'xlse_contact', 'from', 'The “From email” address is not valid. It was not saved.' );
		$from = $old['from_email'];
	}
	if ( ! xlse_cf_email_list( $in['recipients'] ?? '' ) ) {
		add_settings_error( 'xlse_contact', 'to', 'Enter at least one valid recipient address. The previous recipients were kept.' );
	}
	return [
		'design'            => xlse_cf_resolve_design( $in['design'] ?? '' ),
		'fields'            => $fields,
		'button'            => sanitize_text_field( $in['button'] ?? '' ) ?: $d['button'],
		'note'              => sanitize_text_field( $in['note'] ?? '' ),
		'recipients'        => implode( ', ', xlse_cf_email_list( $in['recipients'] ?? '' ) ) ?: $old['recipients'],
		'bcc'               => implode( ', ', xlse_cf_email_list( $in['bcc'] ?? '' ) ),
		'from_name'         => sanitize_text_field( $in['from_name'] ?? '' ),
		'from_email'        => is_email( $from ) ? $from : '',
		'subject_prefix'    => sanitize_text_field( $in['subject_prefix'] ?? '' ),
		'success_message'   => sanitize_text_field( $in['success_message'] ?? '' ) ?: $d['success_message'],
		'autoreply'         => empty( $in['autoreply'] ) ? 0 : 1,
		'autoreply_subject' => sanitize_text_field( $in['autoreply_subject'] ?? '' ) ?: $d['autoreply_subject'],
		'autoreply_body'    => sanitize_textarea_field( $in['autoreply_body'] ?? '' ) ?: $d['autoreply_body'],
		'turnstile'         => empty( $in['turnstile'] ) ? 0 : 1,
		'ts_site'           => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $in['ts_site'] ?? '' ) ),
		'ts_secret'         => $secret,
		'rate'              => max( 1, min( 100, (int) ( $in['rate'] ?? 5 ) ) ),
		'keep_days'         => max( 0, min( 3650, (int) ( $in['keep_days'] ?? 0 ) ) ),
	];
}

/* Test email to the form's recipients. */
add_action( 'admin_post_xlse_cf_test', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'xlse_cf_test' );
	$s       = xlse_cf_settings();
	$targets = xlse_cf_email_list( $s['recipients'] ) ?: [ get_option( 'admin_email' ) ];
	$error   = '';
	$catch   = function ( $e ) use ( &$error ) {
		$error = $e->get_error_message();
	};
	add_action( 'wp_mail_failed', $catch );
	$ok = wp_mail( $targets, trim( $s['subject_prefix'] . ' Test email' ), 'This is a test of the contact form email settings on ' . home_url( '/' ) . ".\nIf you received it, contact form messages will reach this address.", xlse_cf_headers( $s ) );
	remove_action( 'wp_mail_failed', $catch );
	set_transient( 'xlse_cf_test_' . get_current_user_id(), $ok
		? [ 'success', 'Test email sent to ' . implode( ', ', $targets ) . '. Check the inbox (and spam folder).' ]
		: [ 'error', 'Test email failed' . ( $error ? ': ' . $error : '.' ) ], 120 );
	wp_safe_redirect( admin_url( 'admin.php?page=xlse&tab=contact' ) );
	exit;
} );

function xlse_render_contact_tab() {
	$s = xlse_cf_settings();
	$n = 'xlse_contact';
	settings_errors( 'xlse_contact' );
	$t = get_transient( 'xlse_cf_test_' . get_current_user_id() );
	if ( is_array( $t ) ) {
		delete_transient( 'xlse_cf_test_' . get_current_user_id() );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $t[0] ), esc_html( $t[1] ) );
	}
	$types = xlse_cf_field_types();
	?>
	<p style="max-width:900px">Add the form to any page with the shortcode <code>[xlse_contact_form]</code> (in a Shortcode block). To use a specific design on one page, add it to the shortcode, e.g. <code>[xlse_contact_form design="d1"]</code> (Design 1) or <code>design="d2"</code> (Design 2); otherwise the design chosen below is used. Links can pre-select the Topic with <code>?topic=</code>. Every message is saved under <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=xlse_enquiry' ) ); ?>">Enquiries</a> and emailed to the addresses below; replies go straight to the visitor (<em>Reply-To</em>, see <a href="<?php echo esc_url( admin_url( 'admin.php?page=xlse&tab=email#xlse-reply-to' ) ); ?>">Form replies</a>). Delivery (SMTP) is set on the <a href="<?php echo esc_url( admin_url( 'admin.php?page=xlse&tab=email' ) ); ?>">Email / SMTP</a> tab.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'xlse_contact_group' ); ?>
		<h2 class="title">Design</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row">Form design</th><td><fieldset>
				<?php foreach ( xlse_cf_designs() as $k => $dsg ) : ?>
					<label style="display:block;margin-bottom:.4rem"><input type="radio" name="<?php echo esc_attr( $n ); ?>[design]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['design'], $k ); ?>> <strong><?php echo esc_html( $dsg[0] ); ?></strong> — <?php echo esc_html( $dsg[1] ); ?></label>
				<?php endforeach; ?>
				<p class="description">Colours can be matched to your theme with CSS variables: <code>--xlse-cf-accent</code>, <code>--xlse-cf-button</code>, <code>--xlse-cf-field-bg</code>, <code>--xlse-cf-border</code>, <code>--xlse-cf-label</code>, <code>--xlse-cf-text</code>, <code>--xlse-cf-focus-bg</code>, <code>--xlse-cf-label-font</code>. <code>--xlse-cf-scroll-offset</code> keeps the confirmation message clear of a sticky header after sending (default 7.5rem).</p>
			</fieldset></td></tr>
		</table>

		<h2 class="title">Fields</h2>
		<table class="widefat striped" style="max-width:1100px">
			<thead><tr><th style="width:110px">Field</th><th style="width:50px">Show</th><th style="width:70px">Required</th><th>Label</th><th>Placeholder</th><th style="width:90px">Width</th><th style="width:70px">Order</th></tr></thead>
			<tbody>
			<?php foreach ( $s['fields'] as $k => $f ) : $p = $n . '[fields][' . $k . ']'; $fixed = 'email' === $k; ?>
				<tr>
					<td><strong><?php echo esc_html( ucfirst( $k ) ); ?></strong><br><span class="description"><?php echo esc_html( $types[ $k ] ); ?></span></td>
					<td><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[on]" value="1" <?php checked( $f['on'], 1 ); ?><?php disabled( $fixed ); ?> aria-label="Show <?php echo esc_attr( $k ); ?>"></td>
					<td><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[req]" value="1" <?php checked( $f['req'], 1 ); ?><?php disabled( $fixed ); ?> aria-label="<?php echo esc_attr( $k ); ?> required"></td>
					<td><input type="text" class="widefat" name="<?php echo esc_attr( $p ); ?>[label]" value="<?php echo esc_attr( $f['label'] ); ?>"></td>
					<td><?php if ( 'checkbox' !== $types[ $k ] ) : ?><input type="text" class="widefat" name="<?php echo esc_attr( $p ); ?>[ph]" value="<?php echo esc_attr( $f['ph'] ); ?>"><?php endif; ?>
						<?php if ( 'select' === $types[ $k ] ) : ?><textarea class="widefat" rows="3" name="<?php echo esc_attr( $p ); ?>[options]" placeholder="One option per line" style="margin-top:.3rem"><?php echo esc_textarea( $f['options'] ?? '' ); ?></textarea><?php endif; ?></td>
					<td><?php if ( ! in_array( $types[ $k ], [ 'textarea', 'checkbox' ], true ) ) : ?><select name="<?php echo esc_attr( $p ); ?>[width]"><option value="half" <?php selected( $f['width'], 'half' ); ?>>Half</option><option value="full" <?php selected( $f['width'], 'full' ); ?>>Full</option></select><?php else : ?>Full<input type="hidden" name="<?php echo esc_attr( $p ); ?>[width]" value="full"><?php endif; ?></td>
					<td><input type="number" class="small-text" name="<?php echo esc_attr( $p ); ?>[order]" value="<?php echo (int) $f['order']; ?>"></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">Email is always shown and required. Lower order numbers come first; two “Half” fields in a row sit side by side. The Topic field is a dropdown — list its options one per line.</p>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-cf-btn">Button text</label></th><td><input id="xlse-cf-btn" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[button]" value="<?php echo esc_attr( $s['button'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="xlse-cf-note">Note next to the button</label></th><td><input id="xlse-cf-note" class="large-text" type="text" name="<?php echo esc_attr( $n ); ?>[note]" value="<?php echo esc_attr( $s['note'] ); ?>" placeholder="e.g. We’ll only use your details to respond to your enquiry."><p class="description">Optional.</p></td></tr>
		</table>

		<h2 class="title">Email</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-cf-to">Send messages to</label></th><td><input id="xlse-cf-to" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[recipients]" value="<?php echo esc_attr( $s['recipients'] ); ?>"><p class="description">One or more addresses, separated by commas.</p></td></tr>
			<tr><th scope="row"><label for="xlse-cf-bcc">BCC</label></th><td><input id="xlse-cf-bcc" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[bcc]" value="<?php echo esc_attr( $s['bcc'] ); ?>"><p class="description">Optional hidden copies.</p></td></tr>
			<tr><th scope="row"><label for="xlse-cf-fn">From name</label></th><td><input id="xlse-cf-fn" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="xlse-cf-fe">From email</label></th><td><input id="xlse-cf-fe" class="regular-text" type="email" name="<?php echo esc_attr( $n ); ?>[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="noreply@<?php echo esc_attr( preg_replace( '/^(www|new|staging)\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?>"><p class="description">Optional. Leave empty to use the sender from the Email / SMTP tab (recommended).</p></td></tr>
			<tr><th scope="row"><label for="xlse-cf-sp">Subject prefix</label></th><td><input id="xlse-cf-sp" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[subject_prefix]" value="<?php echo esc_attr( $s['subject_prefix'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="xlse-cf-ok">Success message</label></th><td><input id="xlse-cf-ok" class="large-text" type="text" name="<?php echo esc_attr( $n ); ?>[success_message]" value="<?php echo esc_attr( $s['success_message'] ); ?>"></td></tr>
			<tr><th scope="row">Auto-reply</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[autoreply]" value="1" <?php checked( $s['autoreply'], 1 ); ?>> Send the visitor a confirmation email</label></td></tr>
			<tr><th scope="row"><label for="xlse-cf-as">Auto-reply subject</label></th><td><input id="xlse-cf-as" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[autoreply_subject]" value="<?php echo esc_attr( $s['autoreply_subject'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="xlse-cf-ab">Auto-reply message</label></th><td><textarea id="xlse-cf-ab" class="large-text" rows="6" name="<?php echo esc_attr( $n ); ?>[autoreply_body]"><?php echo esc_textarea( $s['autoreply_body'] ); ?></textarea><p class="description">Placeholders: <code>{name}</code>, <code>{company}</code>, <code>{email}</code>, <code>{subject}</code>, <code>{topic}</code>.</p></td></tr>
		</table>

		<h2 class="title">Spam protection</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-cf-rate">Rate limit</label></th><td><input id="xlse-cf-rate" class="small-text" type="number" min="1" max="100" name="<?php echo esc_attr( $n ); ?>[rate]" value="<?php echo (int) $s['rate']; ?>"> messages per visitor per 10 minutes</td></tr>
			<tr><th scope="row">Cloudflare Turnstile</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[turnstile]" value="1" <?php checked( $s['turnstile'], 1 ); ?>> Require the Turnstile check (optional extra layer)</label>
				<?php // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- a link to the Cloudflare dashboard, not loaded content. ?>
				<p class="description">Create a free widget at <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener">Cloudflare → Turnstile</a> and add your domain(s) as allowed hostnames. Status: <strong><?php echo xlse_cf_turnstile_active( $s ) ? 'active' : 'off'; ?></strong>.</p></td></tr>
			<tr><th scope="row"><label for="xlse-cf-tss">Site key</label></th><td><input id="xlse-cf-tss" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[ts_site]" value="<?php echo esc_attr( $s['ts_site'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="xlse-cf-tsk">Secret key</label></th><td><input id="xlse-cf-tsk" class="regular-text code" type="password" name="<?php echo esc_attr( $n ); ?>[ts_secret]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $s['ts_secret'] ? 'Saved — leave empty to keep' : ''; ?>">
				<?php if ( '' !== $s['ts_secret'] ) : ?><label style="margin-left:8px"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[ts_secret_clear]" value="1"> Remove saved key</label><?php endif; ?>
				<p class="description">Stored encrypted and never shown again.</p></td></tr>
		</table>

		<h2 class="title">Enquiries inbox</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-cf-keep">Keep enquiries</label></th><td><input id="xlse-cf-keep" class="small-text" type="number" min="0" max="3650" name="<?php echo esc_attr( $n ); ?>[keep_days]" value="<?php echo (int) $s['keep_days']; ?>"> days &nbsp;<span class="description">0 = keep until you delete them</span></td></tr>
		</table>
		<?php submit_button( 'Save contact form settings' ); ?>
	</form>
	<h2 class="title">Send a test email</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="xlse_cf_test"><?php wp_nonce_field( 'xlse_cf_test' ); ?>
		<p>Sends a test message to the recipients above using the saved settings. <?php submit_button( 'Send test email', 'secondary', 'submit', false ); ?></p>
	</form>
	<?php
}

/* ---------- Spam protection tab ---------- */
add_action( 'admin_post_xlse_cf_reset', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'xlse_cf_reset' );
	delete_option( 'xlse_contact_stats' );
	wp_safe_redirect( admin_url( 'admin.php?page=xlse&tab=spam&reset=1' ) );
	exit;
} );

function xlse_render_spam_tab() {
	$st       = (array) get_option( 'xlse_contact_stats', [] );
	$n        = function ( $k ) use ( $st ) {
		return number_format_i18n( (int) ( $st[ $k ] ?? 0 ) );
	};
	$s        = xlse_cf_settings();
	$remote   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$behindcf = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && xlse_client_ip() !== $remote;
	$last     = ! empty( $st['last'] ) ? sprintf( '%s ago', human_time_diff( (int) $st['last'] ) ) : 'never';
	$since    = ! empty( $st['since'] ) ? wp_date( get_option( 'date_format' ), (int) $st['since'] ) : '';
	$inbox    = (int) ( wp_count_posts( 'xlse_enquiry' )->private ?? 0 );
	if ( isset( $_GET['reset'] ) ) {
		echo '<div class="notice notice-success"><p>Counters reset.</p></div>';
	}
	?>
	<div class="xlse-spam">
	<div class="card">
		<h2>How the contact form blocks spam</h2>
		<p>The contact form has four layers of protection built in. They are invisible to real visitors &mdash; no puzzles &mdash; and need no setup. An optional fifth layer (Cloudflare Turnstile) can be added if spam starts getting through.</p>
		<div class="xlse-stats">
			<div class="xlse-stat"><b><?php echo esc_html( $n( 'bot' ) ); ?></b>Bot submissions blocked</div>
			<div class="xlse-stat"><b><?php echo esc_html( $n( 'rate' ) ); ?></b>Rate-limited attempts</div>
			<?php if ( xlse_cf_turnstile_active( $s ) || ! empty( $st['captcha'] ) ) : ?><div class="xlse-stat"><b><?php echo esc_html( $n( 'captcha' ) ); ?></b>Failed Turnstile checks</div><?php endif; ?>
			<div class="xlse-stat"><b><?php echo esc_html( number_format_i18n( $inbox ) ); ?></b><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=xlse_enquiry' ) ); ?>">Enquiries received</a></div>
			<div class="xlse-stat"><b style="font-size:16px"><?php echo esc_html( $last ); ?></b>Last blocked attempt</div>
		</div>
		<p class="description">Counted since <?php echo $since ? esc_html( $since ) : 'the first submission'; ?>. Counters are written only when the form is submitted &mdash; nothing runs on normal page views.
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=xlse_cf_reset' ), 'xlse_cf_reset' ) ); ?>" onclick="return confirm('Reset all counters to zero?')">Reset counters</a></p>
		<div class="xlse-layers">
			<div class="xlse-layer"><h3><span>1</span>Honeypot field</h3><p>The form contains a hidden &ldquo;website&rdquo; field that people never see. Simple bots fill in every field they find &mdash; if that field has anything in it, the submission is treated as spam.</p></div>
			<div class="xlse-layer"><h3><span>2</span>Signed timestamp</h3><p>When the page loads, the form receives a hidden timestamp signed with your site&rsquo;s secret keys, which bots can&rsquo;t forge. On submit:</p>
				<ul><li>Missing or tampered signature &rarr; spam (blocks bots posting directly without loading the page).</li><li>Sent within 3 seconds of the page loading &rarr; spam (no human types that fast).</li><li>Page opened more than 3 days ago &rarr; the visitor is asked to send again.</li></ul><p>Works with page caching, unlike WordPress nonces.</p></div>
			<div class="xlse-layer"><h3><span>3</span>Rate limiting</h3><p>Each visitor IP address can send <?php echo (int) $s['rate']; ?> messages per 10 minutes. Further attempts are refused with an error message.</p>
				<p>Behind Cloudflare, the visitor&rsquo;s real IP address is used &mdash; not Cloudflare&rsquo;s (only when the request truly comes from Cloudflare, so it can&rsquo;t be faked). <?php echo $behindcf ? '<span class="xlse-ok">Cloudflare detected &#10003;</span>' : '<span class="xlse-off">Not behind Cloudflare &mdash; the connecting IP is used.</span>'; ?></p></div>
			<div class="xlse-layer"><h3><span>4</span>Input checks</h3><ul><li>Required fields and a valid email address are enforced.</li><li>Every field is cleaned (sanitized) before it is saved or emailed, with length limits (e.g. name 100, subject 200, message 5,000 characters).</li><li>Dropdown answers must be one of your options. Email headers are built only from cleaned values, so the form can&rsquo;t be abused to add extra recipients.</li></ul></div>
			<div class="xlse-layer"><h3><span>5</span>Cloudflare Turnstile <span style="background:none;color:#646970;width:auto;font-size:12px;font-weight:400">(optional)</span></h3><p>A privacy-friendly check from Cloudflare, usually invisible. Verified on the server; if it fails, nothing is sent. <?php echo xlse_cf_turnstile_active( $s ) ? '<span class="xlse-ok">Active &#10003;</span>' : '<span class="xlse-off">Off</span> &mdash; turn on in the <a href="' . esc_url( admin_url( 'admin.php?page=xlse&tab=contact' ) ) . '">Contact Form tab</a>.'; ?></p>
				<?php if ( ! empty( $st['ts_error']['code'] ) ) : ?>
					<?php $ts_fixed = (int) ( $st['ts_ok'] ?? 0 ) >= (int) ( $st['ts_error']['time'] ?? 0 ); ?>
					<p><strong>Last failed check:</strong> <code><?php echo esc_html( $st['ts_error']['code'] ); ?></code> &mdash; <?php echo esc_html( sprintf( '%s ago', human_time_diff( (int) $st['ts_error']['time'] ) ) ); ?>.
						<?php echo $ts_fixed ? '<span class="xlse-ok">Passed again ' . esc_html( sprintf( '%s ago', human_time_diff( (int) $st['ts_ok'] ) ) ) . ' &#10003;</span>' : ''; ?></p>
					<p class="description"><?php echo esc_html( xlse_cf_turnstile_explain( $st['ts_error']['code'] ) ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<p style="margin-top:1rem"><strong>Bots are not told they were caught.</strong> When layer 1 or 2 catches a bot, it is shown the normal &ldquo;Thank you&rdquo; confirmation, so it has no reason to adapt. Nothing is saved or emailed.</p>
	</div>
	<div class="card">
		<h2>What it doesn&rsquo;t do</h2>
		<ul style="list-style:disc;margin-left:1.2rem">
			<li><strong>No content filtering.</strong> Messages full of links or spam keywords are not checked.</li>
			<li><strong>Advanced bots</strong> that run a real browser and wait a few seconds can get past layers 1 and 2 &mdash; Turnstile (layer 5) stops most of those.</li>
			<li><strong>Human spammers</strong> typing messages by hand get through &mdash; rate limiting only slows them down.</li>
		</ul>
		<p>For a business site this stops the vast majority of automated form spam. Every message that gets through is saved under <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=xlse_enquiry' ) ); ?>">Enquiries</a>, so you&rsquo;ll notice quickly if spam increases.</p>
	</div>

	<?php
	$ts_on  = xlse_cf_turnstile_active( $s );
	?>
	<div class="card">
		<h2>If spam starts getting through</h2>
		<div class="xlse-opt"><div><strong>Cloudflare Turnstile</strong><br><span class="<?php echo $ts_on ? 'xlse-ok' : 'xlse-warn'; ?>"><?php echo $ts_on ? 'Active &#10003;' : 'Not added'; ?></span></div>
			<p>Recommended first step. A free, privacy-friendly, usually invisible check from Cloudflare<?php echo $behindcf ? ' (which this site already uses)' : ''; ?>. Stops browser-based bots that pass the built-in layers. Add your keys in the <a href="<?php echo esc_url( admin_url( 'admin.php?page=xlse&tab=contact' ) ); ?>">Contact Form tab</a>.</p></div>
		<p class="description" style="margin-top:.5rem">It doesn&rsquo;t change how the form looks for normal visitors.</p>
	</div>

	<div class="card">
		<h2>Technical reference</h2>
		<table class="xlse-ref"><tbody>
			<tr><th>Form</th><td>Shortcode <code>[xlse_contact_form]</code> (optional <code>design="d1|d2"</code>) &rarr; <code>xlse_contact_form_shortcode()</code>; filter <code>xlse_cf_selected_topic</code> pre-selects the Topic</td></tr>
			<tr><th>Form handler</th><td><code>includes/contact.php</code> &rarr; <code>xlse_contact_handle()</code> (via <code>admin-post.php?action=xlse_contact</code>)</td></tr>
			<tr><th>Limits</th><td>min <code>3</code> s, max page age <code>3</code> days, rate <code><?php echo (int) $s['rate']; ?></code> per <code>10</code> min per IP; field lengths in <code>xlse_cf_limits()</code></td></tr>
			<tr><th>Honeypot field</th><td><code>xlse_website</code></td></tr>
			<tr><th>Signature</th><td><code>hash_hmac( 'sha256', 'xlse_contact|' . timestamp, wp_salt( 'nonce' ) )</code> &mdash; changes if the site&rsquo;s security keys/salts change</td></tr>
			<tr><th>Rate-limit storage</th><td>Transient per hashed IP (<code>xlse_cf_{md5(ip)}</code>), real IP via <code>xlse_client_ip()</code></td></tr>
			<tr><th>Counters</th><td>Option <code>xlse_contact_stats</code> (not autoloaded; written only on submit)</td></tr>
			<tr><th>Settings</th><td>Option <code>xlse_contact</code> (Turnstile secret encrypted)</td></tr>
			<tr><th>Saved enquiries</th><td>Private post type <code>xlse_enquiry</code>, fields in meta <code>_xlse_fields</code>; delivery status <code>_xlse_mail</code> = sent / failed</td></tr>
		</tbody></table>
	</div>
	</div>
	<?php
}

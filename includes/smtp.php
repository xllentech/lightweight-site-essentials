<?php
/**
 * SMTP for all WordPress email + site-wide sender.
 *
 * Password is stored encrypted and never printed back. Alternatively define it in wp-config.php:
 *     define( 'XLSE_SMTP_PASS', 'your-password' );
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_smtp_defaults() {
	return [
		'enabled'    => 0,
		'host'       => '',
		'port'       => 587,
		'encryption' => 'tls',   // none | ssl | tls
		'auth'       => 1,
		'username'   => '',
		'password'   => '',      // encrypted
		'from_email' => '',
		'from_name'  => get_bloginfo( 'name' ),
		'force_from' => 0,
	];
}

function xlse_smtp_settings() {
	$saved = get_option( 'xlse_smtp', [] );
	return wp_parse_args( is_array( $saved ) ? $saved : [], xlse_smtp_defaults() );
}

function xlse_smtp_password() {
	if ( defined( 'XLSE_SMTP_PASS' ) ) {
		return (string) XLSE_SMTP_PASS;
	}
	return xlse_decrypt( xlse_smtp_settings()['password'] );
}

/* Route all outgoing mail through SMTP. */
add_action( 'phpmailer_init', function ( $phpmailer ) {
	$s = xlse_smtp_settings();
	if ( empty( $s['enabled'] ) || '' === $s['host'] ) {
		return;
	}
	$phpmailer->isSMTP();
	$phpmailer->Host        = $s['host'];
	$phpmailer->Port        = (int) $s['port'];
	$phpmailer->SMTPSecure  = in_array( $s['encryption'], [ 'ssl', 'tls' ], true ) ? $s['encryption'] : '';
	$phpmailer->SMTPAutoTLS = 'none' !== $s['encryption'];
	$phpmailer->SMTPAuth    = ! empty( $s['auth'] );
	if ( $phpmailer->SMTPAuth ) {
		$phpmailer->Username = $s['username'];
		$phpmailer->Password = xlse_smtp_password();
	}
	$phpmailer->Timeout = 20;
	if ( is_email( $phpmailer->From ) ) {
		$phpmailer->Sender = $phpmailer->From; // envelope sender = From (SPF alignment)
	}
}, 20 );

/* Site-wide sender: replace WordPress's default address, or always when "force" is on. */
add_filter( 'wp_mail_from', function ( $from ) {
	$s = xlse_smtp_settings();
	if ( ! is_email( $s['from_email'] ) ) {
		return $from;
	}
	return ( ! empty( $s['force_from'] ) || 0 === strpos( $from, 'wordpress@' ) ) ? $s['from_email'] : $from;
}, 50 );

add_filter( 'wp_mail_from_name', function ( $name ) {
	$s = xlse_smtp_settings();
	if ( ! is_email( $s['from_email'] ) || '' === $s['from_name'] ) {
		return $name;
	}
	return ( ! empty( $s['force_from'] ) || 'WordPress' === $name ) ? $s['from_name'] : $name;
}, 50 );

add_action( 'admin_init', function () {
	register_setting( 'xlse_smtp_group', 'xlse_smtp', [ 'type' => 'array', 'sanitize_callback' => 'xlse_smtp_sanitize', 'default' => [] ] );
} );

function xlse_smtp_sanitize( $in ) {
	return xlse_sanitize_once( 'xlse_smtp', $in, 'xlse_smtp_sanitize_inner' );
}

function xlse_smtp_sanitize_inner( $in ) {
	$in  = is_array( $in ) ? $in : [];
	$old = xlse_smtp_settings();
	$out = [
		'enabled'    => empty( $in['enabled'] ) ? 0 : 1,
		'host'       => preg_replace( '/[^a-z0-9.\-]/i', '', (string) ( $in['host'] ?? '' ) ),
		'port'       => max( 1, min( 65535, (int) ( $in['port'] ?? 587 ) ) ),
		'encryption' => in_array( $in['encryption'] ?? '', [ 'none', 'ssl', 'tls' ], true ) ? $in['encryption'] : 'tls',
		'auth'       => empty( $in['auth'] ) ? 0 : 1,
		'username'   => sanitize_text_field( $in['username'] ?? '' ),
		'password'   => $old['password'],
		'from_email' => '',
		'from_name'  => sanitize_text_field( $in['from_name'] ?? '' ),
		'force_from' => empty( $in['force_from'] ) ? 0 : 1,
	];
	$pass = isset( $in['password'] ) ? (string) wp_unslash( $in['password'] ) : '';
	if ( ! empty( $in['password_clear'] ) ) {
		$out['password'] = '';
	} elseif ( '' !== $pass ) {
		// Already-stored (encrypted) values pass through unchanged — never encrypt twice.
		$out['password'] = xlse_is_stored_secret( $pass ) ? $pass : xlse_encrypt( $pass );
	}
	$from = sanitize_email( $in['from_email'] ?? '' );
	if ( is_email( $from ) ) {
		$out['from_email'] = $from;
	} elseif ( '' !== trim( (string) ( $in['from_email'] ?? '' ) ) ) {
		add_settings_error( 'xlse_smtp', 'from', __( 'The sender email address is not valid.', 'xllentech-lightweight-site-essentials' ) );
	}
	if ( $out['enabled'] && '' === $out['host'] ) {
		add_settings_error( 'xlse_smtp', 'host', __( 'SMTP is enabled but no SMTP host is set, so email is still sent the default way.', 'xllentech-lightweight-site-essentials' ) );
	}
	return $out;
}

/* Test email. */
add_action( 'admin_post_xlse_mail_test', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'xlse_mail_test', 'xlse_test_nonce' );
	$to    = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
	$to    = is_email( $to ) ? $to : get_option( 'admin_email' );
	$error = '';
	$catch = function ( $e ) use ( &$error ) {
		$error = $e->get_error_message();
	};
	add_action( 'wp_mail_failed', $catch );
	$s   = xlse_smtp_settings();
	$via = ( $s['enabled'] && $s['host'] ) ? 'SMTP (' . $s['host'] . ':' . $s['port'] . ')' : __( 'the server’s default mail', 'xllentech-lightweight-site-essentials' );
	/* translators: %s: site name */
	$ok = wp_mail( $to, sprintf( __( 'SMTP test from %s', 'xllentech-lightweight-site-essentials' ), get_bloginfo( 'name' ) ),
		'This is a test email from ' . home_url( '/' ) . "\n\nSent via {$via}.\nIf you received it, email from the website is working.",
		[ 'Content-Type: text/plain; charset=UTF-8' ] );
	remove_action( 'wp_mail_failed', $catch );
	set_transient( 'xlse_mail_test_' . get_current_user_id(), $ok
		? [ 'success', "Test email sent to {$to} via {$via}. Check the inbox (and spam folder)." ]
		: [ 'error', 'Test email failed via ' . $via . ( $error ? ': ' . $error : '.' ) ], 120 );
	wp_safe_redirect( admin_url( 'admin.php?page=xlse&tab=email' ) );
	exit;
} );

function xlse_mail_test_notice() {
	$key  = 'xlse_mail_test_' . get_current_user_id();
	$test = get_transient( $key );
	if ( is_array( $test ) ) {
		delete_transient( $key );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $test[0] ), esc_html( $test[1] ) );
	}
}

function xlse_render_email_tab() {
	$s        = xlse_smtp_settings();
	$n        = 'xlse_smtp';
	$has_pass = defined( 'XLSE_SMTP_PASS' ) || '' !== $s['password'];
	settings_errors( 'xlse_smtp' );
	xlse_mail_test_notice();
	?>
	<p style="max-width:850px">Send all website email (forms, password resets, notifications) through your email provider&rsquo;s SMTP server for reliable delivery.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" autocomplete="off">
		<?php settings_fields( 'xlse_smtp_group' ); ?>
		<h2 class="title">Sender</h2>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row"><label for="xlse-from">From email</label></th>
				<td><input id="xlse-from" class="regular-text" type="email" name="<?php echo esc_attr( $n ); ?>[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="noreply@<?php echo esc_attr( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>">
				<p class="description">Used instead of WordPress&rsquo;s default <code>wordpress@<?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></code>. With SMTP, use an address your SMTP account may send as.</p></td></tr>
			<tr><th scope="row"><label for="xlse-fromname">From name</label></th>
				<td><input id="xlse-fromname" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>"></td></tr>
			<tr><th scope="row">Force sender</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[force_from]" value="1" <?php checked( $s['force_from'], 1 ); ?>> Use this sender for <strong>all</strong> emails, even when a form or plugin sets its own</label>
				<p class="description">Recommended with providers that reject other senders (Google Workspace, Microsoft 365).</p></td></tr>
		</table>

		<h2 class="title">SMTP server</h2>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row">Use SMTP</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> Send email through the SMTP server below</label></td></tr>
			<tr><th scope="row"><label for="xlse-host">SMTP host</label></th>
				<td><input id="xlse-host" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[host]" value="<?php echo esc_attr( $s['host'] ); ?>" placeholder="smtp.example.com">
				<p class="description">Examples: <code>smtp.gmail.com</code>, <code>smtp.office365.com</code>, <code>smtp.hostinger.com</code>, <code>smtp.sendgrid.net</code>, <code>smtp.mailgun.org</code>.</p></td></tr>
			<tr><th scope="row"><label for="xlse-enc">Encryption</label></th>
				<td><select id="xlse-enc" name="<?php echo esc_attr( $n ); ?>[encryption]">
					<option value="tls" <?php selected( $s['encryption'], 'tls' ); ?>>TLS / STARTTLS (port 587 — recommended)</option>
					<option value="ssl" <?php selected( $s['encryption'], 'ssl' ); ?>>SSL (port 465)</option>
					<option value="none" <?php selected( $s['encryption'], 'none' ); ?>>None (port 25 — not recommended)</option>
				</select></td></tr>
			<tr><th scope="row"><label for="xlse-port">Port</label></th>
				<td><input id="xlse-port" class="small-text" type="number" min="1" max="65535" name="<?php echo esc_attr( $n ); ?>[port]" value="<?php echo esc_attr( $s['port'] ); ?>"></td></tr>
			<tr><th scope="row">Authentication</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[auth]" value="1" <?php checked( $s['auth'], 1 ); ?>> My server requires a username and password</label></td></tr>
			<tr><th scope="row"><label for="xlse-user">Username</label></th>
				<td><input id="xlse-user" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[username]" value="<?php echo esc_attr( $s['username'] ); ?>" autocomplete="off"></td></tr>
			<tr><th scope="row"><label for="xlse-pass">Password</label></th>
				<td>
				<?php if ( defined( 'XLSE_SMTP_PASS' ) ) : ?>
					<input id="xlse-pass" class="regular-text" type="password" value="••••••••" disabled>
					<p class="description">Set in <code>wp-config.php</code> (<code>XLSE_SMTP_PASS</code>).</p>
				<?php else : ?>
					<input id="xlse-pass" class="regular-text" type="password" name="<?php echo esc_attr( $n ); ?>[password]" value="" autocomplete="new-password" placeholder="<?php echo $has_pass ? 'Saved — leave empty to keep' : ''; ?>">
					<?php if ( $has_pass ) : ?>
						<label style="margin-left:8px"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[password_clear]" value="1"> Remove saved password</label>
					<?php endif; ?>
					<p class="description">Stored encrypted and never shown again. For Google Workspace or Microsoft 365 use an <em>app password</em>. Or define it in <code>wp-config.php</code>: <code>define( 'XLSE_SMTP_PASS', '…' );</code></p>
				<?php endif; ?>
				</td></tr>
		</table>
		<?php submit_button( 'Save email settings' ); ?>
	</form>

	<h2 class="title">Send a test email</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="xlse_mail_test">
		<?php wp_nonce_field( 'xlse_mail_test', 'xlse_test_nonce' ); ?>
		<p><label for="xlse-test-to" class="screen-reader-text">Send test to</label>
			<input id="xlse-test-to" class="regular-text" type="email" name="to" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
			<?php submit_button( 'Send test email', 'secondary', 'submit', false ); ?></p>
		<p class="description">Uses the <strong>saved</strong> settings. Save first if you changed anything.</p>
	</form>
	<?php
	xlse_render_reply_to_section();
}

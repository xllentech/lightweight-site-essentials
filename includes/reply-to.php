<?php
/**
 * Reply-To for form emails: hitting "Reply" on a form notification answers the visitor, not the website.
 *
 * - Every form that emails the site sets Reply-To to an email address entered in the form.
 * - When a form has more than one email field (e.g. "Parent 1 email" and "Parent 2 email"), the admin picks
 *   which one is used, per form, under Site Essentials → Email / SMTP → Form replies. Default: the field
 *   keyed "email", else the form's first email field. If the chosen field was left empty, the next filled
 *   email field is used instead.
 * - Other forms (e.g. a theme's own forms) join in with the `xlse_reply_to_forms` filter and build their
 *   header with xlse_reply_to_address(). Form ids are namespaced, e.g. "hac:hall-booking".
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every form that emails the site, with its email fields.
 *
 * @return array form id => [ 'title' => string, 'group' => string, 'emails' => [ field key => label ] ]
 */
function xlse_reply_to_forms() {
	$forms = [
		'xlse_contact' => [
			'title'  => __( 'Contact form', 'xllentech-lightweight-site-essentials' ) . ' [xlse_contact_form]',
			'group'  => 'Site Essentials',
			'emails' => [ 'email' => function_exists( 'xlse_cf_settings' ) ? ( xlse_cf_settings()['fields']['email']['label'] ?? 'Email' ) : 'Email' ],
		],
	];
	$forms = apply_filters( 'xlse_reply_to_forms', $forms );
	return array_filter( (array) $forms, fn( $f ) => is_array( $f ) && ! empty( $f['emails'] ) && is_array( $f['emails'] ) );
}

/** Saved choices: form id => email field key. */
function xlse_reply_to_settings() {
	$saved = get_option( 'xlse_reply_to', [] );
	return is_array( $saved ) ? $saved : [];
}

/**
 * The email field used for Reply-To in one form.
 *
 * @param string     $form_id Form id.
 * @param array|null $emails  The form's email fields (key => label); default: from xlse_reply_to_forms().
 */
function xlse_reply_to_field( $form_id, $emails = null ) {
	if ( null === $emails ) {
		$emails = xlse_reply_to_forms()[ $form_id ]['emails'] ?? [ 'email' => 'Email' ];
	}
	$emails = (array) $emails;
	$saved  = (string) ( xlse_reply_to_settings()[ $form_id ] ?? '' );
	if ( '' !== $saved && isset( $emails[ $saved ] ) ) {
		return $saved;
	}
	return isset( $emails['email'] ) ? 'email' : (string) array_key_first( $emails );
}

/**
 * The Reply-To header value for a submission, e.g. Jane Doe <jane@example.com>, or '' if no email was entered.
 *
 * @param string     $form_id Form id (see xlse_reply_to_forms()).
 * @param array      $fields  Submitted fields: key => [ 'label' => …, 'value' => … ].
 * @param array|null $emails  The form's email fields (key => label); default: from xlse_reply_to_forms().
 */
function xlse_reply_to_address( $form_id, $fields, $emails = null ) {
	if ( null === $emails ) {
		$emails = xlse_reply_to_forms()[ $form_id ]['emails'] ?? [ 'email' => 'Email' ];
	}
	$chosen = xlse_reply_to_field( $form_id, $emails );
	$order  = array_unique( array_merge( [ $chosen ], array_keys( (array) $emails ) ) );
	$value  = function ( $k ) use ( $fields ) {
		return trim( (string) ( is_array( $fields[ $k ] ?? null ) ? ( $fields[ $k ]['value'] ?? '' ) : ( $fields[ $k ] ?? '' ) ) );
	};
	foreach ( $order as $key ) {
		$email = sanitize_email( $value( $key ) );
		if ( ! $email || ! is_email( $email ) ) {
			continue;
		}
		// The matching name: "name" for "email", "p2_name" for "p2_email"; none if the form has no such field.
		$name_key = 'email' === $key ? 'name' : str_replace( 'email', 'name', $key );
		// No quotes: wp_mail() passes everything before "<" to PHPMailer as the name, which would escape them
		// (To: "\"Jane\"" <…>). Commas and semicolons are removed too, since wp_mail() splits Reply-To on commas.
		$name     = $name_key !== $key ? trim( preg_replace( '/\s+/', ' ', str_replace( [ '"', '\\', "\r", "\n", '<', '>', ',', ';' ], ' ', $value( $name_key ) ) ) ) : '';
		$reply    = '' !== $name ? $name . ' <' . $email . '>' : $email;
		return (string) apply_filters( 'xlse_reply_to_address', $reply, $form_id, $fields, $key );
	}
	return '';
}

/* ---------- Settings (shown on the Email / SMTP tab) ---------- */

add_action( 'admin_init', function () {
	register_setting( 'xlse_reply_to_group', 'xlse_reply_to', [ 'type' => 'array', 'sanitize_callback' => 'xlse_reply_to_sanitize', 'default' => [] ] );
} );

function xlse_reply_to_sanitize( $in ) {
	return xlse_sanitize_once( 'xlse_reply_to', $in, 'xlse_reply_to_sanitize_inner' );
}

function xlse_reply_to_sanitize_inner( $in ) {
	$in  = is_array( $in ) ? $in : [];
	$out = xlse_reply_to_settings(); // Keep choices for forms that are not loaded right now (e.g. another theme's).
	foreach ( xlse_reply_to_forms() as $id => $form ) {
		$key = isset( $in[ $id ] ) ? (string) $in[ $id ] : '';
		if ( '' !== $key && isset( $form['emails'][ $key ] ) ) {
			$out[ $id ] = $key;
		} else {
			unset( $out[ $id ] );
		}
	}
	return $out;
}

function xlse_render_reply_to_section() {
	$forms = xlse_reply_to_forms();
	settings_errors( 'xlse_reply_to' );
	?>
	<h2 class="title" id="xlse-reply-to">Form replies (Reply-To)</h2>
	<p style="max-width:850px">Form emails are sent from the website&rsquo;s address, with <em>Reply-To</em> set to the email the visitor entered, so pressing <strong>Reply</strong> answers them directly. When a form asks for more than one email, choose which one replies go to. If that field was left empty, the form&rsquo;s other email is used.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'xlse_reply_to_group' ); ?>
		<table class="widefat striped" style="max-width:900px">
			<thead><tr><th>Form</th><th>Source</th><th>Replies go to</th></tr></thead>
			<tbody>
			<?php foreach ( $forms as $id => $form ) : ?>
				<?php $current = xlse_reply_to_field( $id, $form['emails'] ); ?>
				<tr>
					<td><label for="xlse-rt-<?php echo esc_attr( sanitize_html_class( $id ) ); ?>"><strong><?php echo esc_html( $form['title'] ?? $id ); ?></strong></label></td>
					<td><?php echo esc_html( $form['group'] ?? '' ); ?></td>
					<td>
					<?php if ( count( $form['emails'] ) > 1 ) : ?>
						<select id="xlse-rt-<?php echo esc_attr( sanitize_html_class( $id ) ); ?>" name="xlse_reply_to[<?php echo esc_attr( $id ); ?>]">
							<?php foreach ( $form['emails'] as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current, $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<?php echo esc_html( reset( $form['emails'] ) ); ?> <span class="description">(the form&rsquo;s only email field)</span>
						<input type="hidden" name="xlse_reply_to[<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( $current ); ?>">
					<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php submit_button( 'Save reply settings' ); ?>
	</form>
	<?php
}

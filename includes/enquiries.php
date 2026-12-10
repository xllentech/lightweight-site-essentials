<?php
/**
 * Enquiries inbox: every valid contact-form message is saved here before it is emailed,
 * so nothing is lost if email delivery fails.
 *
 * - Admin menu "Enquiries" (admins only), unread counter, read-only detail view with "Reply by email".
 * - Email delivery status per enquiry (sent / failed + error).
 * - Export: Excel (.xlsx, every cell plain text) or CSV (UTF-8 with BOM, formula-injection guard).
 * - Optional automatic deletion after N days, and WordPress personal-data export/erase integration.
 * - Stores whatever fields the form is configured with (meta _lse_fields).
 * - Other forms (e.g. a theme's own forms) can save here too with
 *   lse_enquiry_save( $fields, $page_url, 'Form name' ); the form name is stored in
 *   _lse_form and shown as the "Form" column, with a filter and a per-form export.
 * Bots and blocked attempts are never stored.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LSE_ENQ = 'lse_enquiry';

add_action( 'init', function () {
	register_post_type( LSE_ENQ, [
		'labels'              => [
			'name'               => 'Enquiries',
			'singular_name'      => 'Enquiry',
			'menu_name'          => 'Enquiries',
			'all_items'          => 'Enquiries',
			'edit_item'          => 'Enquiry',
			'search_items'       => 'Search enquiries',
			'not_found'          => 'No enquiries yet.',
			'not_found_in_trash' => 'No enquiries in the trash.',
		],
		'public'              => false,
		'show_ui'             => true,
		'show_in_menu'        => 'lse', // under Site Essentials
		'show_in_rest'        => false,
		'exclude_from_search' => true,
		'publicly_queryable'  => false,
		'supports'            => [ 'title' ],
		'capability_type'     => 'post',
		'capabilities'        => [
			'create_posts'       => 'do_not_allow',
			'edit_post'          => 'manage_options',
			'read_post'          => 'manage_options',
			'delete_post'        => 'manage_options',
			'edit_posts'         => 'manage_options',
			'edit_others_posts'  => 'manage_options',
			'delete_posts'       => 'manage_options',
			'publish_posts'      => 'manage_options',
			'read_private_posts' => 'manage_options',
		],
		'map_meta_cap'        => false,
	] );
} );

/**
 * Save an enquiry. Returns post ID or 0.
 *
 * @param array  $f    [ key => [ 'label' => ..., 'value' => ... ] ]. Keys name, email, company,
 *                     phone, subject, topic and consent fill the list columns; 'message' becomes
 *                     the message body. Any other keys are stored and shown/exported as-is.
 * @param string $page URL of the page the form was sent from.
 * @param string $form Optional form name for enquiries from other forms ('' = the contact form).
 */
function lse_enquiry_save( array $f, $page, $form = '' ) {
	$v     = function ( $k ) use ( $f ) {
		return $f[ $k ]['value'] ?? '';
	};
	$title = $v( 'name' ) ?: $v( 'email' );
	if ( '' !== $v( 'company' ) ) {
		$title .= ' — ' . $v( 'company' );
	}
	$id = wp_insert_post( [
		'post_type'    => LSE_ENQ,
		'post_status'  => 'private',
		'post_title'   => wp_strip_all_tags( $title ),
		'post_content' => $v( 'message' ),
	], true );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, '_lse_fields', $f );
	update_post_meta( $id, '_lse_email', $v( 'email' ) );
	update_post_meta( $id, '_lse_page', esc_url_raw( $page ) );
	update_post_meta( $id, '_lse_mail', 'pending' );
	update_post_meta( $id, '_lse_unread', 1 );
	$form = trim( wp_strip_all_tags( (string) $form ) );
	if ( '' !== $form ) {
		update_post_meta( $id, '_lse_form', mb_substr( $form, 0, 100 ) );
	}
	do_action( 'lse_enquiry_saved', (int) $id, $f, $page, $form );
	return (int) $id;
}

function lse_enquiry_mail_status( $id, $sent, $error = '' ) {
	if ( $id ) {
		update_post_meta( $id, '_lse_mail', $sent ? 'sent' : 'failed' );
		if ( ! $sent && $error ) {
			update_post_meta( $id, '_lse_mail_error', mb_substr( $error, 0, 300 ) );
		}
	}
}

/** Value of one field of an enquiry. */
function lse_enquiry_value( $id, $key ) {
	$f = (array) get_post_meta( $id, '_lse_fields', true );
	return (string) ( $f[ $key ]['value'] ?? '' );
}

/** Form name of an enquiry ('Contact form' for the built-in form). */
function lse_enquiry_form( $id ) {
	$form = (string) get_post_meta( $id, '_lse_form', true );
	return '' !== $form ? $form : 'Contact form';
}

/** Distinct form names that have enquiries (excluding the built-in contact form). */
function lse_enquiry_forms() {
	global $wpdb;
	return $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
		 WHERE m.meta_key = '_lse_form' AND p.post_type = %s ORDER BY m.meta_value", LSE_ENQ
	) );
}

/** Query args for one form: '' = all, '_contact' = built-in contact form, else a form name. */
function lse_enquiry_form_query( $form ) {
	if ( '' === $form ) {
		return [];
	}
	if ( '_contact' === $form ) {
		return [ [ 'key' => '_lse_form', 'compare' => 'NOT EXISTS' ] ];
	}
	return [ [ 'key' => '_lse_form', 'value' => $form ] ];
}

function lse_enquiry_unread_count() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
		 WHERE m.meta_key = '_lse_unread' AND p.post_type = %s AND p.post_status = 'private'", LSE_ENQ
	) );
}

/* ---------- List screen ---------- */
add_filter( 'manage_' . LSE_ENQ . '_posts_columns', function () {
	return [
		'cb'          => '<input type="checkbox">',
		'title'       => 'From',
		'lse_email'   => 'Email',
		'lse_phone'   => 'Phone',
		'lse_subject' => 'Subject / topic',
		'lse_form'    => 'Form',
		'lse_consent' => 'OK with emails',
		'lse_mail'    => 'Email delivery',
		'date'        => 'Received',
	];
} );

add_action( 'manage_' . LSE_ENQ . '_posts_custom_column', function ( $col, $id ) {
	switch ( $col ) {
		case 'lse_email':
			$e = lse_enquiry_value( $id, 'email' );
			echo $e ? '<a href="mailto:' . esc_attr( $e ) . '">' . esc_html( $e ) . '</a>' : '—';
			break;
		case 'lse_phone':
			echo esc_html( lse_enquiry_value( $id, 'phone' ) ?: '—' );
			break;
		case 'lse_subject':
			echo esc_html( implode( ' · ', array_filter( [ lse_enquiry_value( $id, 'subject' ), lse_enquiry_value( $id, 'topic' ) ] ) ) ?: '—' );
			break;
		case 'lse_form':
			echo esc_html( lse_enquiry_form( $id ) );
			break;
		case 'lse_consent':
			echo esc_html( lse_enquiry_value( $id, 'consent' ) ?: '—' );
			break;
		case 'lse_mail':
			$m = get_post_meta( $id, '_lse_mail', true );
			$c = [ 'sent' => [ '#008a20', 'Email sent' ], 'failed' => [ '#d63638', 'Email failed' ], 'pending' => [ '#996800', 'Not sent' ] ][ $m ] ?? [ '#787c82', '—' ];
			printf( '<span style="color:%s;font-weight:600">%s</span>', esc_attr( $c[0] ), esc_html( $c[1] ) );
			break;
	}
}, 10, 2 );

add_filter( 'post_class', function ( $classes, $class, $id ) {
	if ( is_admin() && get_post_type( $id ) === LSE_ENQ && get_post_meta( $id, '_lse_unread', true ) ) {
		$classes[] = 'lse-unread';
	}
	return $classes;
}, 10, 3 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( LSE_ENQ !== $post->post_type ) {
		return $actions;
	}
	unset( $actions['inline hide-if-no-js'], $actions['view'] );
	if ( isset( $actions['edit'] ) ) {
		$actions['edit'] = str_replace( '>Edit<', '>View<', $actions['edit'] );
	}
	return $actions;
}, 10, 2 );

add_filter( 'bulk_actions-edit-' . LSE_ENQ, function ( $a ) {
	unset( $a['edit'] );
	return $a;
} );

/* Filter the list by form (only shown once another form has saved enquiries). */
add_action( 'restrict_manage_posts', function ( $post_type ) {
	if ( LSE_ENQ !== $post_type ) {
		return;
	}
	$forms = lse_enquiry_forms();
	if ( ! $forms ) {
		return;
	}
	$cur = isset( $_GET['lse_form'] ) ? sanitize_text_field( wp_unslash( $_GET['lse_form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	echo '<select name="lse_form"><option value="">All forms</option><option value="_contact"' . selected( $cur, '_contact', false ) . '>Contact form</option>';
	foreach ( $forms as $f ) {
		echo '<option value="' . esc_attr( $f ) . '"' . selected( $cur, $f, false ) . '>' . esc_html( $f ) . '</option>';
	}
	echo '</select>';
} );

add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || LSE_ENQ !== $q->get( 'post_type' ) || empty( $_GET['lse_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$q->set( 'meta_query', lse_enquiry_form_query( sanitize_text_field( wp_unslash( $_GET['lse_form'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
} );

/* Search also matches every stored field and the message. */
add_filter( 'posts_search', function ( $search, $q ) {
	global $wpdb;
	if ( ! is_admin() || ! $q->is_main_query() || LSE_ENQ !== $q->get( 'post_type' ) || '' === (string) $q->get( 's' ) ) {
		return $search;
	}
	$like = '%' . $wpdb->esc_like( $q->get( 's' ) ) . '%';
	return $wpdb->prepare(
		" AND ({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR {$wpdb->posts}.ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_lse_fields' AND meta_value LIKE %s)) ",
		$like, $like, $like
	);
}, 10, 2 );

add_action( 'all_admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-' . LSE_ENQ !== $screen->id ) {
		return;
	}
	$failed = (int) ( new WP_Query( [ 'post_type' => LSE_ENQ, 'post_status' => 'private', 'meta_key' => '_lse_mail', 'meta_value' => 'failed', 'fields' => 'ids', 'posts_per_page' => 1 ] ) )->found_posts;
	?>
	<div class="wrap" style="margin-bottom:0"><?php lse_admin_header( __( 'Enquiries', 'lightweight-site-essentials' ), 'enquiries' ); ?></div>
	<style>.lse-unread .row-title{font-weight:700}.lse-unread td,.lse-unread th{background:#f0f6fc}.column-lse_mail,.column-lse_consent{width:110px}.column-lse_form{width:150px}.page-title-action{display:none}.wrap>h1.wp-heading-inline{display:none}</style>
	<div class="notice notice-info" style="padding:.75rem 1rem">
		<p style="margin:0 0 .5rem">Every message sent through the website's forms is saved here first, then emailed — so nothing is lost if email delivery fails.<?php echo $failed ? ' <strong style="color:#d63638">' . (int) $failed . ' enquir' . ( 1 === $failed ? 'y' : 'ies' ) . ' could not be emailed</strong> — check them below and your email settings.' : ''; ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
			<input type="hidden" name="action" value="lse_enquiries_export">
			<?php wp_nonce_field( 'lse_enquiries_export' ); ?>
			<strong>Export:</strong>
			<label>From <input type="date" name="from"></label>
			<label>To <input type="date" name="to"></label>
			<?php $forms = lse_enquiry_forms(); if ( $forms ) : ?>
				<select name="form"><option value="">All forms</option><option value="_contact">Contact form</option>
					<?php foreach ( $forms as $f ) : ?><option value="<?php echo esc_attr( $f ); ?>"><?php echo esc_html( $f ); ?></option><?php endforeach; ?>
				</select>
			<?php endif; ?>
			<button class="button button-primary" type="submit" name="format" value="xlsx">Download Excel (.xlsx)</button>
			<button class="button" type="submit" name="format" value="csv">Download CSV</button>
			<span class="description">Leave the dates empty to export everything.</span>
		</form>
	</div>
	<?php
} );

/* ---------- Detail (read-only) screen ---------- */
add_action( 'add_meta_boxes_' . LSE_ENQ, function ( $post ) {
	remove_meta_box( 'submitdiv', LSE_ENQ, 'side' );
	remove_meta_box( 'slugdiv', LSE_ENQ, 'normal' );
	add_meta_box( 'lse-enquiry', 'Enquiry', 'lse_enquiry_box', LSE_ENQ, 'normal', 'high' );
	add_meta_box( 'lse-enquiry-actions', 'Actions', 'lse_enquiry_actions_box', LSE_ENQ, 'side', 'high' );
	delete_post_meta( $post->ID, '_lse_unread' );
} );

add_action( 'admin_head-post.php', function () {
	if ( get_post_type() === LSE_ENQ ) {
		echo '<style>#titlediv,#post-body-content{display:none}</style>';
	}
} );

function lse_enquiry_box( $post ) {
	$fields = (array) get_post_meta( $post->ID, '_lse_fields', true );
	echo '<table class="widefat striped" style="border:0"><tbody>';
	foreach ( $fields as $k => $row ) {
		if ( 'message' === $k ) {
			continue;
		}
		$label = 'consent' === $k ? 'OK with emails' : ( $row['label'] ?? $k );
		$v     = (string) ( $row['value'] ?? '' );
		$html  = 'email' === $k && $v ? '<a href="mailto:' . esc_attr( $v ) . '">' . esc_html( $v ) . '</a>' : esc_html( '' !== $v ? $v : '—' );
		echo '<tr><th style="width:170px">' . esc_html( $label ) . '</th><td>' . wp_kses( $html, [ 'a' => [ 'href' => [] ] ] ) . '</td></tr>';
	}
	$page = get_post_meta( $post->ID, '_lse_page', true );
	echo '<tr><th>Form</th><td>' . esc_html( lse_enquiry_form( $post->ID ) ) . '</td></tr>';
	echo '<tr><th>Received</th><td>' . esc_html( get_the_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $post ) ) . '</td></tr>';
	echo '<tr><th>Sent from page</th><td>' . ( $page ? '<a href="' . esc_url( $page ) . '" target="_blank" rel="noopener">' . esc_html( $page ) . '</a>' : '—' ) . '</td></tr>';
	echo '</tbody></table>';
	echo '<h3 style="margin:1.25rem 0 .5rem">' . esc_html( (string) ( $fields['message']['label'] ?? 'Message' ) ) . '</h3><div style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:1rem;font-size:14px;line-height:1.6">' . esc_html( $post->post_content ?: '(no message)' ) . '</div>';
}

function lse_enquiry_actions_box( $post ) {
	$email   = lse_enquiry_value( $post->ID, 'email' );
	$subject = lse_enquiry_value( $post->ID, 'subject' ) ?: lse_enquiry_value( $post->ID, 'topic' );
	$mail    = get_post_meta( $post->ID, '_lse_mail', true );
	$err     = get_post_meta( $post->ID, '_lse_mail_error', true );
	if ( $email ) {
		printf( '<p><a class="button button-primary" style="width:100%%;text-align:center" href="mailto:%s?subject=%s">Reply by email</a></p>', esc_attr( $email ), rawurlencode( 'Re: ' . ( $subject ?: 'Your enquiry' ) ) );
	}
	$label = [ 'sent' => '<span style="color:#008a20">✓ Emailed to your team</span>', 'failed' => '<span style="color:#d63638">✗ Email failed</span>', 'pending' => '<span style="color:#996800">Not emailed</span>' ][ $mail ] ?? '—';
	echo '<p><strong>Email delivery:</strong> ' . wp_kses( $label, [ 'span' => [ 'style' => [] ] ] ) . '</p>';
	if ( 'failed' === $mail && $err ) {
		echo '<p class="description">' . esc_html( $err ) . '</p>';
	}
	printf( '<p><a href="%s" style="color:#b32d2e">Move to Trash</a> · <a href="%s">Back to list</a></p>', esc_url( get_delete_post_link( $post->ID ) ), esc_url( admin_url( 'edit.php?post_type=' . LSE_ENQ ) ) );
}

/* ---------- Export ---------- */
add_action( 'admin_post_lse_enquiries_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'lse_enquiries_export' );
	$args = [ 'post_type' => LSE_ENQ, 'post_status' => 'private', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ];
	$date = [];
	foreach ( [ 'from' => 'after', 'to' => 'before' ] as $in => $key ) {
		$v = isset( $_POST[ $in ] ) ? sanitize_text_field( wp_unslash( $_POST[ $in ] ) ) : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ) {
			$date[ $key ] = $v;
		}
	}
	if ( $date ) {
		$args['date_query'] = [ array_merge( $date, [ 'inclusive' => true ] ) ];
	}
	$form = isset( $_POST['form'] ) ? sanitize_text_field( wp_unslash( $_POST['form'] ) ) : '';
	if ( $form ) {
		$args['meta_query'] = lse_enquiry_form_query( $form );
	}
	$posts = get_posts( $args );

	// Columns: every form field (current order), keeping fields that are now hidden but have data.
	$cols = [];
	foreach ( lse_cf_settings()['fields'] as $k => $f ) {
		if ( 'message' !== $k ) {
			$cols[ $k ] = 'consent' === $k ? 'OK with emails' : $f['label'];
		}
	}
	$used = [];
	foreach ( $posts as $p ) {
		$used += array_flip( array_keys( (array) get_post_meta( $p->ID, '_lse_fields', true ) ) );
	}
	$cols = array_filter( $cols, function ( $k ) use ( $used ) {
		return isset( $used[ $k ] );
	}, ARRAY_FILTER_USE_KEY );
	// Fields from other forms (stored labels, in the order they first appear).
	foreach ( array_reverse( $posts ) as $p ) {
		foreach ( (array) get_post_meta( $p->ID, '_lse_fields', true ) as $k => $row ) {
			if ( 'message' !== $k && ! isset( $cols[ $k ] ) ) {
				$cols[ $k ] = 'consent' === $k ? 'OK with emails' : (string) ( $row['label'] ?? $k );
			}
		}
	}
	// Built-in keys (name, email, phone…) used by other forms with their own labels, e.g. a theme form that
	// stores name as "Parent 1 full name": when every exported entry agrees on the label, use it as the header.
	$stored = [];
	foreach ( $posts as $p ) {
		foreach ( (array) get_post_meta( $p->ID, '_lse_fields', true ) as $k => $row ) {
			$stored[ $k ][ (string) ( $row['label'] ?? '' ) ] = true;
		}
	}
	foreach ( $cols as $k => $label ) {
		if ( 'consent' !== $k && isset( $stored[ $k ] ) && 1 === count( $stored[ $k ] ) ) {
			$only = (string) key( $stored[ $k ] );
			if ( '' !== $only ) {
				$cols[ $k ] = $only;
			}
		}
	}
	$multi = '' === $form && lse_enquiry_forms();

	$head = array_merge( [ 'Received' ], $multi ? [ 'Form' ] : [], array_values( $cols ), [ 'Message', 'Email delivery', 'Page' ] );
	$rows = [];
	foreach ( $posts as $p ) {
		$f   = (array) get_post_meta( $p->ID, '_lse_fields', true );
		$row = [ get_the_date( 'Y-m-d H:i', $p ) ];
		if ( $multi ) {
			$row[] = lse_enquiry_form( $p->ID );
		}
		foreach ( array_keys( $cols ) as $k ) {
			$row[] = (string) ( $f[ $k ]['value'] ?? '' );
		}
		$row[]  = $p->post_content;
		$row[]  = (string) get_post_meta( $p->ID, '_lse_mail', true );
		$row[]  = (string) get_post_meta( $p->ID, '_lse_page', true );
		$rows[] = $row;
	}
	$name = 'enquiries-' . ( $form && '_contact' !== $form ? sanitize_title( $form ) . '-' : '' ) . wp_date( 'Y-m-d' );
	if ( 'csv' !== ( $_POST['format'] ?? 'xlsx' ) && class_exists( 'ZipArchive' ) ) {
		$file = lse_xlsx_build( $head, $rows, 'Enquiries' );
		if ( $file ) {
			nocache_headers();
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="' . $name . '.xlsx"' );
			header( 'Content-Length: ' . filesize( $file ) );
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams the temporary export file to the browser.
			wp_delete_file( $file );
			exit;
		}
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '.csv"' );
	echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel reads the CSV as UTF-8.
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, $head );
	foreach ( $rows as $row ) {
		fputcsv( $out, array_map( function ( $v ) {
			return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		}, $row ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream for the download, not a file.
	exit;
} );

/**
 * Minimal .xlsx writer: one sheet, every cell an inline *string* (so nothing is ever evaluated as a formula),
 * bold frozen header, wrapped text. Returns a temp file path or ''.
 */
function lse_xlsx_build( array $head, array $rows, $sheet = 'Sheet1' ) {
	$x   = function ( $v ) {
		$v = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $v );
		return htmlspecialchars( (string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	};
	$col = function ( $i ) {
		$s = '';
		for ( $i++; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
		}
		return $s;
	};
	$widths = [ 17, 22, 24, 30, 18, 28, 60, 14, 14, 40 ];
	$xml    = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
	foreach ( $head as $i => $h ) {
		$xml .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . ( $widths[ $i ] ?? 20 ) . '" customWidth="1"/>';
	}
	$xml .= '</cols><sheetData>';
	foreach ( array_merge( [ $head ], $rows ) as $r => $row ) {
		$xml .= '<row r="' . ( $r + 1 ) . '">';
		foreach ( array_values( $row ) as $c => $v ) {
			$xml .= '<c r="' . $col( $c ) . ( $r + 1 ) . '" t="inlineStr" s="' . ( 0 === $r ? 1 : 2 ) . '"><is><t xml:space="preserve">' . $x( $v ) . '</t></is></c>';
		}
		$xml .= '</row>';
	}
	$xml .= '</sheetData>' . ( $rows ? '<autoFilter ref="A1:' . $col( count( $head ) - 1 ) . ( count( $rows ) + 1 ) . '"/>' : '' ) . '</worksheet>';

	$file = wp_tempnam( 'enquiries.xlsx' );
	$zip  = new ZipArchive();
	if ( true !== $zip->open( $file, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		return '';
	}
	$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>' );
	$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
	$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x( mb_substr( $sheet, 0, 31 ) ) . '" sheetId="1" r:id="rId1"/></sheets>' . ( $rows ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">' . $x( $sheet ) . '!$A$1:$' . $col( count( $head ) - 1 ) . '$' . ( count( $rows ) + 1 ) . '</definedName></definedNames>' : '' ) . '</workbook>' );
	$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' );
	$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF3E6E8"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs></styleSheet>' );
	$zip->addFromString( 'xl/worksheets/sheet1.xml', $xml );
	$zip->close();
	return $file;
}

/* ---------- Retention ---------- */
add_action( 'lse_daily', function () {
	$days = (int) lse_cf_settings()['keep_days'];
	if ( $days < 1 ) {
		return;
	}
	$ids = get_posts( [ 'post_type' => LSE_ENQ, 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 200, 'date_query' => [ [ 'before' => $days . ' days ago' ] ] ] );
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
} );

/* ---------- WordPress personal data export / erase (by email address) ---------- */
function lse_enquiries_by_email( $email, $page ) {
	return get_posts( [ 'post_type' => LSE_ENQ, 'post_status' => 'any', 'posts_per_page' => 50, 'paged' => (int) $page, 'meta_key' => '_lse_email', 'meta_value' => $email, 'orderby' => 'ID', 'order' => 'ASC' ] );
}

add_filter( 'wp_privacy_personal_data_exporters', function ( $ex ) {
	$ex['lse-enquiries'] = [ 'exporter_friendly_name' => 'Contact form enquiries', 'callback' => function ( $email, $page = 1 ) {
		$items = [];
		$posts = lse_enquiries_by_email( $email, $page );
		foreach ( $posts as $p ) {
			$data = [ [ 'name' => 'Received', 'value' => get_the_date( 'Y-m-d H:i', $p ) ] ];
			foreach ( (array) get_post_meta( $p->ID, '_lse_fields', true ) as $k => $row ) {
				$data[] = [ 'name' => 'consent' === $k ? 'OK with emails' : (string) ( $row['label'] ?? $k ), 'value' => (string) ( $row['value'] ?? '' ) ];
			}
			$items[] = [ 'group_id' => 'lse-enquiries', 'group_label' => 'Contact form enquiries', 'item_id' => 'enquiry-' . $p->ID, 'data' => $data ];
		}
		return [ 'data' => $items, 'done' => count( $posts ) < 50 ];
	} ];
	return $ex;
} );

add_filter( 'wp_privacy_personal_data_erasers', function ( $er ) {
	$er['lse-enquiries'] = [ 'eraser_friendly_name' => 'Contact form enquiries', 'callback' => function ( $email, $page = 1 ) {
		$posts = lse_enquiries_by_email( $email, 1 );
		foreach ( $posts as $p ) {
			wp_delete_post( $p->ID, true );
		}
		return [ 'items_removed' => count( $posts ) > 0, 'items_retained' => false, 'messages' => [], 'done' => count( $posts ) < 50 ];
	} ];
	return $er;
} );

/* ---------- One-time import from the VerifiableLetter theme's built-in contact form ---------- */
function lse_cf_migrate_from_theme() {
	global $wpdb;
	wp_clear_scheduled_hook( 'vlc_enquiries_cleanup' ); // the theme's old retention job (now handled by lse_daily)
	// Settings (the Turnstile secret uses the same encryption key, so it carries over as-is).
	$old = get_option( 'vlc_contact', null );
	if ( is_array( $old ) && false === get_option( 'lse_contact', false ) ) {
		$new = array_intersect_key( $old, array_flip( [ 'recipients', 'bcc', 'from_name', 'from_email', 'subject_prefix', 'success_message', 'autoreply', 'autoreply_subject', 'autoreply_body', 'turnstile', 'ts_site', 'ts_secret', 'keep_days' ] ) );
		$new['design'] = 'd1';
		$new['fields'] = lse_cf_default_fields();
		$new['button'] = 'Send Message';
		add_option( 'lse_contact', $new, '', false );
	}
	$stats = get_option( 'vlc_spam_stats', null );
	if ( is_array( $stats ) && false === get_option( 'lse_contact_stats', false ) ) {
		add_option( 'lse_contact_stats', $stats, '', false );
	}
	// Saved enquiries (post type vl_enquiry → lse_enquiry, meta _vl_* → _lse_fields).
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'vl_enquiry'" );
	$lab = [ 'name' => 'Name', 'company' => 'Company', 'email' => 'Email', 'phone' => 'Phone', 'subject' => 'Subject' ];
	foreach ( $ids as $id ) {
		$f = [];
		foreach ( $lab as $k => $label ) {
			$f[ $k ] = [ 'label' => $label, 'value' => (string) get_post_meta( $id, '_vl_' . $k, true ) ];
		}
		$f['message'] = [ 'label' => 'Inquiry details', 'value' => (string) get_post_field( 'post_content', $id ) ];
		$f['consent'] = [ 'label' => 'OK with emails', 'value' => (string) get_post_meta( $id, '_vl_consent', true ) ];
		update_post_meta( $id, '_lse_fields', $f );
		update_post_meta( $id, '_lse_email', $f['email']['value'] );
		foreach ( [ 'page', 'mail', 'mail_error', 'unread' ] as $k ) {
			$v = get_post_meta( $id, '_vl_' . $k, true );
			if ( '' !== $v ) {
				update_post_meta( $id, '_lse_' . $k, $v );
			}
		}
		$wpdb->update( $wpdb->posts, [ 'post_type' => LSE_ENQ ], [ 'ID' => $id ] );
		clean_post_cache( $id );
	}
}

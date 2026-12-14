<?php
/**
 * Login page branding: replace the WordPress logo on wp-login.php (and the custom login address)
 * with your brand logo, and point the logo link to your site instead of wordpress.org.
 *
 * Option xlse_login_brand: enabled, logo (attachment ID, 0 = use the site logo), width (px), url, text.
 * Settings: Site Essentials → Login Page.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_brand_defaults() {
	return [ 'enabled' => 0, 'logo' => 0, 'width' => 220, 'url' => '', 'text' => '' ];
}

function xlse_brand_settings() {
	return wp_parse_args( (array) get_option( 'xlse_login_brand', [] ), xlse_brand_defaults() );
}

/** The site logo set in the Site Editor / Customizer (0 if none). */
function xlse_brand_site_logo() {
	return (int) ( get_option( 'site_logo' ) ?: get_theme_mod( 'custom_logo' ) );
}

/** [ url, width, height ] of the logo to show, or null. */
function xlse_brand_logo( $s = null ) {
	$s  = $s ?: xlse_brand_settings();
	$id = (int) $s['logo'] ?: xlse_brand_site_logo();
	if ( ! $id || ! wp_attachment_is_image( $id ) && 'image/svg+xml' !== get_post_mime_type( $id ) ) {
		return null;
	}
	$url = wp_get_attachment_image_url( $id, 'full' );
	if ( ! $url ) {
		return null;
	}
	$w    = max( 40, min( 320, (int) $s['width'] ) ); // the login box is 320px wide
	$meta = wp_get_attachment_metadata( $id );
	$h    = ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) ? (int) round( $w * $meta['height'] / $meta['width'] ) : (int) round( $w / 2.5 );
	return [ $url, $w, max( 20, $h ) ];
}

/* ---------- Login screen ---------- */
add_action( 'login_enqueue_scripts', function () {
	$s = xlse_brand_settings();
	if ( empty( $s['enabled'] ) ) {
		return;
	}
	$logo = xlse_brand_logo( $s );
	if ( ! $logo ) {
		return;
	}
	wp_add_inline_style(
		'login',
		sprintf(
			'#login h1 a,.login h1 a{background-image:url(%1$s);background-size:contain;background-position:center;background-repeat:no-repeat;width:%2$dpx;height:%3$dpx;max-width:100%%;margin-bottom:20px}',
			esc_url( $logo[0] ),
			(int) $logo[1],
			(int) $logo[2]
		)
	);
} );

add_filter( 'login_headerurl', function ( $url ) {
	$s = xlse_brand_settings();
	return empty( $s['enabled'] ) ? $url : ( '' !== $s['url'] ? $s['url'] : home_url( '/' ) );
} );

add_filter( 'login_headertext', function ( $text ) {
	$s = xlse_brand_settings();
	return empty( $s['enabled'] ) ? $text : ( '' !== $s['text'] ? $s['text'] : get_bloginfo( 'name' ) );
} );

/* ---------- Settings ---------- */
add_action( 'admin_init', function () {
	register_setting( 'xlse_brand_group', 'xlse_login_brand', [ 'type' => 'array', 'sanitize_callback' => function ( $in ) {
		$in  = is_array( $in ) ? $in : [];
		$url = trim( (string) ( $in['url'] ?? '' ) );
		return [
			'enabled' => empty( $in['enabled'] ) ? 0 : 1,
			'logo'    => absint( $in['logo'] ?? 0 ),
			'width'   => max( 40, min( 320, (int) ( $in['width'] ?? 220 ) ) ),
			'url'     => '' === $url ? '' : ( 0 === strpos( $url, '/' ) ? home_url( $url ) : esc_url_raw( $url ) ),
			'text'    => sanitize_text_field( $in['text'] ?? '' ),
		];
	}, 'default' => [] ] );
} );

/* Media Library picker, only on the Login Page screen. */
add_action( 'admin_enqueue_scripts', function () {
	if ( 'login' !== xlse_admin_current_tab() ) {
		return;
	}
	wp_enqueue_media();
	xlse_add_inline_js(
		<<<'JS'
	(function(){
		var pick=document.getElementById('xlse-brand-pick'),clear=document.getElementById('xlse-brand-clear'),input=document.getElementById('xlse-brand-logo'),box=document.getElementById('xlse-brand-preview'),frame;
		if(!pick)return;
		// wp.media loads in the footer, after this script — so look for it on click, not now.
		pick.addEventListener('click',function(e){e.preventDefault();
			if(!window.wp||!wp.media){alert('The Media Library could not be loaded. Please reload the page and try again.');return;}
			if(!frame){frame=wp.media({title:'Choose login logo',button:{text:'Use this logo'},library:{type:'image'},multiple:false});
				frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();input.value=a.id;var u=(a.sizes&&a.sizes.medium)?a.sizes.medium.url:a.url;box.querySelector('img').src=u;box.style.display='';clear.style.display='';});}
			frame.open();});
		clear.addEventListener('click',function(e){e.preventDefault();input.value=0;box.style.display='none';clear.style.display='none';});
	})();
JS
	);
} );

function xlse_render_login_branding() {
	$s       = xlse_brand_settings();
	$n       = 'xlse_login_brand';
	$site    = xlse_brand_site_logo();
	$preview = xlse_brand_logo( $s );
	$chosen  = (int) $s['logo'] ? wp_get_attachment_image_url( (int) $s['logo'], 'medium' ) : '';
	?>
	<h2 class="title" style="margin-top:2rem">Login page logo</h2>
	<p style="max-width:850px">Show your brand logo on the login page instead of the WordPress logo, and link it to your website instead of wordpress.org.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'xlse_brand_group' ); ?>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row">Brand logo</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> Replace the WordPress logo on the login page</label></td></tr>
			<tr><th scope="row">Logo image</th>
				<td>
					<input type="hidden" id="xlse-brand-logo" name="<?php echo esc_attr( $n ); ?>[logo]" value="<?php echo (int) $s['logo']; ?>">
					<div id="xlse-brand-preview" style="margin:0 0 .6rem;<?php echo $chosen ? '' : 'display:none;'; ?>"><img src="<?php echo esc_url( $chosen ); ?>" alt="" style="max-width:240px;max-height:90px;padding:8px;border:1px solid #dcdcde;border-radius:4px;background:#f0f0f1"></div>
					<button type="button" class="button" id="xlse-brand-pick">Choose image</button>
					<button type="button" class="button-link" id="xlse-brand-clear" style="margin-left:.5rem;<?php echo $chosen ? '' : 'display:none;'; ?>">Use the site logo instead</button>
					<p class="description"><?php echo $site ? 'Leave empty to use your site logo (set in the Site Editor).' : 'No site logo is set, so choose an image here.'; ?> PNG or SVG with a transparent background works best.</p>
				</td></tr>
			<tr><th scope="row"><label for="xlse-brand-w">Logo width</label></th>
				<td><input id="xlse-brand-w" class="small-text" type="number" min="40" max="320" name="<?php echo esc_attr( $n ); ?>[width]" value="<?php echo (int) $s['width']; ?>"> px <span class="description">(max 320 — the width of the login box; height follows the image)</span></td></tr>
			<tr><th scope="row"><label for="xlse-brand-url">Logo link</label></th>
				<td><input id="xlse-brand-url" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[url]" value="<?php echo esc_attr( $s['url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
				<p class="description">Where the logo goes when clicked. Leave empty for your home page.</p></td></tr>
			<tr><th scope="row"><label for="xlse-brand-text">Link text</label></th>
				<td><input id="xlse-brand-text" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[text]" value="<?php echo esc_attr( $s['text'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
				<p class="description">Read by screen readers (the logo itself is an image). Leave empty for your site name.</p></td></tr>
			<?php if ( $preview && ! empty( $s['enabled'] ) ) : ?>
			<tr><th scope="row">Preview</th>
				<td><div style="display:inline-block;padding:24px 40px;background:#f0f0f1;border-radius:4px"><div style="width:<?php echo (int) $preview[1]; ?>px;height:<?php echo (int) $preview[2]; ?>px;background:url(<?php echo esc_url( $preview[0] ); ?>) center/contain no-repeat"></div></div>
				<p class="description">As shown above the login form. Open the login page in a private window to see it live.</p></td></tr>
			<?php endif; ?>
		</table>
		<?php submit_button( 'Save login logo' ); ?>
	</form>
	<?php
}

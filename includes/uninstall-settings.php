<?php
/**
 * Uninstall choices: what deleting the plugin (Plugins → Delete) removes. Read by uninstall.php.
 * Both are off by default, so deleting the plugin keeps everything unless the site owner opts in.
 * Settings: Site Essentials → Uninstall.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Saved uninstall choices: [ 'tables' => 0|1, 'settings' => 0|1 ]. */
function xlse_uninstall_settings() {
	$s = get_option( 'xlse_uninstall', [] );
	return [
		'tables'   => empty( $s['tables'] ) ? 0 : 1,
		'settings' => empty( $s['settings'] ) ? 0 : 1,
	];
}

add_action( 'admin_init', function () {
	register_setting( 'xlse_uninstall_group', 'xlse_uninstall', [ 'type' => 'array', 'sanitize_callback' => function ( $in ) {
		return [
			'tables'   => empty( $in['tables'] ) ? 0 : 1,
			'settings' => empty( $in['settings'] ) ? 0 : 1,
		];
	}, 'default' => [] ] );
} );

function xlse_render_uninstall_tab() {
	$s = xlse_uninstall_settings();
	?>
	<p style="max-width:760px">Choose what is removed when the plugin is <strong>deleted</strong> from the Plugins screen. Deactivating the plugin never removes anything. Tick both for a clean uninstall, so a new install starts fresh.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'xlse_uninstall_group' ); ?>
		<table class="form-table" role="presentation" style="max-width:900px">
			<tr><th scope="row">Database tables</th>
				<td><label><input type="checkbox" name="xlse_uninstall[tables]" value="1" <?php checked( $s['tables'], 1 ); ?>> Delete the plugin's tables</label>
				<p class="description">The 404 log and all redirects.</p></td></tr>
			<tr><th scope="row">Saved settings</th>
				<td><label><input type="checkbox" name="xlse_uninstall[settings]" value="1" <?php checked( $s['settings'], 1 ); ?>> Delete all saved settings</label>
				<p class="description">Contact form, spam protection, SMTP (including the stored password), cookie consent, login page, revisions and these uninstall choices, plus the plugin's temporary data.</p></td></tr>
		</table>
		<p class="description" style="max-width:760px">Saved enquiries (visitors' messages) are always kept. To remove them too, delete them from the Enquiries screen before deleting the plugin.</p>
		<?php submit_button( 'Save uninstall choices' ); ?>
	</form>
	<?php
}

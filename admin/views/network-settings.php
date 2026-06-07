<?php
/**
 * Network Admin: shared defaults for subsites.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

$net = get_site_option( Meyvora_Speed_Options::NETWORK_OPTION_KEY, array() );
if ( ! is_array( $net ) ) {
	$net = array();
}
$cdn_url    = isset( $net['cdn_url'] ) ? (string) $net['cdn_url'] : '';
$enable_all = ! empty( $net['enable_for_all_sites'] );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Meyvora Speed — Network Settings', 'meyvora-speed' ); ?></h1>
	<p class="description"><?php esc_html_e( 'Network defaults are merged into each site. Per-site settings override these values when set.', 'meyvora-speed' ); ?></p>

	<form method="post" action="">
		<?php wp_nonce_field( 'meyvora_speed_network_save', 'meyvora_speed_network_nonce' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable for all sites', 'meyvora-speed' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="meyvora_network_enable_all" value="1" <?php checked( $enable_all ); ?> />
						<?php esc_html_e( 'Record network-wide preference (for reporting; subsites still control modules locally).', 'meyvora-speed' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="meyvora_network_cdn_url"><?php esc_html_e( 'Network CDN URL', 'meyvora-speed' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="meyvora_network_cdn_url" name="meyvora_network_cdn_url" value="<?php echo esc_attr( $cdn_url ); ?>" placeholder="https://cdn.example.com" />
					<p class="description"><?php esc_html_e( 'Used when a subsite leaves its own CDN URL empty.', 'meyvora-speed' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save network settings', 'meyvora-speed' ) ); ?>
	</form>
</div>

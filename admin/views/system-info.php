<?php
/**
 * System Info tab: WordPress, PHP, theme, plugins.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

$system_info = $this->get_system_info();
if ( ! $system_info ) {
	echo '<p>' . esc_html__( 'System info not available.', 'meyvora-speed' ) . '</p>';
	return;
}
$info = $system_info->get_info();
?>
<div class="meyvora-speed-system-info">
	<p>
		<button type="button" id="meyvora-speed-copy-info" class="button button-secondary">
			<?php esc_html_e( 'Copy to Clipboard', 'meyvora-speed' ); ?>
		</button>
	</p>
	<table class="widefat striped" id="meyvora-speed-info-table">
		<tbody>
			<?php foreach ( $info as $label => $value ) : ?>
				<tr>
					<th scope="row" style="width:220px;"><?php echo esc_html( $label ); ?></th>
					<td><?php echo esc_html( $value ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>

<?php
/**
 * Compression stats block (Tools tab). Expects $stats and $pending_uncompressed.
 *
 * @package Meyvora_Speed
 * @var array{count: int, saved_bytes: int, saved_human: string} $stats
 * @var int                                                         $pending_uncompressed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

$stats                = $stats ?? array(
	'count'       => 0,
	'saved_bytes' => 0,
	'saved_human' => size_format( 0 ),
);
$pending_uncompressed = isset( $pending_uncompressed ) ? (int) $pending_uncompressed : 0;
?>
<div class="meyvora-compression-stats-inner">
	<p class="meyvora-compression-stats-line">
		<?php
		printf(
			/* translators: 1: number of attachments, 2: human-readable saved size */
			esc_html__( 'Compressed images tracked: %1$s — total savings about %2$s.', 'meyvora-speed' ),
			'<strong>' . esc_html( (string) (int) $stats['count'] ) . '</strong>',
			'<strong>' . esc_html( (string) $stats['saved_human'] ) . '</strong>'
		);
		?>
	</p>
	<?php if ( $pending_uncompressed > 0 ) : ?>
	<p class="meyvora-compression-stats-pending">
		<?php
		printf(
			/* translators: %s: number of images not yet processed */
			esc_html__( 'Images not yet compressed by Meyvora (eligible for bulk): %s', 'meyvora-speed' ),
			esc_html( (string) (int) $pending_uncompressed )
		);
		?>
	</p>
	<?php endif; ?>
</div>

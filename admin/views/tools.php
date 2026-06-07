<?php
/**
 * Tools tab: clear transients, reset settings (with nonce).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

$notice = Meyvora_Speed_Tools::get_notice();
if ( $notice ) {
	$class = 'success' === $notice['type'] ? 'notice-success' : 'notice-error';
	echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
}

$ms_htaccess_compress_notice = get_transient( 'meyvora_speed_htaccess_compress_notice' );
if ( is_array( $ms_htaccess_compress_notice ) && ! empty( $ms_htaccess_compress_notice['message'] ) ) {
	$htc_class = ( isset( $ms_htaccess_compress_notice['type'] ) && 'success' === $ms_htaccess_compress_notice['type'] ) ? 'notice-success' : 'notice-error';
	echo '<div class="notice ' . esc_attr( $htc_class ) . ' is-dismissible"><p>' . esc_html( (string) $ms_htaccess_compress_notice['message'] ) . '</p></div>';
}

require_once MEYVORA_SPEED_PATH . 'modules/class-image-compression.php';
require_once MEYVORA_SPEED_PATH . 'modules/class-server-compression.php';
$ms_opts_tools       = Meyvora_Speed::instance()->options();
$ms_sc_family        = Meyvora_Speed_Server_Compression::get_server_family();
$ms_sc_software      = Meyvora_Speed_Server_Compression::get_server_software_label();
$ms_sc_nginx_snippet = (string) $ms_opts_tools->get( 'server_compression_nginx_snippet', '' );
if ( '' === $ms_sc_nginx_snippet ) {
	$ms_sc_nginx_snippet = ( new Meyvora_Speed_Server_Compression( $ms_opts_tools ) )->get_nginx_snippet();
}
$ms_sc_manual_htaccess  = (string) $ms_opts_tools->get( 'server_compression_manual_htaccess', '' );
$ms_compression_stats   = Meyvora_Speed_Image_Compression::get_compression_stats();
$ms_compression_pending = Meyvora_Speed_Image_Compression::count_uncompressed_attachments();

require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-db-cleanup.php';
$ms_db_cleanup_results   = Meyvora_Speed_DB_Cleanup::get_last_results();
$ms_db_cleanup_frequency = (string) $ms_opts_tools->get( 'db_cleanup_frequency', 'weekly' );

$ms_confirm_clear_transients = esc_attr__( 'Delete all WordPress transients site-wide? Some plugins recreate them on the next page load.', 'meyvora-speed' );
$ms_confirm_reset            = esc_attr__( 'Reset all Meyvora Speed settings to defaults? This cannot be undone.', 'meyvora-speed' );
?>
<div class="meyvora-speed-tools">
	<input type="hidden" id="meyvora-tools-ajax-nonce" value="<?php echo esc_attr( wp_create_nonce( MEYVORA_SPEED_NONCE_ACTION ) ); ?>" />

	<div class="ms-tools-grid">
		<div class="ms-tools-col ms-tools-col--main">

			<div class="meyvora-speed-card ms-tool-card" id="meyvora-compression-tools">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">🖼️</span>
					<h2><?php esc_html_e( 'JPEG & PNG compression', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Statistics include images compressed on upload or via bulk. Bulk skips files already handled by Meyvora or by ShortPixel, Smush, or EWWW.', 'meyvora-speed' ); ?></p>
				<div id="meyvora-compression-stats" class="meyvora-compression-stats">
					<?php
					$stats                = $ms_compression_stats;
					$pending_uncompressed = $ms_compression_pending;
					require MEYVORA_SPEED_PATH . 'admin/views/partials/compression-stats.php';
					?>
				</div>
				<div class="ms-progress" aria-hidden="true"><div class="ms-progress-fill" id="meyvora-compress-progress-bar"></div></div>
				<p id="meyvora-compress-progress" class="meyvora-compress-progress" style="display:none;" aria-live="polite"></p>
				<p>
					<button type="button" class="ms-btn ms-btn--secondary" id="meyvora-refresh-compression-stats">
						<?php esc_html_e( 'Refresh stats', 'meyvora-speed' ); ?>
					</button>
					<button type="button" class="ms-btn ms-btn--primary" id="meyvora-bulk-compress-images">
						<?php esc_html_e( 'Bulk compress remaining images', 'meyvora-speed' ); ?>
					</button>
				</p>
			</div>

			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">🗄️</span>
					<h2><?php esc_html_e( 'Database cleanup', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Remove spam, trashed comments, old pending comments, orphaned meta, expired transients, old auto-drafts, old trashed posts, and orphaned post meta. Enable scheduled runs under Optimizations → Database.', 'meyvora-speed' ); ?></p>
				<p>
					<label for="meyvora-db-cleanup-frequency"><strong><?php esc_html_e( 'Schedule frequency', 'meyvora-speed' ); ?></strong></label><br />
					<select id="meyvora-db-cleanup-frequency" class="ms-sub-select" style="max-width:220px;margin-top:.35rem;">
						<option value="daily" <?php selected( $ms_db_cleanup_frequency, 'daily' ); ?>><?php esc_html_e( 'Daily', 'meyvora-speed' ); ?></option>
						<option value="weekly" <?php selected( $ms_db_cleanup_frequency, 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'meyvora-speed' ); ?></option>
						<option value="monthly" <?php selected( $ms_db_cleanup_frequency, 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'meyvora-speed' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'Updates the same setting as Optimizations → Database → Scheduled Database Cleanup.', 'meyvora-speed' ); ?></span>
				</p>
				<p>
					<button type="button" class="ms-btn ms-btn--primary" id="meyvora-db-cleanup-run">
						<?php esc_html_e( 'Run now', 'meyvora-speed' ); ?>
					</button>
				</p>
				<div id="meyvora-db-cleanup-results-wrap">
					<?php if ( ! empty( $ms_db_cleanup_results['run_at'] ) ) : ?>
						<p><strong><?php esc_html_e( 'Last run:', 'meyvora-speed' ); ?></strong> <?php echo esc_html( (string) $ms_db_cleanup_results['run_at'] ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'No cleanup has run yet.', 'meyvora-speed' ); ?></p>
					<?php endif; ?>
					<?php
					$labels = array(
						'spam_comments'         => __( 'Spam comments removed', 'meyvora-speed' ),
						'trashed_comments'      => __( 'Trashed comments removed', 'meyvora-speed' ),
						'old_pending_comments'  => __( 'Old pending comments removed', 'meyvora-speed' ),
						'orphaned_comment_meta' => __( 'Orphaned comment meta rows', 'meyvora-speed' ),
						'expired_transients'    => __( 'Expired transients removed', 'meyvora-speed' ),
						'old_auto_drafts'       => __( 'Old auto-drafts removed', 'meyvora-speed' ),
						'old_trash'             => __( 'Old trashed posts removed', 'meyvora-speed' ),
						'orphaned_post_meta'    => __( 'Orphaned post meta rows', 'meyvora-speed' ),
						'total_rows'            => __( 'Total rows affected', 'meyvora-speed' ),
					);
					?>
					<div class="ms-cleanup-grid" id="meyvora-db-cleanup-results-table">
						<?php foreach ( $labels as $key => $label ) : ?>
							<?php if ( isset( $ms_db_cleanup_results[ $key ] ) ) : ?>
						<span class="ms-cleanup-key"><?php echo esc_html( $label ); ?></span>
						<span class="ms-cleanup-val"><?php echo esc_html( (string) $ms_db_cleanup_results[ $key ] ); ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">📷</span>
					<h2><?php esc_html_e( 'Bulk WebP Conversion', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Convert existing JPEG and PNG images in your Media Library to WebP. Processes the latest 100 images. Run multiple times for large libraries.', 'meyvora-speed' ); ?></p>
				<form method="post" action="" class="meyvora-speed-tool-form">
					<?php wp_nonce_field( MEYVORA_SPEED_NONCE_ACTION, 'meyvora_speed_nonce' ); ?>
					<input type="hidden" name="meyvora_speed_tool_action" value="convert_all_webp" />
					<button type="submit" class="ms-btn ms-btn--secondary"><?php esc_html_e( 'Convert to WebP', 'meyvora-speed' ); ?></button>
				</form>
			</div>

			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">🗄️</span>
					<h2><?php esc_html_e( 'Optimize Database', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Run OPTIMIZE TABLE on core WordPress tables to reduce overhead and reclaim space.', 'meyvora-speed' ); ?></p>
				<form method="post" action="" class="meyvora-speed-tool-form">
					<?php wp_nonce_field( MEYVORA_SPEED_NONCE_ACTION, 'meyvora_speed_nonce' ); ?>
					<input type="hidden" name="meyvora_speed_tool_action" value="optimize_database" />
					<button type="submit" class="ms-btn ms-btn--secondary"><?php esc_html_e( 'Optimize Database', 'meyvora-speed' ); ?></button>
				</form>
			</div>

		</div>

		<div class="ms-tools-col ms-tools-col--side">

			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">⚙️</span>
					<h2><?php esc_html_e( 'Settings Import / Export', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Download your Meyvora Speed settings as a JSON file, or import a previously exported file. API tokens and secrets are never included in exports.', 'meyvora-speed' ); ?></p>
				<p>
					<button type="button" class="ms-btn ms-btn--secondary" id="meyvora-export-settings">
						<?php esc_html_e( 'Download Settings (JSON)', 'meyvora-speed' ); ?>
					</button>
				</p>
				<p>
					<label for="meyvora-import-settings-file" class="screen-reader-text"><?php esc_html_e( 'Choose JSON file', 'meyvora-speed' ); ?></label>
					<input type="file" id="meyvora-import-settings-file" accept=".json,application/json" />
					<button type="button" class="ms-btn ms-btn--primary" id="meyvora-import-settings-btn">
						<?php esc_html_e( 'Import Settings', 'meyvora-speed' ); ?>
					</button>
				</p>
				<p class="description" id="meyvora-import-settings-msg" aria-live="polite"></p>
			</div>

			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">🗃️</span>
					<h2><?php esc_html_e( 'Clear transients', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Delete all WordPress transients (site-wide). Useful after major changes. Does not remove plugin settings.', 'meyvora-speed' ); ?></p>
				<form method="post" action="" class="meyvora-speed-tool-form meyvora-speed-tool-form--confirm" data-meyvora-confirm="<?php echo esc_attr( $ms_confirm_clear_transients ); ?>">
					<?php wp_nonce_field( MEYVORA_SPEED_NONCE_ACTION, 'meyvora_speed_nonce' ); ?>
					<input type="hidden" name="meyvora_speed_tool_action" value="clear_transients" />
					<button type="submit" class="ms-btn ms-btn--secondary"><?php esc_html_e( 'Clear transients', 'meyvora-speed' ); ?></button>
				</form>
			</div>

			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">🗃️</span>
					<h2><?php esc_html_e( 'Reset settings', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Reset all Meyvora Speed settings to defaults. This cannot be undone.', 'meyvora-speed' ); ?></p>
				<form method="post" action="" class="meyvora-speed-tool-form meyvora-speed-reset-form meyvora-speed-tool-form--confirm" data-meyvora-confirm="<?php echo esc_attr( $ms_confirm_reset ); ?>">
					<?php wp_nonce_field( MEYVORA_SPEED_NONCE_ACTION, 'meyvora_speed_nonce' ); ?>
					<input type="hidden" name="meyvora_speed_tool_action" value="reset_settings" />
					<button type="submit" class="ms-btn ms-btn--danger"><?php esc_html_e( 'Reset settings', 'meyvora-speed' ); ?></button>
				</form>
			</div>

			<?php if ( wp_using_ext_object_cache() ) : ?>
			<div class="meyvora-speed-card ms-tool-card">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">🗃️</span>
					<h2><?php esc_html_e( 'Flush Object Cache', 'meyvora-speed' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'Flush the active external object cache (Redis, Memcached, etc.).', 'meyvora-speed' ); ?></p>
				<form method="post" action="" class="meyvora-speed-tool-form">
					<?php wp_nonce_field( MEYVORA_SPEED_NONCE_ACTION, 'meyvora_speed_nonce' ); ?>
					<input type="hidden" name="meyvora_speed_tool_action" value="flush_object_cache" />
					<button type="submit" class="ms-btn ms-btn--secondary"><?php esc_html_e( 'Flush Object Cache', 'meyvora-speed' ); ?></button>
				</form>
			</div>
			<?php endif; ?>

			<div class="meyvora-speed-card ms-tool-card" id="meyvora-compression-status">
				<div class="ms-tool-card-header">
					<span class="ms-tool-card-icon" aria-hidden="true">⚡</span>
					<h2><?php esc_html_e( 'Compression status', 'meyvora-speed' ); ?></h2>
				</div>
				<p class="description"><?php esc_html_e( 'Server-side compression for HTML and assets. Enable the GZIP/Brotli module under Optimizations for automatic .htaccess rules (Apache/LiteSpeed) or use the snippets below.', 'meyvora-speed' ); ?></p>
				<table class="widefat striped" style="max-width: 640px;">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Detected server', 'meyvora-speed' ); ?></th>
							<td>
								<code id="meyvora-sc-server-static"><?php echo esc_html( $ms_sc_software ); ?></code>
								<span class="description">(<?php echo esc_html( $ms_sc_family ); ?>)</span>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'GZIP', 'meyvora-speed' ); ?></th>
							<td><span id="meyvora-sc-gzip" data-state=""><?php esc_html_e( 'Testing…', 'meyvora-speed' ); ?></span></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Brotli', 'meyvora-speed' ); ?></th>
							<td><span id="meyvora-sc-brotli" data-state=""><?php esc_html_e( 'Testing…', 'meyvora-speed' ); ?></span></td>
						</tr>
					</tbody>
				</table>
				<p>
					<button type="button" class="ms-btn ms-btn--secondary" id="meyvora-test-compression">
						<?php esc_html_e( 'Test compression', 'meyvora-speed' ); ?>
					</button>
				</p>
				<?php if ( 'nginx' === $ms_sc_family ) : ?>
					<p><label for="meyvora-nginx-snippet"><strong><?php esc_html_e( 'nginx configuration (paste into your server block)', 'meyvora-speed' ); ?></strong></label></p>
					<textarea id="meyvora-nginx-snippet" readonly="readonly" class="large-text code" rows="14"><?php echo esc_textarea( $ms_sc_nginx_snippet ); ?></textarea>
				<?php endif; ?>
				<?php if ( '' !== $ms_sc_manual_htaccess ) : ?>
					<p><label for="meyvora-manual-htaccess"><strong><?php esc_html_e( 'Add this to .htaccess manually (above WordPress rules)', 'meyvora-speed' ); ?></strong></label></p>
					<textarea id="meyvora-manual-htaccess" readonly="readonly" class="large-text code" rows="18"><?php echo esc_textarea( $ms_sc_manual_htaccess ); ?></textarea>
				<?php endif; ?>
			</div>

		</div>
	</div>
</div>

<?php
/**
 * Dashboard tab.
 *
 * @package Meyvora_Speed
 * @var Meyvora_Speed_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

$options     = $this->get_options();
$definitions = Meyvora_Speed_Module_Registry::get_definitions();
$base_url    = admin_url( 'admin.php?page=' . Meyvora_Speed_Admin::MENU_SLUG );
$opt_url     = add_query_arg( 'tab', 'optimizations', $base_url );
$tools_url   = add_query_arg( 'tab', 'tools', $base_url );
$info_url    = add_query_arg( 'tab', 'system-info', $base_url );

$enabled  = array();
$disabled = array();
foreach ( $definitions as $key => $info ) {
	$label = isset( $info['label'] ) ? $info['label'] : $key;
	if ( $options->is_enabled( $key ) ) {
		$enabled[] = $label;
	} else {
		$disabled[] = array(
			'label' => $label,
			'safe'  => $info['safe'] ?? true,
		);
	}
}
$total         = count( $definitions );
$enabled_count = count( $enabled );

require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
$ms_cache_count      = Meyvora_Speed_Page_Cache::get_cache_count();
$ms_cache_size       = Meyvora_Speed_Page_Cache::get_cache_size();
$ms_dropin_installed = file_exists( trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php' );
$ms_wp_cache_on      = defined( 'WP_CACHE' ) && WP_CACHE;
$ms_preload_last     = (int) get_option( 'meyvora_preload_last_run', 0 );

$dropin_pill_class = 'ms-status-ok';
if ( ! $ms_dropin_installed ) {
	$dropin_pill_class = 'ms-status-err';
} elseif ( ! $ms_wp_cache_on ) {
	$dropin_pill_class = 'ms-status-warn';
}
?>
<div class="meyvora-speed-dashboard">

	<?php require MEYVORA_SPEED_PATH . 'admin/views/partials/pagespeed-widget.php'; ?>

	<div class="meyvora-speed-card meyvora-dashboard-cache-widget" id="meyvora-dashboard-cache-widget">
		<h2><?php esc_html_e( 'Cache status', 'meyvora-speed' ); ?></h2>

		<?php if ( $options->is_enabled( 'page_cache' ) && ( ! $ms_dropin_installed || ! $ms_wp_cache_on ) ) : ?>
			<div class="ms-inline-alert" role="alert">
				<?php esc_html_e( 'Page Cache is enabled but the cache drop-in is not installed or WP_CACHE is off. Install the drop-in to enable caching.', 'meyvora-speed' ); ?>
				<button type="button" class="ms-btn ms-btn--secondary ms-btn--sm" id="meyvora-dashboard-cache-install"><?php esc_html_e( 'Install cache drop-in', 'meyvora-speed' ); ?></button>
			</div>
		<?php endif; ?>

		<div class="ms-metric-row">
			<div class="ms-metric">
				<div class="ms-metric-val" id="meyvora-dashboard-cache-count"><?php echo esc_html( (string) $ms_cache_count ); ?></div>
				<div class="ms-metric-lbl"><?php esc_html_e( 'Cached pages', 'meyvora-speed' ); ?></div>
			</div>
			<div class="ms-metric">
				<div class="ms-metric-val" id="meyvora-dashboard-cache-size"><?php echo esc_html( $ms_cache_size ); ?></div>
				<div class="ms-metric-lbl"><?php esc_html_e( 'Cache size', 'meyvora-speed' ); ?></div>
			</div>
			<div class="ms-metric">
				<div class="ms-metric-val">
					<span id="meyvora-dashboard-cache-dropin-status" class="ms-status-pill <?php echo esc_attr( $dropin_pill_class ); ?>" data-installed="<?php echo $ms_dropin_installed ? '1' : '0'; ?>" data-wp-cache="<?php echo $ms_wp_cache_on ? '1' : '0'; ?>">
						<?php
						if ( $ms_dropin_installed && $ms_wp_cache_on ) {
							esc_html_e( 'OK', 'meyvora-speed' );
						} elseif ( $ms_dropin_installed ) {
							esc_html_e( 'Warning', 'meyvora-speed' );
						} else {
							esc_html_e( 'Not installed', 'meyvora-speed' );
						}
						?>
					</span>
				</div>
				<div class="ms-metric-lbl"><?php esc_html_e( 'Drop-in', 'meyvora-speed' ); ?></div>
			</div>
			<div class="ms-metric">
				<div class="ms-metric-val" id="meyvora-dashboard-preload-last">
					<?php
					if ( $ms_preload_last > 0 ) {
						echo esc_html(
							sprintf(
								/* translators: %s: human-readable time ago */
								__( '%s ago', 'meyvora-speed' ),
								human_time_diff( $ms_preload_last, time() )
							)
						);
					} else {
						esc_html_e( 'Never', 'meyvora-speed' );
					}
					?>
				</div>
				<div class="ms-metric-lbl"><?php esc_html_e( 'Last preload', 'meyvora-speed' ); ?></div>
			</div>
		</div>

		<div class="ms-cache-actions">
			<button type="button" class="ms-btn ms-btn--secondary" id="meyvora-dashboard-cache-clear"><?php esc_html_e( 'Clear page cache', 'meyvora-speed' ); ?></button>
			<button type="button" class="ms-btn ms-btn--primary" id="meyvora-dashboard-cache-preload"><?php esc_html_e( 'Start preload', 'meyvora-speed' ); ?></button>
		</div>
		<p class="description" id="meyvora-dashboard-cache-msg" aria-live="polite"></p>
	</div>

	<div class="meyvora-speed-cards-grid">

		<div class="meyvora-speed-card">
			<h2><?php esc_html_e( 'Active Modules', 'meyvora-speed' ); ?></h2>
			<p class="meyvora-speed-stat"><?php echo esc_html( (string) $enabled_count ); ?> / <?php echo esc_html( (string) $total ); ?></p>
			<?php if ( $enabled ) : ?>
				<ul class="meyvora-speed-module-list">
					<?php foreach ( $enabled as $label ) : ?>
						<li class="meyvora-speed-module-on"><span class="meyvora-speed-dot meyvora-speed-dot--green"></span><?php echo esc_html( $label ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No modules active. Go to Optimizations to enable features.', 'meyvora-speed' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="meyvora-speed-card">
			<h2><?php esc_html_e( 'Recommended', 'meyvora-speed' ); ?></h2>
			<?php
			$safe_disabled = array_filter(
				$disabled,
				function ( $m ) {
					return true === $m['safe'];
				}
			);
			$safe_disabled = array_slice( array_values( $safe_disabled ), 0, 5 );
			?>
			<?php if ( $safe_disabled ) : ?>
				<p class="description"><?php esc_html_e( 'These safe optimizations are not yet active:', 'meyvora-speed' ); ?></p>
				<ul class="meyvora-speed-module-list">
					<?php foreach ( $safe_disabled as $ms_module ) : ?>
						<li class="meyvora-speed-module-off"><span class="meyvora-speed-dot meyvora-speed-dot--grey"></span><?php echo esc_html( $ms_module['label'] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p style="margin-top:0.75rem;">
					<a href="<?php echo esc_url( $opt_url ); ?>" class="ms-btn ms-btn--primary"><?php esc_html_e( 'Enable →', 'meyvora-speed' ); ?></a>
				</p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'All safe optimizations are active.', 'meyvora-speed' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="meyvora-speed-card">
			<h2><?php esc_html_e( 'Quick Actions', 'meyvora-speed' ); ?></h2>
			<a class="ms-quick-link" href="<?php echo esc_url( $opt_url ); ?>">
				<span class="ms-quick-link-icon" aria-hidden="true">⚙️</span>
				<span class="ms-quick-link-body">
					<span class="ms-quick-link-title"><?php esc_html_e( 'Optimizations', 'meyvora-speed' ); ?></span>
					<span class="ms-quick-link-desc"><?php esc_html_e( 'Enable or disable all modules.', 'meyvora-speed' ); ?></span>
				</span>
				<span class="ms-quick-link-arrow" aria-hidden="true">→</span>
			</a>
			<a class="ms-quick-link" href="<?php echo esc_url( $tools_url ); ?>">
				<span class="ms-quick-link-icon" aria-hidden="true">🔧</span>
				<span class="ms-quick-link-body">
					<span class="ms-quick-link-title"><?php esc_html_e( 'Tools', 'meyvora-speed' ); ?></span>
					<span class="ms-quick-link-desc"><?php esc_html_e( 'Clear cache, transients, optimize database.', 'meyvora-speed' ); ?></span>
				</span>
				<span class="ms-quick-link-arrow" aria-hidden="true">→</span>
			</a>
			<a class="ms-quick-link" href="<?php echo esc_url( $info_url ); ?>">
				<span class="ms-quick-link-icon" aria-hidden="true">ℹ️</span>
				<span class="ms-quick-link-body">
					<span class="ms-quick-link-title"><?php esc_html_e( 'System Info', 'meyvora-speed' ); ?></span>
					<span class="ms-quick-link-desc"><?php esc_html_e( 'PHP, WordPress, server details.', 'meyvora-speed' ); ?></span>
				</span>
				<span class="ms-quick-link-arrow" aria-hidden="true">→</span>
			</a>
		</div>

	</div>

</div>

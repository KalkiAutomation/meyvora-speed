<?php
/**
 * Admin page wrapper: header, tab nav, and tab content.
 *
 * @package Meyvora_Speed
 * @var Meyvora_Speed_Admin $admin
 * @var string $current_tab
 * @var array $tabs
 * @var string $base_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

$ms_safe_active = class_exists( 'Meyvora_Speed_Safe_Mode', false ) && Meyvora_Speed_Safe_Mode::is_active();

$tab_icons = array(
	'dashboard'     => '⚡',
	'optimizations' => '⚙️',
	'tools'         => '🔧',
	'system-info'   => 'ℹ️',
);
?>
<div class="wrap meyvora-speed-admin-wrap">
	<input type="hidden" id="meyvora-admin-ajax-nonce" value="<?php echo esc_attr( wp_create_nonce( MEYVORA_SPEED_NONCE_ACTION ) ); ?>" />
	<input type="hidden" id="ms-nonce" value="<?php echo esc_attr( wp_create_nonce( MEYVORA_SPEED_NONCE_ACTION ) ); ?>" />

	<header class="meyvora-speed-header">
		<div class="meyvora-speed-header-brand">
			<span class="meyvora-speed-logo" aria-hidden="true">
				<svg width="26" height="26" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg">
					<circle cx="13" cy="13" r="13" fill="var(--ms-brand, #4f46e5)"/>
					<path d="M14.2 6.5L8.5 14.2H12.3L11.8 19.5L17.5 11.8H13.7L14.2 6.5Z" fill="white"/>
				</svg>
			</span>
			<div class="meyvora-speed-header-titles">
				<span class="meyvora-speed-title"><?php esc_html_e( 'Meyvora Speed', 'meyvora-speed' ); ?></span>
				<span class="meyvora-speed-subtitle"><?php esc_html_e( 'Performance Optimizer', 'meyvora-speed' ); ?></span>
			</div>
		</div>
		<div class="meyvora-speed-header-actions">
			<span class="meyvora-speed-version-badge"><?php echo esc_html( 'v' . MEYVORA_SPEED_VERSION ); ?></span>
			<?php if ( $ms_safe_active ) : ?>
				<span class="description" style="margin:0;font-size:.78rem;color:var(--ms-text-muted,#64748b);"><?php esc_html_e( 'Safe Mode on', 'meyvora-speed' ); ?></span>
			<?php else : ?>
				<button type="button" class="ms-btn-safe-ghost" id="meyvora-safe-mode-enable"><?php esc_html_e( 'Safe Mode', 'meyvora-speed' ); ?></button>
			<?php endif; ?>
		</div>
	</header>

	<?php if ( $ms_safe_active ) : ?>
	<div class="ms-safe-banner" role="region" aria-label="<?php esc_attr_e( 'Safe Mode', 'meyvora-speed' ); ?>">
		<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
			<path d="M8 1.33L1.33 14.67h13.34L8 1.33zm0 3.2l4.27 8.8H3.73L8 4.53zM7.2 6.67h1.6v3.2H7.2v-3.2zm0 4.27h1.6v1.06H7.2v-1.06z" fill="#ea580c"/>
		</svg>
		<span class="ms-safe-banner__text">
			<strong><?php esc_html_e( 'Safe Mode Active', 'meyvora-speed' ); ?></strong>
			— <?php esc_html_e( 'All frontend optimizations are disabled. Click the button to turn Safe Mode off.', 'meyvora-speed' ); ?>
		</span>
		<button type="button" class="ms-safe-banner__btn" id="meyvora-safe-mode-disable"><?php esc_html_e( 'Deactivate Safe Mode', 'meyvora-speed' ); ?></button>
	</div>
	<?php endif; ?>

	<nav class="nav-tab-wrapper meyvora-speed-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Meyvora Speed sections', 'meyvora-speed' ); ?>">
		<?php foreach ( $tabs as $ms_tab_slug => $label ) : ?>
			<?php
			$icon = isset( $tab_icons[ $ms_tab_slug ] ) ? $tab_icons[ $ms_tab_slug ] . ' ' : '';
			?>
			<a href="<?php echo esc_url( add_query_arg( 'tab', $ms_tab_slug, $base_url ) ); ?>" class="nav-tab <?php echo $ms_tab_slug === $current_tab ? 'nav-tab-active' : ''; ?>" role="tab" aria-selected="<?php echo $ms_tab_slug === $current_tab ? 'true' : 'false'; ?>">
				<?php echo esc_html( $icon . $label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="meyvora-speed-tab-content">
		<?php $admin->render_tab_content( $current_tab ); ?>
	</div>

	<div id="ms-save-notice" style="display:none;" role="status" aria-live="polite"></div>

	<div id="ms-confirm-modal" class="ms-confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="ms-confirm-title" aria-hidden="true">
		<div class="ms-confirm-box">
			<h3 id="ms-confirm-title"><?php esc_html_e( 'Confirm action', 'meyvora-speed' ); ?></h3>
			<p id="ms-confirm-message"></p>
			<div class="ms-confirm-actions">
				<button type="button" class="ms-btn ms-btn--secondary" id="ms-confirm-cancel"><?php esc_html_e( 'Cancel', 'meyvora-speed' ); ?></button>
				<button type="button" class="ms-btn ms-btn--danger" id="ms-confirm-ok"><?php esc_html_e( 'Confirm', 'meyvora-speed' ); ?></button>
			</div>
		</div>
	</div>
</div>

<?php
/**
 * Core Web Vitals / PageSpeed Insights dashboard widget.
 *
 * @package Meyvora_Speed
 * @var Meyvora_Speed_Options $options Options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables. */

require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-pagespeed.php';

$psi_test_url = trim( (string) $options->get( 'pagespeed_track_url', '' ) );
if ( '' === $psi_test_url ) {
	$psi_test_url = home_url( '/' );
}

$api_key = (string) $options->get( 'pagespeed_api_key', '' );

$strategy_default = 'mobile';
$cached           = Meyvora_Speed_PageSpeed::get_cached( $psi_test_url, $strategy_default );
$has_score        = is_array( $cached ) && isset( $cached['score'] );
$score            = $has_score ? (int) $cached['score'] : 0;
$score_class      = Meyvora_Speed_PageSpeed::get_score_class( $score );
$score_modifier   = Meyvora_Speed_PageSpeed::score_class_to_modifier( $score_class );
$score_color      = Meyvora_Speed_PageSpeed::get_score_color( $has_score ? $score : 0 );
$psi_ext          = 'https://pagespeed.web.dev/?url=' . rawurlencode( $psi_test_url );

$circumference = 2 * M_PI * 54;
$dash_offset   = $has_score ? $circumference * ( 1 - min( 100, max( 0, $score ) ) / 100 ) : $circumference;

$fetched_label = '';
if ( $has_score && ! empty( $cached['fetched_at'] ) ) {
	$fetched_label = sprintf(
		/* translators: %s: human time diff */
		__( 'Cached score from %s ago.', 'meyvora-speed' ),
		human_time_diff( (int) $cached['fetched_at'], time() )
	);
}

$ms_metric_pill_class = 'ms-status-warn';
if ( $has_score ) {
	if ( 'ms-psi-good' === $score_modifier ) {
		$ms_metric_pill_class = 'ms-status-ok';
	} elseif ( 'ms-psi-poor' === $score_modifier ) {
		$ms_metric_pill_class = 'ms-status-err';
	} else {
		$ms_metric_pill_class = 'ms-status-warn';
	}
}
?>
<details class="meyvora-speed-card ms-psi-widget" id="ms-psi-widget" data-test-url="<?php echo esc_attr( $psi_test_url ); ?>" data-strategy="<?php echo esc_attr( $strategy_default ); ?>">
	<summary class="ms-psi-widget-summary">
		<span class="ms-psi-widget-summary-text">
			<?php esc_html_e( 'Core Web Vitals', 'meyvora-speed' ); ?>
			<a href="<?php echo esc_url( $psi_ext ); ?>" class="ms-psi-external" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Open PageSpeed Insights', 'meyvora-speed' ); ?>" onclick="event.stopPropagation();">
				<span class="dashicons dashicons-external" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'PageSpeed Insights (opens in a new tab)', 'meyvora-speed' ); ?></span>
			</a>
		</span>
	</summary>

	<div class="ms-psi-widget-body">
		<input type="hidden" id="ms-psi-nonce" value="<?php echo esc_attr( wp_create_nonce( MEYVORA_SPEED_NONCE_ACTION ) ); ?>" />

		<div class="ms-psi-head">
			<p class="ms-psi-cache-notice description" role="status">
				<span class="ms-psi-cache-age"><?php echo $has_score ? esc_html( $fetched_label ) : esc_html__( 'Scores are cached for one hour after each successful fetch.', 'meyvora-speed' ); ?></span>
			</p>

			<div class="ms-psi-toolbar">
				<div class="ms-psi-strategy-tabs" role="tablist">
					<button type="button" class="ms-psi-tab <?php echo 'mobile' === $strategy_default ? 'is-active' : ''; ?>" data-strategy="mobile" role="tab" aria-selected="<?php echo 'mobile' === $strategy_default ? 'true' : 'false'; ?>"><?php esc_html_e( 'Mobile', 'meyvora-speed' ); ?></button>
					<button type="button" class="ms-psi-tab <?php echo 'desktop' === $strategy_default ? 'is-active' : ''; ?>" data-strategy="desktop" role="tab" aria-selected="<?php echo 'desktop' === $strategy_default ? 'true' : 'false'; ?>"><?php esc_html_e( 'Desktop', 'meyvora-speed' ); ?></button>
				</div>
				<button type="button" class="ms-psi-refresh" id="ms-psi-refresh">
					<span class="ms-psi-refresh-label"><?php esc_html_e( 'Refresh Score', 'meyvora-speed' ); ?></span>
					<span class="ms-psi-spinner" aria-hidden="true"></span>
				</button>
			</div>

			<div class="ms-psi-error description" id="ms-psi-error" hidden></div>
			<div class="ms-psi-fallback description" id="ms-psi-fallback" hidden>
				<?php esc_html_e( 'Could not reach the PageSpeed API.', 'meyvora-speed' ); ?>
				<a href="<?php echo esc_url( $psi_ext ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Run a test on PageSpeed web.dev', 'meyvora-speed' ); ?></a>
			</div>

			<div class="ms-psi-main <?php echo $has_score ? '' : 'ms-psi-main--empty'; ?>" id="ms-psi-main">
				<div class="ms-psi-gauge-wrap">
					<svg class="ms-psi-gauge" viewBox="0 0 128 128" width="128" height="128" aria-hidden="true">
						<circle class="ms-psi-gauge-bg" cx="64" cy="64" r="54" fill="none" stroke-width="8" />
						<circle class="ms-psi-gauge-fill ms-psi-gauge-arc <?php echo esc_attr( $score_modifier ); ?>" cx="64" cy="64" r="54" fill="none" stroke-width="8" stroke-linecap="round" transform="rotate(-90 64 64)"
							stroke-dasharray="<?php echo esc_attr( (string) $circumference ); ?>"
							stroke-dashoffset="<?php echo esc_attr( (string) $dash_offset ); ?>"
							style="--ms-psi-circ: <?php echo esc_attr( (string) $circumference ); ?>;"
						/>
					</svg>
					<div class="ms-psi-gauge-center">
						<span class="ms-psi-score-num ms-psi-score <?php echo esc_attr( $has_score ? $score_modifier : '' ); ?>" id="ms-psi-score-display" style="<?php echo $has_score ? 'color:' . esc_attr( $score_color ) : ''; ?>"><?php echo $has_score ? (int) $score : '—'; ?></span>
					</div>
				</div>

				<div class="ms-psi-metrics-row">
					<div class="ms-psi-metric ms-status-pill <?php echo esc_attr( $has_score ? $ms_metric_pill_class : '' ); ?>">
						<span class="ms-psi-metric-label"><?php esc_html_e( 'LCP', 'meyvora-speed' ); ?></span>
						<span class="ms-psi-metric-value ms-psi-lcp"><?php echo $has_score ? esc_html( (string) $cached['lcp'] ) : '—'; ?></span>
						<span class="ms-psi-metric-dot <?php echo esc_attr( $has_score ? $score_modifier : '' ); ?>" aria-hidden="true"></span>
					</div>
					<div class="ms-psi-metric ms-status-pill <?php echo esc_attr( $has_score ? $ms_metric_pill_class : '' ); ?>">
						<span class="ms-psi-metric-label"><?php esc_html_e( 'TBT', 'meyvora-speed' ); ?></span>
						<span class="ms-psi-metric-value ms-psi-tbt"><?php echo $has_score ? esc_html( (string) $cached['fid'] ) : '—'; ?></span>
						<span class="ms-psi-metric-dot <?php echo esc_attr( $has_score ? $score_modifier : '' ); ?>" aria-hidden="true"></span>
					</div>
					<div class="ms-psi-metric ms-status-pill <?php echo esc_attr( $has_score ? $ms_metric_pill_class : '' ); ?>">
						<span class="ms-psi-metric-label"><?php esc_html_e( 'CLS', 'meyvora-speed' ); ?></span>
						<span class="ms-psi-metric-value ms-psi-cls"><?php echo $has_score ? esc_html( (string) $cached['cls'] ) : '—'; ?></span>
						<span class="ms-psi-metric-dot <?php echo esc_attr( $has_score ? $score_modifier : '' ); ?>" aria-hidden="true"></span>
					</div>
					<div class="ms-psi-metric ms-status-pill <?php echo esc_attr( $has_score ? $ms_metric_pill_class : '' ); ?>">
						<span class="ms-psi-metric-label"><?php esc_html_e( 'TTFB', 'meyvora-speed' ); ?></span>
						<span class="ms-psi-metric-value ms-psi-ttfb"><?php echo $has_score ? esc_html( (string) $cached['ttfb'] ) : '—'; ?></span>
						<span class="ms-psi-metric-dot <?php echo esc_attr( $has_score ? $score_modifier : '' ); ?>" aria-hidden="true"></span>
					</div>
					<div class="ms-psi-metric ms-status-pill <?php echo esc_attr( $has_score ? $ms_metric_pill_class : '' ); ?>">
						<span class="ms-psi-metric-label"><?php esc_html_e( 'Speed Index', 'meyvora-speed' ); ?></span>
						<span class="ms-psi-metric-value ms-psi-si"><?php echo $has_score ? esc_html( (string) $cached['speed_index'] ) : '—'; ?></span>
						<span class="ms-psi-metric-dot <?php echo esc_attr( $has_score ? $score_modifier : '' ); ?>" aria-hidden="true"></span>
					</div>
				</div>
			</div>
		</div>

		<?php if ( ! $has_score ) : ?>
			<p class="ms-psi-cta">
				<button type="button" class="ms-btn ms-btn--primary ms-psi-check" id="ms-psi-check"><?php esc_html_e( 'Check Performance Score', 'meyvora-speed' ); ?></button>
			</p>
		<?php endif; ?>

		<details class="ms-psi-advanced">
			<summary><?php esc_html_e( 'Advanced (API key & test URL)', 'meyvora-speed' ); ?></summary>
			<div class="ms-psi-advanced-fields">
				<p>
					<label for="ms-psi-api-key"><?php esc_html_e( 'PageSpeed API key', 'meyvora-speed' ); ?></label>
					<input type="password" class="regular-text" id="ms-psi-api-key" autocomplete="off" value="<?php echo esc_attr( $api_key ); ?>" placeholder="<?php esc_attr_e( 'Optional — higher quota', 'meyvora-speed' ); ?>" />
				</p>
				<p>
					<label for="ms-psi-track-url"><?php esc_html_e( 'URL to analyze', 'meyvora-speed' ); ?></label>
					<input type="url" class="regular-text widefat" id="ms-psi-track-url" value="<?php echo esc_attr( $psi_test_url ); ?>" />
				</p>
				<p>
					<button type="button" class="button" id="ms-psi-save-prefs"><?php esc_html_e( 'Save', 'meyvora-speed' ); ?></button>
					<button type="button" class="button" id="ms-psi-clear-cache"><?php esc_html_e( 'Clear cached scores', 'meyvora-speed' ); ?></button>
					<span class="description ms-psi-save-msg" id="ms-psi-save-msg" aria-live="polite"></span>
				</p>
			</div>
		</details>
	</div>
</details>

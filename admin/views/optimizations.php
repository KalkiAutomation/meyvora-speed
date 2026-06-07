<?php
/**
 * Optimizations tab — categorized panel UI v3.0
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
$groups      = Meyvora_Speed_Module_Registry::get_groups();

$active_group = $this->get_active_optimization_group();

$group_counts = array();
foreach ( $definitions as $key => $def ) {
	$g = $def['group'] ?? 'general';
	if ( ! isset( $group_counts[ $g ] ) ) {
		$group_counts[ $g ] = array(
			'total'  => 0,
			'active' => 0,
		);
	}
	++$group_counts[ $g ]['total'];
	if ( $options->is_enabled( $key ) ) {
		++$group_counts[ $g ]['active'];
	}
}

$sub_field_config = array(

	'lazy_load_iframes'             => array(
		'type'  => 'checkbox',
		'label' => __( 'Lazy Load Iframes', 'meyvora-speed' ),
		'help'  => __( 'Add loading="lazy" to all iframe elements.', 'meyvora-speed' ),
	),
	'lazy_load_videos'              => array(
		'type'  => 'checkbox',
		'label' => __( 'Lazy Load Videos', 'meyvora-speed' ),
		'help'  => __( 'Add preload="none" to video elements.', 'meyvora-speed' ),
	),
	'lazy_load_exclude_classes'     => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude by CSS Class', 'meyvora-speed' ),
		'placeholder' => "no-lazy\nslider-img",
		'help'        => __( 'One class name per line. Images/iframes with this class are skipped.', 'meyvora-speed' ),
	),
	'lazy_load_exclude_urls'        => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude by URL Substring', 'meyvora-speed' ),
		'placeholder' => "hero-image.jpg\n/wp-content/uploads/logo",
		'help'        => __( 'One URL substring per line. Any image whose src contains this string is skipped.', 'meyvora-speed' ),
	),
	'lazy_load_exclude_attrs'       => array(
		'type'        => 'text',
		'label'       => __( 'Exclude Attribute', 'meyvora-speed' ),
		'placeholder' => 'data-no-lazy',
		'help'        => __( 'HTML attribute name. Add this attribute to any element to skip lazy loading (e.g. data-no-lazy).', 'meyvora-speed' ),
	),
	'lazy_load_placeholder'         => array(
		'type'  => 'checkbox',
		'label' => __( 'Blur-up placeholder while loading', 'meyvora-speed' ),
		'help'  => __( 'Show a tiny blurred inline thumbnail while the full image loads. Smooth blur-to-sharp transition. Requires GD extension. Falls back silently if GD is unavailable.', 'meyvora-speed' ),
	),

	'webp_convert_on_upload'        => array(
		'type'  => 'checkbox',
		'label' => __( 'Convert on Upload', 'meyvora-speed' ),
		'help'  => __( 'Auto-convert JPEG/PNG to WebP when images are uploaded via Media Library.', 'meyvora-speed' ),
	),
	'webp_serve_existing'           => array(
		'type'  => 'checkbox',
		'label' => __( 'Serve WebP in HTML', 'meyvora-speed' ),
		'help'  => __( 'Rewrite img src/srcset in HTML to use .webp versions when they exist on disk.', 'meyvora-speed' ),
	),
	'webp_quality'                  => array(
		'type'  => 'number',
		'label' => __( 'WebP Quality (1–100)', 'meyvora-speed' ),
		'min'   => 1,
		'max'   => 100,
		'step'  => 1,
		'help'  => __( 'Lower = smaller file, less quality. 82 is a good default.', 'meyvora-speed' ),
	),
	'webp_exclude_urls'             => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude URLs from WebP', 'meyvora-speed' ),
		'placeholder' => "/logo.png\nbrand-image.jpg",
		'help'        => __( 'One URL substring per line. Matching images are not converted to WebP.', 'meyvora-speed' ),
	),
	'webp_avif_enabled'             => array(
		'type'  => 'checkbox',
		'label' => __( 'Also generate AVIF (next-gen format)', 'meyvora-speed' ),
		'help'  => __( 'AVIF files are ~50% smaller than WebP. Requires Imagick 7.0.10+ with libheif, or PHP 8.1+ with GD+libavif. Falls back to WebP automatically if not supported.', 'meyvora-speed' ),
	),

	'image_compression_quality'     => array(
		'type'  => 'number',
		'label' => __( 'JPEG quality (60–100)', 'meyvora-speed' ),
		'min'   => 60,
		'max'   => 100,
		'step'  => 1,
		'help'  => __( 'Higher = larger files, better quality. PNG zlib level is derived from this value. Never stored below 60.', 'meyvora-speed' ),
	),
	'image_compression_mode'        => array(
		'type'    => 'select',
		'label'   => __( 'Compression mode', 'meyvora-speed' ),
		'help'    => __( 'Lossy: smaller JPEG/PNG files. Lossless: PNG maximum zlib; JPEG at high quality (still re-encoded).', 'meyvora-speed' ),
		'choices' => array(
			'lossy'    => __( 'Lossy (recommended)', 'meyvora-speed' ),
			'lossless' => __( 'Lossless / high quality', 'meyvora-speed' ),
		),
	),
	'image_strip_exif'              => array(
		'type'  => 'checkbox',
		'label' => __( 'Strip metadata (EXIF)', 'meyvora-speed' ),
		'help'  => __( 'Removes camera/GPS data from JPEG and profiles from PNG for privacy and smaller files.', 'meyvora-speed' ),
	),
	'image_compression_use_imagick' => array(
		'type'  => 'checkbox',
		'label' => __( 'Prefer Imagick', 'meyvora-speed' ),
		'help'  => __( 'Use the Imagick extension when available; otherwise GD is used.', 'meyvora-speed' ),
	),

	'defer_scripts_exclude'         => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude Script Handles', 'meyvora-speed' ),
		'placeholder' => "my-slider\ncheckout-script",
		'help'        => __( 'One WordPress script handle per line. Use data-no-defer attribute directly on script tags as an alternative.', 'meyvora-speed' ),
	),
	'defer_scripts_exclude_urls'    => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude by Script URL', 'meyvora-speed' ),
		'placeholder' => "stripe.js\npaypal.com/sdk",
		'help'        => __( 'One URL substring per line. Scripts whose src contains this string are not deferred.', 'meyvora-speed' ),
	),

	'async_scripts_exclude'         => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude Script Handles', 'meyvora-speed' ),
		'placeholder' => "wc-cart\ncheckout",
		'help'        => __( 'One WordPress script handle per line. Use data-no-async on script tags as an alternative.', 'meyvora-speed' ),
	),
	'async_scripts_exclude_urls'    => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude by Script URL', 'meyvora-speed' ),
		'placeholder' => "analytics.js\ngoogletag",
		'help'        => __( 'One URL substring per line. Scripts whose src contains this string are not made async.', 'meyvora-speed' ),
	),

	'delay_js_mode'                 => array(
		'type'    => 'select',
		'label'   => __( 'Delay mode', 'meyvora-speed' ),
		'help'    => __( 'Specific: delay only scripts matching the list below. All: delay every script except exclusions and jQuery core.', 'meyvora-speed' ),
		'choices' => array(
			'specific' => __( 'Specific scripts only', 'meyvora-speed' ),
			'all'      => __( 'All scripts (except exclusions)', 'meyvora-speed' ),
		),
	),
	'delay_js_scripts'              => array(
		'type'        => 'textarea',
		'label'       => __( 'Scripts to Delay', 'meyvora-speed' ),
		'placeholder' => "google-analytics\nfacebook.net/en_US",
		'help'        => __( 'One URL or content keyword per line. Used in Specific mode. Matching external src or inline script content is delayed until interaction.', 'meyvora-speed' ),
	),
	'delay_js_exclude'              => array(
		'type'        => 'textarea',
		'label'       => __( 'Never Delay (exclude)', 'meyvora-speed' ),
		'placeholder' => "stripe.com\nwp-includes/js",
		'help'        => __( 'One URL or content keyword per line. Matching scripts are never delayed, even in All mode.', 'meyvora-speed' ),
	),
	'delay_js_timeout'              => array(
		'type'  => 'number',
		'label' => __( 'Fallback Timeout (ms)', 'meyvora-speed' ),
		'min'   => 0,
		'max'   => 15000,
		'step'  => 500,
		'help'  => __( 'Load delayed scripts after this many milliseconds even if no user interaction. 0 = no auto-load.', 'meyvora-speed' ),
	),

	'move_scripts_footer_exclude'   => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude Scripts', 'meyvora-speed' ),
		'placeholder' => "wc-cart\ncritical-header-script",
		'help'        => __( 'One script handle or URL substring per line. Matching scripts stay in &lt;head&gt;.', 'meyvora-speed' ),
	),

	'critical_css_content'          => array(
		'type'        => 'css_editor',
		'label'       => __( 'Critical CSS', 'meyvora-speed' ),
		'placeholder' => "/* Paste your above-the-fold CSS here */\nbody { margin: 0; }\n.header { ... }",
		'help'        => __( 'CSS pasted here is inlined in &lt;head&gt;. All other stylesheets are deferred. Use a tool like criticalcss.com to generate this.', 'meyvora-speed' ),
	),
	'critical_css_auto'             => array(
		'type'  => 'checkbox',
		'label' => __( 'Enable auto critical CSS (legacy toggle)', 'meyvora-speed' ),
		'help'  => __( 'Same as turning on "Auto-Generate Critical CSS" below. When either is on, manual critical CSS is skipped.', 'meyvora-speed' ),
	),

	'critical_css_safelist'         => array(
		'type'        => 'textarea',
		'label'       => __( 'Critical CSS safelist (selectors)', 'meyvora-speed' ),
		'placeholder' => ".my-header\n#masthead",
		'help'        => __( 'One substring per line. Rules whose selectors contain any line are kept in generated critical CSS.', 'meyvora-speed' ),
	),
	'critical_css_cache_ttl'        => array(
		'type'  => 'number',
		'label' => __( 'Critical CSS cache TTL (seconds)', 'meyvora-speed' ),
		'min'   => 3600,
		'max'   => 31536000,
		'step'  => 3600,
		'help'  => __( '604800 = 7 days. Regenerate after expiry on next visit.', 'meyvora-speed' ),
	),

	'dns_prefetch_urls'             => array(
		'type'        => 'textarea',
		'label'       => __( 'DNS Prefetch URLs', 'meyvora-speed' ),
		'placeholder' => "https://fonts.googleapis.com\nhttps://cdn.example.com",
		'help'        => __( 'One URL per line. Adds &lt;link rel="dns-prefetch"&gt; hints.', 'meyvora-speed' ),
	),
	'dns_preconnect_urls'           => array(
		'type'        => 'textarea',
		'label'       => __( 'Preconnect URLs', 'meyvora-speed' ),
		'placeholder' => "https://fonts.gstatic.com\nhttps://api.example.com",
		'help'        => __( 'One URL per line. Adds &lt;link rel="preconnect" crossorigin&gt; hints. Use for same-origin resources.', 'meyvora-speed' ),
	),
	'preload_urls'                  => array(
		'type'        => 'textarea',
		'label'       => __( 'Preload URLs', 'meyvora-speed' ),
		'placeholder' => "https://example.com/fonts/hero.woff2\nhttps://example.com/css/critical.css",
		'help'        => __( 'One URL per line. Resource type (as=) is auto-detected from file extension.', 'meyvora-speed' ),
	),

	'cache_control_ttl'             => array(
		'type'  => 'number',
		'label' => __( 'Cache TTL (seconds)', 'meyvora-speed' ),
		'min'   => 60,
		'max'   => 86400,
		'step'  => 60,
		'help'  => __( '3600 = 1 hour. 86400 = 24 hours.', 'meyvora-speed' ),
	),

	'preload_on_publish'            => array(
		'type'  => 'checkbox',
		'label' => __( 'Preload after publish / theme change', 'meyvora-speed' ),
		'help'  => __( 'Purges page cache and schedules a full sitemap preload ~60 seconds after you publish, delete a post, or switch theme. Requires Full Page Cache enabled.', 'meyvora-speed' ),
	),
	'preload_batch_size'            => array(
		'type'  => 'number',
		'label' => __( 'URLs per cron batch', 'meyvora-speed' ),
		'min'   => 1,
		'max'   => 50,
		'step'  => 1,
		'help'  => __( 'How many URLs to fetch per WP-Cron run. Batches are spaced 2 seconds apart.', 'meyvora-speed' ),
	),
	'preload_max_urls'              => array(
		'type'  => 'number',
		'label' => __( 'Max URLs to preload', 'meyvora-speed' ),
		'min'   => 1,
		'max'   => 5000,
		'step'  => 1,
		'help'  => __( 'Cap sitemap-derived URLs (default 500).', 'meyvora-speed' ),
	),
	'preload_interval'              => array(
		'type'    => 'select',
		'label'   => __( 'Cron schedule label (reserved)', 'meyvora-speed' ),
		'help'    => __( 'Registers a custom WP-Cron schedule when set to Meyvora custom. Batches use single events, not this interval.', 'meyvora-speed' ),
		'choices' => array(
			'hourly'                => __( 'Hourly', 'meyvora-speed' ),
			'twicedaily'            => __( 'Twice daily', 'meyvora-speed' ),
			'daily'                 => __( 'Daily', 'meyvora-speed' ),
			'weekly'                => __( 'Weekly', 'meyvora-speed' ),
			'meyvora_hourly_custom' => __( 'Meyvora custom (1 hour)', 'meyvora-speed' ),
		),
	),
	'preload_debug_override'        => array(
		'type'  => 'checkbox',
		'label' => __( 'Allow preload when WP_DEBUG is on', 'meyvora-speed' ),
		'help'  => __( 'By default preloading is disabled while WP_DEBUG is true to avoid hammering dev sites.', 'meyvora-speed' ),
	),

	'page_cache_mobile_separate'    => array(
		'type'  => 'checkbox',
		'label' => __( 'Separate cache for mobile visitors', 'meyvora-speed' ),
		'help'  => __( 'Serve a different cached page to mobile device users. Enable if your theme or ads behave differently on mobile.', 'meyvora-speed' ),
	),
	'page_cache_user_roles'         => array(
		'type'  => 'checkbox',
		'label' => __( 'Cache per user role', 'meyvora-speed' ),
		'help'  => __( 'Serve role-specific cached pages to logged-in users (subscribers, customers, editors). Each role gets its own cache key. Increases cache storage but allows personalised caching.', 'meyvora-speed' ),
	),

	'rest_cache_ttl'                => array(
		'type'  => 'number',
		'label' => __( 'Cache TTL (seconds)', 'meyvora-speed' ),
		'min'   => 30,
		'max'   => 86400,
		'step'  => 30,
		'help'  => __( 'How long to cache REST responses. 300 = 5 min. Cache clears automatically when any post is published or updated.', 'meyvora-speed' ),
	),
	'rest_cache_exclude_routes'     => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude routes', 'meyvora-speed' ),
		'placeholder' => "/wp/v2/users\n/wp/v2/comments",
		'help'        => __( 'One route substring per line. Matching REST API routes are never cached.', 'meyvora-speed' ),
	),

	'object_cache_type'             => array(
		'type'    => 'select',
		'label'   => __( 'Cache Type', 'meyvora-speed' ),
		'choices' => array(
			'redis'     => __( 'Redis', 'meyvora-speed' ),
			'memcached' => __( 'Memcached', 'meyvora-speed' ),
		),
		'help'    => __( 'Which object cache backend to connect to.', 'meyvora-speed' ),
	),
	'object_cache_redis_host'       => array(
		'type'        => 'text',
		'label'       => __( 'Host', 'meyvora-speed' ),
		'placeholder' => '127.0.0.1',
		'help'        => __( 'Redis/Memcached server hostname or IP.', 'meyvora-speed' ),
	),
	'object_cache_redis_port'       => array(
		'type'  => 'number',
		'label' => __( 'Port', 'meyvora-speed' ),
		'min'   => 1,
		'max'   => 65535,
		'help'  => __( 'Default Redis: 6379. Default Memcached: 11211.', 'meyvora-speed' ),
	),
	'object_cache_redis_password'   => array(
		'type'  => 'text',
		'label' => __( 'Password (Redis)', 'meyvora-speed' ),
		'help'  => __( 'Leave empty if no AUTH required.', 'meyvora-speed' ),
	),
	'object_cache_redis_db'         => array(
		'type'  => 'number',
		'label' => __( 'Database index (Redis)', 'meyvora-speed' ),
		'min'   => 0,
		'max'   => 15,
		'help'  => __( 'Redis database index. Default: 0.', 'meyvora-speed' ),
	),

	'cdn_url'                       => array(
		'type'        => 'text',
		'label'       => __( 'CDN Hostname', 'meyvora-speed' ),
		'placeholder' => 'https://cdn.yoursite.com',
		'help'        => __( 'Your CDN pull-zone URL. All static assets will be rewritten to load from this origin. Works with Cloudflare, BunnyCDN, KeyCDN, etc.', 'meyvora-speed' ),
	),
	'cdn_included_extensions'       => array(
		'type'        => 'text',
		'label'       => __( 'File Extensions to Rewrite', 'meyvora-speed' ),
		'placeholder' => 'css,js,png,jpg,jpeg,gif,webp,svg,woff,woff2',
		'help'        => __( 'Comma-separated list of file extensions. Only files with these extensions are rewritten to CDN URLs.', 'meyvora-speed' ),
	),
	'cdn_exclude_paths'             => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude URL Paths', 'meyvora-speed' ),
		'placeholder' => "/wp-content/uploads/private/\n/protected-file.pdf",
		'help'        => __( 'One URL substring per line. Files matching these strings are never rewritten to CDN URLs.', 'meyvora-speed' ),
	),

	'cloudflare_api_token'          => array(
		'type'        => 'text',
		'label'       => __( 'API Token', 'meyvora-speed' ),
		'placeholder' => 'your-cloudflare-api-token',
		'help'        => __( 'Create a token at dash.cloudflare.com → My Profile → API Tokens. Needs Zone:Cache Purge permission.', 'meyvora-speed' ),
	),
	'cloudflare_zone_id'            => array(
		'type'        => 'text',
		'label'       => __( 'Zone ID', 'meyvora-speed' ),
		'placeholder' => 'your-zone-id',
		'help'        => __( 'Found on the Overview page of your domain in the Cloudflare dashboard (right sidebar).', 'meyvora-speed' ),
	),
	'cloudflare_purge_related'      => array(
		'type'  => 'checkbox',
		'label' => __( 'Also purge related URLs', 'meyvora-speed' ),
		'help'  => __( 'When a post is updated, also purge the homepage, post type archive, and taxonomy archive URLs.', 'meyvora-speed' ),
	),

	'heartbeat_admin'               => array(
		'type'  => 'checkbox',
		'label' => __( 'Allow Heartbeat in wp-admin', 'meyvora-speed' ),
		'help'  => __( 'Disable to stop Heartbeat polling in wp-admin (saves DB queries).', 'meyvora-speed' ),
	),
	'heartbeat_editor'              => array(
		'type'  => 'checkbox',
		'label' => __( 'Allow Heartbeat in Editor', 'meyvora-speed' ),
		'help'  => __( 'Disable to stop Heartbeat in block editor / Elementor editor.', 'meyvora-speed' ),
	),
	'heartbeat_frontend'            => array(
		'type'  => 'checkbox',
		'label' => __( 'Slow Heartbeat on Frontend', 'meyvora-speed' ),
		'help'  => __( 'Reduces frontend Heartbeat polling to the interval below instead of disabling it.', 'meyvora-speed' ),
	),
	'heartbeat_interval'            => array(
		'type'  => 'number',
		'label' => __( 'Heartbeat Interval (seconds)', 'meyvora-speed' ),
		'min'   => 15,
		'max'   => 300,
		'step'  => 5,
		'help'  => __( 'How often Heartbeat polls the server on the frontend. Default is 60.', 'meyvora-speed' ),
	),

	'revisions_limit'               => array(
		'type'  => 'number',
		'label' => __( 'Max Revisions per Post', 'meyvora-speed' ),
		'min'   => 0,
		'max'   => 50,
		'step'  => 1,
		'help'  => __( '0 = disable revisions entirely.', 'meyvora-speed' ),
	),

	'db_cleanup_frequency'          => array(
		'type'    => 'select',
		'label'   => __( 'Database cleanup schedule', 'meyvora-speed' ),
		'help'    => __( 'How often to run scheduled cleanup when the Scheduled Database Cleanup module is enabled.', 'meyvora-speed' ),
		'choices' => array(
			'daily'   => __( 'Daily', 'meyvora-speed' ),
			'weekly'  => __( 'Weekly', 'meyvora-speed' ),
			'monthly' => __( 'Monthly', 'meyvora-speed' ),
		),
	),

	'elementor_google_fonts'        => array(
		'type'  => 'checkbox',
		'label' => __( 'Remove Elementor Google Fonts', 'meyvora-speed' ),
		'help'  => __( 'Dequeue Google Fonts loaded by Elementor. Use your own font loading instead.', 'meyvora-speed' ),
	),
	'elementor_font_awesome'        => array(
		'type'  => 'checkbox',
		'label' => __( 'Remove Elementor Font Awesome', 'meyvora-speed' ),
		'help'  => __( 'Dequeue Font Awesome loaded by Elementor. Only enable if you do not use icon widgets.', 'meyvora-speed' ),
	),

	'rucss_safelist'                => array(
		'type'        => 'textarea',
		'label'       => __( 'Selector safelist', 'meyvora-speed' ),
		'placeholder' => ".menu-open\n#drawer",
		'help'        => __( 'One selector substring per line. Rules whose selector text contains any of these lines are always kept (e.g. classes toggled by JavaScript).', 'meyvora-speed' ),
	),
	'rucss_exclude_urls'            => array(
		'type'        => 'textarea',
		'label'       => __( 'Exclude URLs', 'meyvora-speed' ),
		'placeholder' => "/checkout/\n/wp-admin/",
		'help'        => __( 'One URL substring per line. RUCSS is skipped when the request URI contains a line.', 'meyvora-speed' ),
	),
	'rucss_logged_in'               => array(
		'type'  => 'checkbox',
		'label' => __( 'Process when logged in', 'meyvora-speed' ),
		'help'  => __( 'By default RUCSS is disabled for logged-in users (admin bar and personalized HTML). Enable to still strip CSS for logged-in visitors.', 'meyvora-speed' ),
	),
);

?>
<div class="ms-opt-wrap">

	<aside class="ms-opt-sidebar" id="ms-opt-sidebar">
		<div class="ms-sidebar-search">
			<label for="ms-module-search" class="screen-reader-text"><?php esc_html_e( 'Search modules', 'meyvora-speed' ); ?></label>
			<input type="search" id="ms-module-search" placeholder="<?php esc_attr_e( 'Search modules…', 'meyvora-speed' ); ?>" autocomplete="off" />
		</div>
		<nav class="ms-opt-nav" id="ms-opt-nav" aria-label="<?php esc_attr_e( 'Optimization categories', 'meyvora-speed' ); ?>">
			<?php
			foreach ( $groups as $slug => $group ) :
				$counts    = $group_counts[ $slug ] ?? array(
					'total'  => 0,
					'active' => 0,
				);
				$is_active = ( $slug === $active_group );
				?>
			<a href="#" class="ms-nav-item <?php echo $is_active ? 'is-active' : ''; ?>" data-group="<?php echo esc_attr( $slug ); ?>">
				<span class="ms-nav-icon"><?php echo esc_html( $group['icon'] ); ?></span>
				<span class="ms-nav-label"><?php echo esc_html( $group['label'] ); ?></span>
				<?php if ( $counts['active'] > 0 ) : ?>
				<span class="ms-nav-badge"><?php echo esc_html( (string) $counts['active'] ); ?></span>
				<?php endif; ?>
			</a>
			<?php endforeach; ?>
			<p style="padding:.5rem 1rem .75rem;font-size:.72rem;color:#64748b;line-height:1.4;margin:0;">
				<?php esc_html_e( 'Click any category to view its settings.', 'meyvora-speed' ); ?>
			</p>
		</nav>
	</aside>

	<div class="ms-opt-main">
		<div class="ms-opt-main-bar">
			<button type="button" id="ms-sidebar-toggle" aria-expanded="false" aria-controls="ms-opt-nav" aria-label="<?php esc_attr_e( 'Toggle optimization menu', 'meyvora-speed' ); ?>">
				<span></span><span></span><span></span>
			</button>
			<span class="description" style="margin:0;font-size:.82rem;"><?php esc_html_e( 'Browse categories', 'meyvora-speed' ); ?></span>
		</div>
		<div class="ms-opt-main-inner">
		<div class="ms-opt-panels" id="ms-opt-panels">
	<?php
	foreach ( $groups as $slug => $group ) :
		$group_modules = array_filter(
			$definitions,
			function ( $d ) use ( $slug ) {
				return ( $d['group'] ?? '' ) === $slug;
			}
		);
		?>
	<div class="ms-opt-panel <?php echo $slug === $active_group ? 'is-active' : ''; ?>" data-panel="<?php echo esc_attr( $slug ); ?>">

		<div class="ms-panel-header">
			<h2 class="ms-panel-title">
				<span class="ms-panel-icon" aria-hidden="true"><?php echo esc_html( $group['icon'] ); ?></span>
				<?php echo esc_html( $group['label'] ); ?>
				<?php
				$cnt = $group_counts[ $slug ] ?? array(
					'total'  => 0,
					'active' => 0,
				);
				?>
				<span class="ms-panel-count"><?php echo esc_html( (string) (int) $cnt['total'] ); ?> <?php esc_html_e( 'modules', 'meyvora-speed' ); ?></span>
			</h2>
			<p class="description" style="margin:0;font-size:.8rem;">
				<?php
				printf(
					/* translators: 1: number of active optimizations, 2: total optimizations in group */
					esc_html__( '%1$d of %2$d optimizations active', 'meyvora-speed' ),
					(int) $cnt['active'],
					(int) $cnt['total']
				);
				?>
			</p>
		</div>

		<div class="ms-module-list">
		<?php
		foreach ( $group_modules as $opt_key => $def ) :
			$enabled       = $options->is_enabled( $opt_key );
			$is_safe       = $def['safe'] ?? true;
			$impact        = $def['impact'] ?? 'low';
			$sub_options   = $def['sub_options'] ?? array();
			$field_id      = 'ms-toggle-' . esc_attr( $opt_key );
			$impact_labels = array(
				'high'   => __( 'High Impact', 'meyvora-speed' ),
				'medium' => __( 'Medium', 'meyvora-speed' ),
				'low'    => __( 'Low', 'meyvora-speed' ),
			);
			?>
		<div class="ms-module <?php echo $enabled ? 'is-enabled' : ''; ?>" data-key="<?php echo esc_attr( $opt_key ); ?>">

			<div class="ms-module-main">
				<div class="ms-module-toggle">
					<label class="ms-toggle" for="<?php echo esc_attr( $field_id ); ?>">
						<input type="checkbox"
							id="<?php echo esc_attr( $field_id ); ?>"
							class="ms-toggle-input"
							data-option="<?php echo esc_attr( $opt_key ); ?>"
							<?php checked( $enabled ); ?> />
						<span class="ms-toggle-track"></span>
					</label>
				</div>
				<div class="ms-module-body">
					<div class="ms-module-title"><?php echo esc_html( $def['label'] ?? $opt_key ); ?></div>
					<p class="ms-module-desc"><?php echo wp_kses_post( $def['description'] ?? '' ); ?></p>
				</div>
				<div class="ms-module-badges">
					<span class="ms-safe-badge <?php echo $is_safe ? 'ms-safe-badge--safe' : 'ms-safe-badge--test'; ?>">
						<?php echo $is_safe ? esc_html__( 'Safe', 'meyvora-speed' ) : esc_html__( 'Test First', 'meyvora-speed' ); ?>
					</span>
					<span class="ms-impact ms-impact--<?php echo esc_attr( $impact ); ?>">
						<?php echo esc_html( $impact_labels[ $impact ] ?? $impact ); ?>
					</span>
				</div>
			</div>

			<?php if ( ! empty( $sub_options ) ) : ?>
			<div class="ms-sub-options" data-label="<?php esc_attr_e( 'Module settings', 'meyvora-speed' ); ?>">
				<?php
				foreach ( $sub_options as $sub_key ) :
					$cfg = $sub_field_config[ $sub_key ] ?? null;
					if ( ! $cfg ) {
						continue;
					}
					$sub_val = $options->get( $sub_key );
					if ( 'cloudflare_api_token' === $sub_key ) {
						$sub_val = '';
					}
					$sub_id        = 'ms-sf-' . esc_attr( $sub_key );
					$ms_field_type = $cfg['type'];
					$label         = $cfg['label'] ?? $sub_key;
					$help          = $cfg['help'] ?? '';
					$ph            = $cfg['placeholder'] ?? '';
					?>
				<div class="ms-sub-row ms-sub-row--<?php echo esc_attr( $ms_field_type ); ?>">
					<?php if ( 'checkbox' === $ms_field_type ) : ?>
						<label class="ms-sub-check-label" for="<?php echo esc_attr( $sub_id ); ?>">
							<input type="checkbox"
									id="<?php echo esc_attr( $sub_id ); ?>"
									class="ms-toggle-input"
									data-option="<?php echo esc_attr( $sub_key ); ?>"
									<?php checked( (bool) $sub_val ); ?> />
							<span class="ms-sub-check-text"><?php echo esc_html( $label ); ?></span>
						</label>
						<?php if ( $help ) : ?>
						<p class="ms-sub-help"><?php echo esc_html( $help ); ?></p>
						<?php endif; ?>

					<?php elseif ( 'textarea' === $ms_field_type ) : ?>
						<label class="ms-sub-label" for="<?php echo esc_attr( $sub_id ); ?>"><?php echo esc_html( $label ); ?></label>
						<textarea id="<?php echo esc_attr( $sub_id ); ?>"
									class="ms-sub-textarea"
									data-option="<?php echo esc_attr( $sub_key ); ?>"
									rows="4"
									placeholder="<?php echo esc_attr( $ph ); ?>"><?php echo esc_textarea( (string) $sub_val ); ?></textarea>
						<?php if ( $help ) : ?>
						<p class="ms-sub-help"><?php echo esc_html( $help ); ?></p>
						<?php endif; ?>

					<?php elseif ( 'css_editor' === $ms_field_type ) : ?>
						<label class="ms-sub-label" for="<?php echo esc_attr( $sub_id ); ?>"><?php echo esc_html( $label ); ?></label>
						<textarea id="<?php echo esc_attr( $sub_id ); ?>"
									class="ms-sub-textarea ms-sub-textarea--css"
									data-option="<?php echo esc_attr( $sub_key ); ?>"
									rows="8"
									placeholder="<?php echo esc_attr( $ph ); ?>"><?php echo esc_textarea( (string) $sub_val ); ?></textarea>
						<?php if ( $help ) : ?>
						<p class="ms-sub-help"><?php echo esc_html( $help ); ?></p>
						<?php endif; ?>

					<?php elseif ( 'text' === $ms_field_type ) : ?>
						<label class="ms-sub-label" for="<?php echo esc_attr( $sub_id ); ?>"><?php echo esc_html( $label ); ?></label>
						<input type="text"
								id="<?php echo esc_attr( $sub_id ); ?>"
								class="ms-sub-text"
								data-option="<?php echo esc_attr( $sub_key ); ?>"
								value="<?php echo esc_attr( (string) $sub_val ); ?>"
								placeholder="<?php echo esc_attr( $ph ); ?>" />
						<?php if ( $help ) : ?>
						<p class="ms-sub-help"><?php echo esc_html( $help ); ?></p>
						<?php endif; ?>

					<?php elseif ( 'number' === $ms_field_type ) : ?>
						<label class="ms-sub-label" for="<?php echo esc_attr( $sub_id ); ?>"><?php echo esc_html( $label ); ?></label>
						<input type="number"
								id="<?php echo esc_attr( $sub_id ); ?>"
								class="ms-sub-number"
								data-option="<?php echo esc_attr( $sub_key ); ?>"
								value="<?php echo esc_attr( (string) $sub_val ); ?>"
								min="<?php echo esc_attr( (string) ( $cfg['min'] ?? 0 ) ); ?>"
								max="<?php echo esc_attr( (string) ( $cfg['max'] ?? 9999 ) ); ?>"
								step="<?php echo esc_attr( (string) ( $cfg['step'] ?? 1 ) ); ?>" />
						<?php if ( $help ) : ?>
						<p class="ms-sub-help"><?php echo esc_html( $help ); ?></p>
						<?php endif; ?>

					<?php elseif ( 'select' === $ms_field_type ) : ?>
						<label class="ms-sub-label" for="<?php echo esc_attr( $sub_id ); ?>"><?php echo esc_html( $label ); ?></label>
						<select id="<?php echo esc_attr( $sub_id ); ?>"
								class="ms-sub-select"
								data-option="<?php echo esc_attr( $sub_key ); ?>">
							<?php
							$choices = $cfg['choices'] ?? array();
							foreach ( $choices as $choice_val => $choice_label ) :
								?>
							<option value="<?php echo esc_attr( (string) $choice_val ); ?>" <?php selected( (string) $sub_val, (string) $choice_val ); ?>><?php echo esc_html( (string) $choice_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( $help ) : ?>
						<p class="ms-sub-help"><?php echo esc_html( $help ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

		</div>
		<?php endforeach; ?>
		</div>

	</div>
	<?php endforeach; ?>
	</div>

		<div class="ms-opt-footer">
			<span id="ms-unsaved-indicator"><?php esc_html_e( 'You have unsaved changes', 'meyvora-speed' ); ?></span>
			<button type="button" id="ms-save-btn">
				<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
					<path d="M3 14.5h10a.5.5 0 0 0 .5-.5v-9l-2.5-2.5H3a.5.5 0 0 0-.5.5v11a.5.5 0 0 0 .5.5z" stroke="currentColor" stroke-width="1.2" fill="none"/>
					<path d="M9.5 1.5V4h3" stroke="currentColor" stroke-width="1.2" fill="none"/>
					<path d="M5 8h6M5 10.5h4" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>
				</svg>
				<?php esc_html_e( 'Save Changes', 'meyvora-speed' ); ?>
			</button>
		</div>
	</div>
	</div>

</div>

<div id="ms-sidebar-overlay" aria-hidden="true"></div>

<input type="hidden" id="ms-option-key" value="<?php echo esc_attr( Meyvora_Speed_Options::OPTION_KEY ); ?>" />

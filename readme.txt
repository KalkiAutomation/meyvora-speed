=== Meyvora Speed – Performance & Cache Optimizer ===

Contributors: kalkiautomation
Tags: cache, cdn, minify, speed, performance
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Page cache, CDN, minify, WebP, and Core Web Vitals for WordPress. Modular optimizations for any host.

== Description ==

Meyvora Speed is a modular performance plugin: enable only the features you need. Optimizations are isolated so turning one on does not depend on breaking another. It runs on shared hosting, VPS, or dedicated servers — **no LiteSpeed-only or nginx-only requirements**.

**Caching & delivery**

* Full page cache (disk) for anonymous visitors — optional TTL and URL exclusions
* Cache preloading from your sitemap after publish/update
* CDN URL rewriting for static assets (hostname, extensions, path exclusions)
* Cache-Control / Expires for static HTML (auto-skips when another page cache is active)
* GZIP and Brotli for text assets (Apache/LiteSpeed rules plus nginx snippet)

**HTML, CSS & JavaScript**

* Minify HTML; DNS prefetch and preconnect; preload critical URLs
* Minify inline CSS; minify and combine CSS files; remove unused CSS (RUCSS) with safelist and URL rules
* Critical CSS (manual or auto-generated per page type); Google Fonts `font-display=swap` and combined font requests
* Remove block library CSS when your theme allows; strip admin bar CSS for non-admins
* Defer, async, or delay JavaScript; move scripts to footer; minify and combine JS files
* Full-page output buffer for lazy load and script features

**Images & media**

* Lazy load images (optional iframes/videos); LCP-aware; exclude by class, URL, or attribute
* WebP conversion on upload and WebP serving in HTML
* Lossy or lossless image compression on upload (Imagick/GD); optional EXIF strip
* Add missing width/height for CLS; optional Dashicons removal for guests; RSS/self-pingback controls

**Database & security**

* Heartbeat control (admin/editor/frontend); limit revisions; reduce auto-draft noise
* Disable XML-RPC; hide WordPress version; block user enumeration; disable theme/plugin file editor

**Works with WooCommerce and Elementor**

When WooCommerce or Elementor is active, optional modules can dequeue unused assets on non-shop pages, adjust cart fragments, or remove bundled fonts — without requiring either plugin.

**Dashboard & tools**

* Core Web Vitals / PageSpeed Insights widget (optional API key); module status overview
* Clear transients, flush object cache, optimize database, WebP bulk tools, reset settings

== External services ==

This plugin may connect to third-party services **only when the related feature is enabled** (or when an administrator runs a related tool). No data is sent unless you turn on that feature.

= Google PageSpeed Insights API =

* **What is sent:** The URL you choose to test, the test strategy (`mobile` or `desktop`), and optionally your Google API key (stored in site settings).
* **When:** When an administrator loads or refreshes the PageSpeed widget on the Meyvora Speed dashboard.
* **Purpose:** Fetch Core Web Vitals and performance scores for monitoring.
* **Service provider:** Google LLC
* **Terms of Service:** https://developers.google.com/terms
* **Privacy Policy:** https://policies.google.com/privacy

= Google Fonts (self-hosted download) =

* **What is sent:** Public Google Fonts CSS and font file URLs (for example `fonts.googleapis.com` and `fonts.gstatic.com`). No WordPress user or visitor personal data is transmitted.
* **When:** When **Self-Host Google Fonts** is enabled and a page loads a Google Fonts stylesheet, or when font files are downloaded to your server for local serving.
* **Purpose:** Download and cache font assets on your site to reduce third-party requests.
* **Service provider:** Google LLC
* **Terms of Service:** https://developers.google.com/terms
* **Privacy Policy:** https://policies.google.com/privacy

= Cloudflare API =

* **What is sent:** Your Cloudflare API token (for authentication), zone ID, and cache purge instructions (specific URLs or a full-zone purge when configured).
* **When:** When the Cloudflare integration is enabled and the plugin purges Cloudflare cache (for example after you publish content or use a purge tool).
* **Purpose:** Invalidate Cloudflare edge cache so visitors receive updated content.
* **Service provider:** Cloudflare, Inc.
* **Terms of Service:** https://www.cloudflare.com/website-terms/
* **Privacy Policy:** https://www.cloudflare.com/privacypolicy/

== Installation ==

1. Upload the plugin via Plugins → Add New → Upload Plugin, or copy the `meyvora-speed` folder to `wp-content/plugins/`.
2. Activate **Meyvora Speed** from the Plugins screen.
3. Open **Meyvora Speed** in the WordPress admin menu and enable the optimizations you need.

== Frequently Asked Questions ==

= Will this break my WooCommerce cart? =
No. Cart, checkout, account, and product pages are excluded from style optimizations where relevant. Cart fragments are only removed on pages where no mini-cart widget is active.

= Is it safe to enable everything? =
Modules marked safe suit most sites. Options that change how CSS/JS load, caching headers, XML-RPC, or cart fragments should be tested on staging first.

= Does it work without Elementor or WooCommerce? =
Yes. Integration modules do nothing if those plugins are inactive.

= Will it conflict with other caching plugins? =
The Cache-Control module skips when `WP_CACHE` is on. Use one full-page cache solution at a time to avoid duplicate caching. Meyvora Speed will not overwrite an existing `advanced-cache.php` drop-in that was not installed by this plugin.

= Does it slow down wp-admin? =
Frontend optimizations run on the public site. Admin assets load only on Meyvora Speed screens.

= What about WebP and image tools? =
WebP and compression need GD or Imagick with the right formats enabled. The Tools screen shows server capability.

== Changelog ==

= 1.0.0 =
* Initial release.
* Trademark-safe plugin title and External services readme section.
* Hardened advanced-cache drop-in installation: signature marker, foreign drop-in detection, safer WP_CACHE handling, and signature-based removal on deactivation/uninstall.
* Delay JavaScript: sequential script injection, lifecycle event re-dispatch, exclude list, and specific/all delay modes.
* First public release. Enable features gradually and test critical pages after changes.

== Upgrade Notice ==

= 1.0.0 =
First public release. After activation, open Meyvora Speed in the admin menu and enable optimizations one at a time. Test cart, checkout, and key pages on staging before enabling aggressive CSS/JS or cache options on production.

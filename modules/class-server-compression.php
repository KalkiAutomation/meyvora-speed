<?php
/**
 * Server-level GZIP/Brotli via .htaccess (Apache/LiteSpeed) or nginx snippet; PHP zlib fallback.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Server_Compression
 */
class Meyvora_Speed_Server_Compression implements Meyvora_Speed_Module_Interface {

	public const MARKER_BEGIN = '# BEGIN MeyvoraCompression';
	public const MARKER_END   = '# END MeyvoraCompression';

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	/**
	 * @param Meyvora_Speed_Options $options Options.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * @return void
	 */
	public function init(): void {
		if ( ! $this->options->is_enabled( 'server_compression' ) ) {
			return;
		}
		add_action( 'init', array( $this, 'enable_zlib_fallback' ), 1 );
		add_action( 'init', array( $this, 'maybe_configure_server' ), 25 );
	}

	/**
	 * @return void
	 */
	public function enable_zlib_fallback(): void {
		if ( ! $this->options->is_enabled( 'server_compression' ) ) {
			return;
		}
		if ( ini_get( 'zlib.output_compression' ) ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- PHP zlib fallback when server compression is unavailable.
		ini_set( 'zlib.output_compression', 'On' );
	}

	/**
	 * Detect server, apply .htaccess or store nginx / manual snippets.
	 *
	 * @return void
	 */
	public function maybe_configure_server(): void {
		if ( ! $this->options->is_enabled( 'server_compression' ) ) {
			return;
		}

		$family = self::get_server_family();

		if ( 'nginx' === $family ) {
			$this->persist_nginx_snippet_if_changed();
			delete_transient( 'meyvora_speed_htaccess_compress_notice' );
			return;
		}

		if ( in_array( $family, array( 'apache', 'litespeed' ), true ) ) {
			$path = ABSPATH . '.htaccess';
			if ( file_exists( $path ) && ! $this->path_is_writable( $path ) ) {
				$this->fail_htaccess_automation(
					__( '.htaccess is not writable. Add the rules manually (see Tools → Compression Status).', 'meyvora-speed' )
				);
				return;
			}
			if ( ! file_exists( $path ) && ! $this->path_is_writable( trailingslashit( ABSPATH ) ) ) {
				$this->fail_htaccess_automation(
					__( 'Cannot create .htaccess (directory not writable). Add rules manually in Tools.', 'meyvora-speed' )
				);
				return;
			}
			if ( $this->htaccess_has_meyvora_block() ) {
				delete_transient( 'meyvora_speed_htaccess_compress_notice' );
				return;
			}
			$this->apply_htaccess_rules();
		}
	}

	/**
	 * Store nginx config for Tools when the stack is nginx.
	 *
	 * @return void
	 */
	private function persist_nginx_snippet_if_changed(): void {
		$new = $this->get_nginx_snippet();
		$cur = (string) $this->options->get( 'server_compression_nginx_snippet', '' );
		if ( $new === $cur ) {
			return;
		}
		$all                                     = $this->options->get_all();
		$all['server_compression_nginx_snippet'] = $new;
		$this->options->update_all( $all );
	}

	/**
	 * @return bool Whether ABSPATH/.htaccess contains our marker block.
	 */
	private function htaccess_has_meyvora_block(): bool {
		$path = ABSPATH . '.htaccess';
		if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$c = file_get_contents( $path );
		return is_string( $c ) && str_contains( $c, self::MARKER_BEGIN );
	}

	/**
	 * Set admin notice + manual .htaccess block in options.
	 *
	 * @param string $message Notice text.
	 * @return void
	 */
	private function fail_htaccess_automation( string $message ): void {
		set_transient(
			'meyvora_speed_htaccess_compress_notice',
			array(
				'type'    => 'error',
				'message' => $message,
			),
			HOUR_IN_SECONDS
		);
		$all                                       = $this->options->get_all();
		$all['server_compression_manual_htaccess'] = $this->get_htaccess_marked_block();
		$this->options->update_all( $all );
	}

	/**
	 * Inner rules (between markers, without markers).
	 *
	 * @return string
	 */
	private function get_htaccess_inner_block(): string {
		return <<<'HTA'
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript application/javascript application/json application/xml image/svg+xml
</IfModule>
<IfModule mod_brotli.c>
    AddOutputFilterByType BROTLI_COMPRESS text/html text/plain text/css text/javascript application/javascript application/json image/svg+xml
</IfModule>
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/webp "access plus 1 year"
    ExpiresByType text/css "access plus 1 month"
    ExpiresByType application/javascript "access plus 1 month"
    ExpiresByType application/x-font-woff2 "access plus 1 year"
</IfModule>

HTA;
	}

	/**
	 * Full marked block for .htaccess.
	 *
	 * @return string
	 */
	public function get_htaccess_marked_block(): string {
		return self::MARKER_BEGIN . "\n" . trim( $this->get_htaccess_inner_block() ) . "\n" . self::MARKER_END . "\n";
	}

	/**
	 * @return bool
	 */
	public function apply_htaccess_rules(): bool {
		global $wp_filesystem;

		$path = ABSPATH . '.htaccess';

		if ( file_exists( $path ) && ! $this->path_is_writable( $path ) ) {
			return false;
		}
		if ( ! file_exists( $path ) && ! $this->path_is_writable( trailingslashit( ABSPATH ) ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();

		if ( empty( $wp_filesystem ) ) {
			return false;
		}

		$backup = '';
		if ( $wp_filesystem->exists( $path ) ) {
			$backup = $wp_filesystem->get_contents( $path );
			if ( false === $backup ) {
				return false;
			}
		}

		$marked = $this->get_htaccess_marked_block();
		$new    = $this->strip_marked_block( is_string( $backup ) ? $backup : '' );
		$new    = rtrim( $new ) . ( '' !== $new ? "\n\n" : '' ) . $marked;

		if ( ! $wp_filesystem->put_contents( $path, $new, FS_CHMOD_FILE ) ) {
			$this->fail_htaccess_automation(
				__( 'Could not write .htaccess. Add the compression rules manually in Tools.', 'meyvora-speed' )
			);
			return false;
		}

		$test = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 15,
				'sslverify'   => true,
				'redirection' => 5,
			)
		);

		$code = wp_remote_retrieve_response_code( $test );
		if ( 200 !== (int) $code ) {
			$wp_filesystem->put_contents( $path, $backup, FS_CHMOD_FILE );
			$this->fail_htaccess_automation(
				sprintf(
					/* translators: %d: HTTP status code from home URL check */
					__( 'Homepage check returned HTTP %d after updating .htaccess. Changes were reverted. Add rules manually in Tools if needed.', 'meyvora-speed' ),
					(int) $code
				)
			);
			return false;
		}

		delete_transient( 'meyvora_speed_htaccess_compress_notice' );
		$all                                       = $this->options->get_all();
		$all['server_compression_manual_htaccess'] = '';
		$this->options->update_all( $all );

		return true;
	}

	/**
	 * @param string $content .htaccess body.
	 * @return string
	 */
	private function strip_marked_block( string $content ): string {
		$pattern = '/' . preg_quote( self::MARKER_BEGIN, '/' ) . '.*?' . preg_quote( self::MARKER_END, '/' ) . '\s*/s';

		return (string) preg_replace( $pattern, '', $content );
	}

	/**
	 * @return bool
	 */
	public function remove_htaccess_rules(): bool {
		global $wp_filesystem;

		$path = ABSPATH . '.htaccess';
		if ( ! file_exists( $path ) || ! $this->path_is_writable( $path ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();

		if ( empty( $wp_filesystem ) || ! $wp_filesystem->exists( $path ) ) {
			return false;
		}

		$content = $wp_filesystem->get_contents( $path );
		if ( false === $content ) {
			return false;
		}

		$new = trim( $this->strip_marked_block( $content ) );

		return (bool) $wp_filesystem->put_contents( $path, $new . ( '' !== $new ? "\n" : '' ), FS_CHMOD_FILE );
	}

	/**
	 * @return string
	 */
	public function get_nginx_snippet(): string {
		return <<<'NGX'
# Meyvora Speed — GZIP / Brotli / expires (paste inside http { } or server { } block)
gzip on;
gzip_vary on;
gzip_comp_level 5;
gzip_types text/plain text/css text/xml application/xml application/json application/javascript text/javascript image/svg+xml;

# ngx_brotli module (uncomment if installed)
# brotli on;
# brotli_comp_level 5;
# brotli_types text/plain text/css text/xml application/xml application/json application/javascript text/javascript image/svg+xml;

expires_modified off;
map $sent_http_content_type $meyvora_expires {
    default                    "";
    "~*image/jpeg"             "access plus 1 year";
    "~*image/png"              "access plus 1 year";
    "~*image/webp"             "access plus 1 year";
    "~*text/css"               "access plus 1 month";
    "~*application/javascript" "access plus 1 month";
    "~*font/woff2"             "access plus 1 year";
}
# Use: expires $meyvora_expires; inside location / { } if your nginx supports map+expires this way, or set expires per location.

location ~* \.(?:css|js|woff2?|ttf|eot)$ {
    expires 1M;
    add_header Cache-Control "public, immutable";
}

NGX;
	}

	/**
	 * apache|litespeed|nginx|iis|unknown
	 *
	 * @return string
	 */
	public static function get_server_family(): string {
		$sw = strtolower( Meyvora_Speed_Request::server( 'SERVER_SOFTWARE', '' ) );

		if ( str_contains( $sw, 'litespeed' ) ) {
			return 'litespeed';
		}
		if ( str_contains( $sw, 'apache' ) ) {
			return 'apache';
		}
		if ( str_contains( $sw, 'nginx' ) ) {
			return 'nginx';
		}
		if ( str_contains( $sw, 'microsoft-iis' ) || str_contains( $sw, 'iis' ) ) {
			return 'iis';
		}

		return 'unknown';
	}

	/**
	 * Human-readable SERVER_SOFTWARE.
	 *
	 * @return string
	 */
	public static function get_server_software_label(): string {
		if ( isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) && '' !== $_SERVER['SERVER_SOFTWARE'] ) {
			return sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) );
		}

		return __( 'Unknown', 'meyvora-speed' );
	}

	/**
	 * Test response compression headers.
	 *
	 * @return array{gzip: bool, brotli: bool, server: string, software: string}
	 */
	public static function detect_compression_support(): array {
		$url = home_url( '/' );

		$gzip   = false;
		$brotli = false;

		$r1 = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'sslverify'   => true,
				'redirection' => 3,
				'decompress'  => false,
				'headers'     => array(
					'Accept-Encoding' => 'gzip, deflate',
				),
			)
		);

		if ( ! is_wp_error( $r1 ) ) {
			$enc = wp_remote_retrieve_header( $r1, 'content-encoding' );
			if ( is_array( $enc ) ) {
				$enc = implode( ', ', $enc );
			} elseif ( ! is_string( $enc ) ) {
				$enc = '';
			}
			if ( '' !== $enc ) {
				$gzip = (bool) preg_match( '/\bgzip\b/i', $enc );
			}
		}

		$r2 = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'sslverify'   => true,
				'redirection' => 3,
				'decompress'  => false,
				'headers'     => array(
					'Accept-Encoding' => 'br',
				),
			)
		);

		if ( ! is_wp_error( $r2 ) ) {
			$enc = wp_remote_retrieve_header( $r2, 'content-encoding' );
			if ( is_array( $enc ) ) {
				$enc = implode( ', ', $enc );
			} elseif ( ! is_string( $enc ) ) {
				$enc = '';
			}
			if ( '' !== $enc ) {
				$brotli = (bool) preg_match( '/\bbr\b/i', $enc );
			}
		}

		return array(
			'gzip'     => $gzip,
			'brotli'   => $brotli,
			'server'   => self::get_server_family(),
			'software' => self::get_server_software_label(),
		);
	}

	/**
	 * Whether a filesystem path is writable via WP_Filesystem.
	 *
	 * @param string $path File or directory path.
	 * @return bool
	 */
	private function path_is_writable( string $path ): bool {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( $wp_filesystem->exists( $path ) ) {
			return $wp_filesystem->is_writable( $path );
		}
		$parent = wp_normalize_path( dirname( $path ) );
		return $wp_filesystem->is_writable( $parent );
	}
}

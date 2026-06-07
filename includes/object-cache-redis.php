<?php
/**
 * Meyvora Speed Object Cache — Redis drop-in template.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Meyvora Speed Object Cache — Redis
// Meyvora Speed Object Cache

/**
 * WP_Object_Cache (Redis) — loaded into object-cache-redis.php before procedural API.
 */

#[AllowDynamicProperties]
class WP_Object_Cache {

	public $cache_hits   = 0;
	public $cache_misses = 0;

	/** @var array<string, array<string, mixed>> */
	private $cache = array();

	/** @var array<string, bool> */
	protected $global_groups = array();

	/** @var array<string, bool> */
	protected $non_persistent_groups = array();

	private string $blog_prefix = '';

	private bool $multisite = false;

	/** @var \Redis|\Predis\Client|null */
	private $redis = null;

	private bool $redis_ok = false;

	private string $redis_prefix = 'meyvora:';

	public function __construct() {
		$this->multisite   = function_exists( 'is_multisite' ) && is_multisite();
		$this->blog_prefix = $this->multisite ? (string) get_current_blog_id() . ':' : '';
		$this->redis_prefix = defined( 'WP_REDIS_PREFIX' ) ? (string) WP_REDIS_PREFIX : 'meyvora:';
		$this->maybe_connect_redis();
	}

	/**
	 * @return void
	 */
	private function maybe_connect_redis(): void {
		$host = defined( 'WP_REDIS_HOST' ) ? (string) WP_REDIS_HOST : '127.0.0.1';
		$port = defined( 'WP_REDIS_PORT' ) ? (int) WP_REDIS_PORT : 6379;
		$timeout = defined( 'WP_REDIS_TIMEOUT' ) ? (float) WP_REDIS_TIMEOUT : 1.0;
		$db   = defined( 'WP_REDIS_DATABASE' ) ? (int) WP_REDIS_DATABASE : 0;
		$pass = defined( 'WP_REDIS_PASSWORD' ) ? WP_REDIS_PASSWORD : '';

		try {
			if ( class_exists( '\Redis', false ) ) {
				$r = new \Redis();
				if ( @$r->connect( $host, $port, $timeout ) ) {
					if ( '' !== (string) $pass && null !== $pass ) {
						@$r->auth( (string) $pass );
					}
					@$r->select( $db );
					$this->redis    = $r;
					$this->redis_ok = true;
				}
			} elseif ( class_exists( '\Predis\Client', true ) ) {
				$params = array(
					'scheme'  => 'tcp',
					'host'    => $host,
					'port'    => $port,
					'timeout' => $timeout,
				);
				if ( '' !== (string) $pass && null !== $pass ) {
					$params['password'] = (string) $pass;
				}
				$client = new \Predis\Client( $params );
				$client->ping();
				$client->select( $db );
				$this->redis    = $client;
				$this->redis_ok = true;
			}
		} catch ( \Throwable $e ) {
			$this->redis    = null;
			$this->redis_ok = false;
		}
	}

	/**
	 * @param string $group Group.
	 * @param string $key   Internal cache key (after blog prefix).
	 * @return string
	 */
	private function redis_key( string $group, string $key ): string {
		$bid = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;

		return $this->redis_prefix . $bid . ':' . $group . ':' . $key;
	}

	/**
	 * @param string $group Group.
	 * @return bool
	 */
	private function is_persistent( string $group ): bool {
		return $this->redis_ok && empty( $this->non_persistent_groups[ $group ] );
	}

	/**
	 * @param int|string $key Cache key.
	 * @return bool
	 */
	protected function is_valid_key( $key ): bool {
		if ( is_int( $key ) ) {
			return true;
		}
		return is_string( $key ) && trim( $key ) !== '';
	}

	/**
	 * @param int|string $key   Key.
	 * @param string     $group Group.
	 * @return bool
	 */
	protected function _exists( $key, $group ): bool {
		return isset( $this->cache[ $group ][ $key ] ) || array_key_exists( $key, $this->cache[ $group ] ?? array() );
	}

	/**
	 * @param string|string[] $groups Groups.
	 * @return void
	 */
	public function add_global_groups( $groups ): void {
		$groups = (array) $groups;
		foreach ( $groups as $g ) {
			$this->global_groups[ $g ] = true;
		}
	}

	/**
	 * @param string|string[] $groups Groups.
	 * @return void
	 */
	public function add_non_persistent_groups( $groups ): void {
		$groups = (array) $groups;
		foreach ( $groups as $g ) {
			$this->non_persistent_groups[ $g ] = true;
		}
	}

	/**
	 * @param int|string $key    Key.
	 * @param mixed      $data   Data.
	 * @param string     $group  Group.
	 * @param int        $expire Expire seconds.
	 * @return bool
	 */
	public function add( $key, $data, $group = 'default', $expire = 0 ) {
		if ( function_exists( 'wp_suspend_cache_addition' ) && wp_suspend_cache_addition() ) {
			return false;
		}
		if ( ! $this->is_valid_key( $key ) ) {
			return false;
		}
		if ( '' === $group ) {
			$group = 'default';
		}
		$id = $key;
		if ( $this->multisite && ! isset( $this->global_groups[ $group ] ) ) {
			$id = $this->blog_prefix . $key;
		}
		if ( $this->_exists( $id, $group ) ) {
			return false;
		}

		return $this->set( $key, $data, $group, (int) $expire );
	}

	/**
	 * @param array<string, mixed> $data   Data.
	 * @param string               $group  Group.
	 * @param int                  $expire Expire.
	 * @return array<string, bool>
	 */
	public function add_multiple( array $data, $group = '', $expire = 0 ) {
		$out = array();
		foreach ( $data as $key => $value ) {
			$out[ $key ] = $this->add( $key, $value, $group, (int) $expire );
		}
		return $out;
	}

	/**
	 * @param int|string $key    Key.
	 * @param mixed      $data   Data.
	 * @param string     $group  Group.
	 * @param int        $expire Expire.
	 * @return bool
	 */
	public function replace( $key, $data, $group = 'default', $expire = 0 ) {
		if ( ! $this->is_valid_key( $key ) ) {
			return false;
		}
		if ( '' === $group ) {
			$group = 'default';
		}
		$id = $key;
		if ( $this->multisite && ! isset( $this->global_groups[ $group ] ) ) {
			$id = $this->blog_prefix . $key;
		}
		if ( ! $this->_exists( $id, $group ) ) {
			return false;
		}

		return $this->set( $key, $data, $group, (int) $expire );
	}

	/**
	 * @param int|string $key    Key.
	 * @param mixed      $data   Data.
	 * @param string     $group  Group.
	 * @param int        $expire Expire.
	 * @return bool
	 */
	public function set( $key, $data, $group = 'default', $expire = 0 ) {
		if ( ! $this->is_valid_key( $key ) ) {
			return false;
		}
		if ( '' === $group ) {
			$group = 'default';
		}
		$id = $key;
		if ( $this->multisite && ! isset( $this->global_groups[ $group ] ) ) {
			$id = $this->blog_prefix . $key;
		}
		if ( is_object( $data ) ) {
			$data = clone $data;
		}
		if ( ! isset( $this->cache[ $group ] ) ) {
			$this->cache[ $group ] = array();
		}
		$this->cache[ $group ][ $id ] = $data;

		if ( $this->is_persistent( $group ) && $this->redis ) {
			$rkey = $this->redis_key( $group, (string) $id );
			$payload = serialize( $data );
			$ttl = (int) $expire;
				try {
				if ( $this->redis instanceof \Redis ) {
					if ( $ttl > 0 ) {
						$this->redis->setex( $rkey, $ttl, $payload );
					} else {
						$this->redis->set( $rkey, $payload );
					}
				} else {
					if ( $ttl > 0 && method_exists( $this->redis, 'setex' ) ) {
						$this->redis->setex( $rkey, $ttl, $payload );
					} else {
						$this->redis->set( $rkey, $payload );
					}
				}
			} catch ( \Throwable $e ) {
				// Silent fallback.
			}
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $data   Data.
	 * @param string               $group  Group.
	 * @param int                  $expire Expire.
	 * @return array<string, bool>
	 */
	public function set_multiple( array $data, $group = '', $expire = 0 ) {
		$out = array();
		foreach ( $data as $key => $value ) {
			$out[ $key ] = $this->set( $key, $value, $group, (int) $expire );
		}
		return $out;
	}

	/**
	 * @param int|string           $key    Key.
	 * @param string               $group  Group.
	 * @param bool                 $force  Force.
	 * @param bool|null            $found  Found.
	 * @return mixed|false
	 */
	public function get( $key, $group = 'default', $force = false, &$found = null ) {
		if ( ! $this->is_valid_key( $key ) ) {
			$found = false;
			return false;
		}
		if ( '' === $group ) {
			$group = 'default';
		}
		$id = $key;
		if ( $this->multisite && ! isset( $this->global_groups[ $group ] ) ) {
			$id = $this->blog_prefix . $key;
		}

		if ( ! $force && $this->_exists( $id, $group ) ) {
			$this->cache_hits++;
			$found = true;
			return $this->cache[ $group ][ $id ];
		}

		if ( $this->is_persistent( $group ) && $this->redis && ( $force || ! $this->_exists( $id, $group ) ) ) {
			$rkey = $this->redis_key( $group, (string) $id );
			try {
				$raw = $this->redis instanceof \Redis ? $this->redis->get( $rkey ) : $this->redis->get( $rkey );
				if ( false !== $raw && null !== $raw ) {
					$val = is_string( $raw ) && function_exists( 'is_serialized' ) && is_serialized( $raw )
						? unserialize( $raw, array( 'allowed_classes' => true ) )
						: $raw;
					if ( ! isset( $this->cache[ $group ] ) ) {
						$this->cache[ $group ] = array();
					}
					$this->cache[ $group ][ $id ] = $val;
					$this->cache_hits++;
					$found = true;
					return $val;
				}
			} catch ( \Throwable $e ) {
				// Fall through.
			}
		}

		$this->cache_misses++;
		$found = false;
		return false;
	}

	/**
	 * @param string[] $keys   Keys.
	 * @param string   $group  Group.
	 * @param bool     $force  Force.
	 * @return array<string, mixed>
	 */
	public function get_multiple( $keys, $group = 'default', $force = false ) {
		$out = array();
		foreach ( $keys as $key ) {
			$found         = false;
			$out[ $key ] = $this->get( $key, $group, $force, $found );
		}
		return $out;
	}

	/**
	 * @param int|string $key   Key.
	 * @param string     $group Group.
	 * @param mixed      $deprecated Deprecated.
	 * @return bool
	 */
	public function delete( $key, $group = 'default', $deprecated = false ) {
		if ( ! $this->is_valid_key( $key ) ) {
			return false;
		}
		if ( '' === $group ) {
			$group = 'default';
		}
		$id = $key;
		if ( $this->multisite && ! isset( $this->global_groups[ $group ] ) ) {
			$id = $this->blog_prefix . $key;
		}
		unset( $this->cache[ $group ][ $id ] );

		if ( $this->is_persistent( $group ) && $this->redis ) {
			$rkey = $this->redis_key( $group, (string) $id );
			try {
				if ( $this->redis instanceof \Redis ) {
					$this->redis->del( $rkey );
				} else {
					$this->redis->del( array( $rkey ) );
				}
			} catch ( \Throwable $e ) {
				// Silent.
			}
		}

		return true;
	}

	/**
	 * @param string[] $keys  Keys.
	 * @param string   $group Group.
	 * @return array<string, bool>
	 */
	public function delete_multiple( array $keys, $group = '' ) {
		$out = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = $this->delete( $key, $group );
		}
		return $out;
	}

	/**
	 * @param int|string $key    Key.
	 * @param int        $offset Offset.
	 * @param string     $group  Group.
	 * @return int|false
	 */
	public function incr( $key, $offset = 1, $group = 'default' ) {
		$found = false;
		$val   = $this->get( $key, $group, true, $found );
		if ( ! $found ) {
			return false;
		}
		$new = (int) $val + (int) $offset;
		$this->set( $key, $new, $group, 0 );
		return $new;
	}

	/**
	 * @param int|string $key    Key.
	 * @param int        $offset Offset.
	 * @param string     $group  Group.
	 * @return int|false
	 */
	public function decr( $key, $offset = 1, $group = 'default' ) {
		$found = false;
		$val   = $this->get( $key, $group, true, $found );
		if ( ! $found ) {
			return false;
		}
		$new = (int) $val - (int) $offset;
		if ( $new < 0 ) {
			$new = 0;
		}
		$this->set( $key, $new, $group, 0 );
		return $new;
	}

	/**
	 * @return true
	 */
	public function flush() {
		$this->cache = array();
		if ( $this->redis_ok && $this->redis instanceof \Redis ) {
			try {
				$this->redis->flushDB();
			} catch ( \Throwable $e ) {
				// Silent.
			}
		} elseif ( $this->redis_ok && $this->redis && method_exists( $this->redis, 'flushdb' ) ) {
			try {
				$this->redis->flushdb();
			} catch ( \Throwable $e ) {
				// Silent.
			}
		}

		return true;
	}

	/**
	 * @param string $group Group.
	 * @return bool
	 */
	public function flush_group( $group ) {
		if ( '' === $group ) {
			$group = 'default';
		}
		unset( $this->cache[ $group ] );
		if ( ! $this->is_persistent( $group ) || ! $this->redis ) {
			return true;
		}
		$bid = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
		$pat = $this->redis_prefix . $bid . ':' . $group . ':*';
		try {
			if ( $this->redis instanceof \Redis ) {
				$it = null;
				do {
					$keys = $this->redis->scan( $it, $pat, 200 );
					if ( $keys ) {
						foreach ( $keys as $k ) {
							$this->redis->del( $k );
						}
					}
				} while ( $it > 0 );
			} elseif ( method_exists( $this->redis, 'keys' ) ) {
				$keys = $this->redis->keys( $pat );
				if ( is_array( $keys ) && $keys ) {
					$this->redis->del( $keys );
				}
			}
		} catch ( \Throwable $e ) {
			return false;
		}

		return true;
	}

	/**
	 * @param int $blog_id Blog ID.
	 * @return void
	 */
	public function switch_to_blog( $blog_id ) {
		$blog_id           = (int) $blog_id;
		$this->blog_prefix = $this->multisite ? $blog_id . ':' : '';
	}

	/**
	 * @return void
	 */
	public function reset() {
		if ( function_exists( '_deprecated_function' ) ) {
			_deprecated_function( __FUNCTION__, '3.5.0', 'wp_cache_switch_to_blog()' );
		}
		foreach ( array_keys( $this->cache ) as $group ) {
			if ( ! isset( $this->global_groups[ $group ] ) ) {
				unset( $this->cache[ $group ] );
			}
		}
	}

	/**
	 * @return void
	 */
	public function stats() {
		echo '<p>Redis object cache (Meyvora Speed)</p>';
	}

	/**
	 * @return int
	 */
	public function meyvora_object_count(): int {
		$n = 0;
		foreach ( $this->cache as $g ) {
			$n += count( $g );
		}
		return $n;
	}
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- WordPress object-cache drop-in procedural API.

function wp_cache_init() {
	$GLOBALS['wp_object_cache'] = new WP_Object_Cache();
}

/**
 * Adds data to the cache, if the cache key doesn't already exist.
 *
 * @since 2.0.0
 *
 * @see WP_Object_Cache::add()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key    The cache key to use for retrieval later.
 * @param mixed      $data   The data to add to the cache.
 * @param string     $group  Optional. The group to add the cache to. Enables the same key
 *                           to be used across groups. Default empty.
 * @param int        $expire Optional. When the cache data should expire, in seconds.
 *                           Default 0 (no expiration).
 * @return bool True on success, false if cache key and group already exist.
 */
function wp_cache_add( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;

	return $wp_object_cache->add( $key, $data, $group, (int) $expire );
}

/**
 * Adds multiple values to the cache in one call.
 *
 * @since 6.0.0
 *
 * @see WP_Object_Cache::add_multiple()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param array  $data   Array of keys and values to be set.
 * @param string $group  Optional. Where the cache contents are grouped. Default empty.
 * @param int    $expire Optional. When to expire the cache contents, in seconds.
 *                       Default 0 (no expiration).
 * @return bool[] Array of return values, grouped by key. Each value is either
 *                true on success, or false if cache key and group already exist.
 */
function wp_cache_add_multiple( array $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;

	return $wp_object_cache->add_multiple( $data, $group, $expire );
}

/**
 * Replaces the contents of the cache with new data.
 *
 * @since 2.0.0
 *
 * @see WP_Object_Cache::replace()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key    The key for the cache data that should be replaced.
 * @param mixed      $data   The new data to store in the cache.
 * @param string     $group  Optional. The group for the cache data that should be replaced.
 *                           Default empty.
 * @param int        $expire Optional. When to expire the cache contents, in seconds.
 *                           Default 0 (no expiration).
 * @return bool True if contents were replaced, false if original value does not exist.
 */
function wp_cache_replace( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;

	return $wp_object_cache->replace( $key, $data, $group, (int) $expire );
}

/**
 * Saves the data to the cache.
 *
 * Differs from wp_cache_add() and wp_cache_replace() in that it will always write data.
 *
 * @since 2.0.0
 *
 * @see WP_Object_Cache::set()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key    The cache key to use for retrieval later.
 * @param mixed      $data   The contents to store in the cache.
 * @param string     $group  Optional. Where to group the cache contents. Enables the same key
 *                           to be used across groups. Default empty.
 * @param int        $expire Optional. When to expire the cache contents, in seconds.
 *                           Default 0 (no expiration).
 * @return bool True on success, false on failure.
 */
function wp_cache_set( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;

	return $wp_object_cache->set( $key, $data, $group, (int) $expire );
}

/**
 * Sets multiple values to the cache in one call.
 *
 * @since 6.0.0
 *
 * @see WP_Object_Cache::set_multiple()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param array  $data   Array of keys and values to be set.
 * @param string $group  Optional. Where the cache contents are grouped. Default empty.
 * @param int    $expire Optional. When to expire the cache contents, in seconds.
 *                       Default 0 (no expiration).
 * @return bool[] Array of return values, grouped by key. Each value is either
 *                true on success, or false on failure.
 */
function wp_cache_set_multiple( array $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;

	return $wp_object_cache->set_multiple( $data, $group, $expire );
}

/**
 * Retrieves the cache contents from the cache by key and group.
 *
 * @since 2.0.0
 *
 * @see WP_Object_Cache::get()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key   The key under which the cache contents are stored.
 * @param string     $group Optional. Where the cache contents are grouped. Default empty.
 * @param bool       $force Optional. Whether to force an update of the local cache
 *                          from the persistent cache. Default false.
 * @param bool       $found Optional. Whether the key was found in the cache (passed by reference).
 *                          Disambiguates a return of false, a storable value. Default null.
 * @return mixed|false The cache contents on success, false on failure to retrieve contents.
 */
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	global $wp_object_cache;

	return $wp_object_cache->get( $key, $group, $force, $found );
}

/**
 * Retrieves multiple values from the cache in one call.
 *
 * @since 5.5.0
 *
 * @see WP_Object_Cache::get_multiple()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param array  $keys  Array of keys under which the cache contents are stored.
 * @param string $group Optional. Where the cache contents are grouped. Default empty.
 * @param bool   $force Optional. Whether to force an update of the local cache
 *                      from the persistent cache. Default false.
 * @return array Array of return values, grouped by key. Each value is either
 *               the cache contents on success, or false on failure.
 */
function wp_cache_get_multiple( $keys, $group = '', $force = false ) {
	global $wp_object_cache;

	return $wp_object_cache->get_multiple( $keys, $group, $force );
}

/**
 * Removes the cache contents matching key and group.
 *
 * @since 2.0.0
 *
 * @see WP_Object_Cache::delete()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key   What the contents in the cache are called.
 * @param string     $group Optional. Where the cache contents are grouped. Default empty.
 * @return bool True on successful removal, false on failure.
 */
function wp_cache_delete( $key, $group = '' ) {
	global $wp_object_cache;

	return $wp_object_cache->delete( $key, $group );
}

/**
 * Deletes multiple values from the cache in one call.
 *
 * @since 6.0.0
 *
 * @see WP_Object_Cache::delete_multiple()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param array  $keys  Array of keys under which the cache to deleted.
 * @param string $group Optional. Where the cache contents are grouped. Default empty.
 * @return bool[] Array of return values, grouped by key. Each value is either
 *                true on success, or false if the contents were not deleted.
 */
function wp_cache_delete_multiple( array $keys, $group = '' ) {
	global $wp_object_cache;

	return $wp_object_cache->delete_multiple( $keys, $group );
}

/**
 * Increments numeric cache item's value.
 *
 * @since 3.3.0
 *
 * @see WP_Object_Cache::incr()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key    The key for the cache contents that should be incremented.
 * @param int        $offset Optional. The amount by which to increment the item's value.
 *                           Default 1.
 * @param string     $group  Optional. The group the key is in. Default empty.
 * @return int|false The item's new value on success, false on failure.
 */
function wp_cache_incr( $key, $offset = 1, $group = '' ) {
	global $wp_object_cache;

	return $wp_object_cache->incr( $key, $offset, $group );
}

/**
 * Decrements numeric cache item's value.
 *
 * @since 3.3.0
 *
 * @see WP_Object_Cache::decr()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int|string $key    The cache key to decrement.
 * @param int        $offset Optional. The amount by which to decrement the item's value.
 *                           Default 1.
 * @param string     $group  Optional. The group the key is in. Default empty.
 * @return int|false The item's new value on success, false on failure.
 */
function wp_cache_decr( $key, $offset = 1, $group = '' ) {
	global $wp_object_cache;

	return $wp_object_cache->decr( $key, $offset, $group );
}

/**
 * Removes all cache items.
 *
 * @since 2.0.0
 *
 * @see WP_Object_Cache::flush()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @return bool True on success, false on failure.
 */
function wp_cache_flush() {
	global $wp_object_cache;

	return $wp_object_cache->flush();
}

/**
 * Removes all cache items from the in-memory runtime cache.
 *
 * @since 6.0.0
 *
 * @see WP_Object_Cache::flush()
 *
 * @return bool True on success, false on failure.
 */
function wp_cache_flush_runtime() {
	return wp_cache_flush();
}

/**
 * Removes all cache items in a group, if the object cache implementation supports it.
 *
 * Before calling this function, always check for group flushing support using the
 * `wp_cache_supports( 'flush_group' )` function.
 *
 * @since 6.1.0
 *
 * @see WP_Object_Cache::flush_group()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param string $group Name of group to remove from cache.
 * @return bool True if group was flushed, false otherwise.
 */
function wp_cache_flush_group( $group ) {
	global $wp_object_cache;

	return $wp_object_cache->flush_group( $group );
}

/**
 * Determines whether the object cache implementation supports a particular feature.
 *
 * @since 6.1.0
 *
 * @param string $feature Name of the feature to check for. Possible values include:
 *                        'add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple',
 *                        'flush_runtime', 'flush_group'.
 * @return bool True if the feature is supported, false otherwise.
 */
function wp_cache_supports( $feature ) {
	switch ( $feature ) {
		case 'add_multiple':
		case 'set_multiple':
		case 'get_multiple':
		case 'delete_multiple':
		case 'flush_runtime':
		case 'flush_group':
			return true;

		default:
			return false;
	}
}

/**
 * Closes the cache.
 *
 * This function has ceased to do anything since WordPress 2.5. The
 * functionality was removed along with the rest of the persistent cache.
 *
 * This does not mean that plugins can't implement this function when they need
 * to make sure that the cache is cleaned up after WordPress no longer needs it.
 *
 * @since 2.0.0
 *
 * @return true Always returns true.
 */
function wp_cache_close() {
	return true;
}

/**
 * Adds a group or set of groups to the list of global groups.
 *
 * @since 2.6.0
 *
 * @see WP_Object_Cache::add_global_groups()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param string|string[] $groups A group or an array of groups to add.
 */
function wp_cache_add_global_groups( $groups ) {
	global $wp_object_cache;

	$wp_object_cache->add_global_groups( $groups );
}

/**
 * Adds a group or set of groups to the list of non-persistent groups.
 *
 * @since 2.6.0
 *
 * @param string|string[] $groups A group or an array of groups to add.
 */
function wp_cache_add_non_persistent_groups( $groups ) {
	global $wp_object_cache;

	if ( is_object( $wp_object_cache ) && method_exists( $wp_object_cache, 'add_non_persistent_groups' ) ) {
		$wp_object_cache->add_non_persistent_groups( $groups );
	}
}

/**
 * Switches the internal blog ID.
 *
 * This changes the blog id used to create keys in blog specific groups.
 *
 * @since 3.5.0
 *
 * @see WP_Object_Cache::switch_to_blog()
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 *
 * @param int $blog_id Site ID.
 */
function wp_cache_switch_to_blog( $blog_id ) {
	global $wp_object_cache;

	$wp_object_cache->switch_to_blog( $blog_id );
}

/**
 * Resets internal cache keys and structures.
 *
 * If the cache back end uses global blog or site IDs as part of its cache keys,
 * this function instructs the back end to reset those keys and perform any cleanup
 * since blog or site IDs have changed since cache init.
 *
 * This function is deprecated. Use wp_cache_switch_to_blog() instead of this
 * function when preparing the cache for a blog switch. For clearing the cache
 * during unit tests, consider using wp_cache_init(). wp_cache_init() is not
 * recommended outside of unit tests as the performance penalty for using it is high.
 *
 * @since 3.0.0
 * @deprecated 3.5.0 Use wp_cache_switch_to_blog()
 * @see WP_Object_Cache::reset()
 *
 * @global WP_Object_Cache $wp_object_cache Object cache global instance.
 */
function wp_cache_reset() {
	_deprecated_function( __FUNCTION__, '3.5.0', 'wp_cache_switch_to_blog()' );

	global $wp_object_cache;

	$wp_object_cache->reset();
}

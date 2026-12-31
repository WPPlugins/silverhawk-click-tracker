<?php
/**
 * Front-end tracking script and the endpoint that records events.
 *
 * Privacy: nothing is stored on the visitor's device except (optionally) the
 * landing source for the current tab, and a click waiting to be sent, in
 * sessionStorage. No cookies, IP addresses, user agents or user IDs are stored,
 * and nothing is sent to any third party. See client_key() for how the
 * per-minute limit works without storing an address.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_Tracker {

	/**
	 * Most events recorded per minute from one connection. Clicks and page views
	 * are limited separately so a burst of one can't block the other.
	 */
	const MAX_CLICKS_PER_MINUTE = 60;
	const MAX_VIEWS_PER_MINUTE  = 120;

	/**
	 * How long a token works, in seconds.
	 */
	const TOKEN_TTL = 7200;

	/**
	 * Largest request accepted, in bytes. Real events are well under 1 KB.
	 */
	const MAX_BYTES = 4096;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_filter( 'wp_inline_script_attributes', array( __CLASS__, 'inline_attributes' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'wp_ajax_shctr_event', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_shctr_event', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_shctr_token', array( __CLASS__, 'ajax_token' ) );
		add_action( 'wp_ajax_nopriv_shctr_token', array( __CLASS__, 'ajax_token' ) );
	}

	public static function enqueue() {
		$s = SHCTR_Settings::get();
		wp_enqueue_script( 'shctr-tracker', SHCTR_URL . 'assets/js/tracker.js', array(), SHCTR_VERSION, true );
		$rules = array();
		foreach ( (array) $s['rules'] as $rule ) {
			$rules[] = array(
				'l' => $rule['label'],
				's' => $rule['selector'],
			);
		}
		// Printed as JSON, not with wp_localize_script(), which turns 0 into the text "0". JavaScript reads that as true.
		$config = array(
			'endpoint' => $s['endpoint'],
			'rest'     => esc_url_raw( rest_url( 'shctr/v1/event' ) ),
			'token'    => esc_url_raw( rest_url( 'shctr/v1/token' ) ),
			'ajax'     => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'tel'      => (int) $s['track_tel'],
			'mailto'   => (int) $s['track_mailto'],
			'sms'      => (int) $s['track_sms'],
			'outbound' => (int) $s['track_outbound'],
			'pv'       => (int) $s['track_pageviews'],
			'xli'      => (int) $s['exclude_logged_in'],
			'src'      => (int) $s['remember_source'],
			'rules'    => $rules,
		);
		wp_add_inline_script( 'shctr-tracker', 'window.shctrConfig = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Keep caching/optimization plugins (LiteSpeed, WP Rocket, Cloudflare
	 * Rocket Loader) from delaying the tracker until the first tap, which
	 * would miss that tap.
	 */
	public static function script_tag( $tag, $handle ) {
		if ( 'shctr-tracker' === $handle && false === strpos( $tag, 'data-no-optimize' ) ) {
			$tag = str_replace( '<script ', '<script data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket ', $tag );
		}
		return $tag;
	}

	public static function inline_attributes( $attributes ) {
		if ( isset( $attributes['id'] ) && 0 === strpos( $attributes['id'], 'shctr-tracker-js' ) ) {
			$attributes['data-no-optimize'] = '1';
			$attributes['data-no-defer']    = '1';
			$attributes['data-cfasync']     = 'false';
			$attributes['nowprocket']       = true;
		}
		return $attributes;
	}

	public static function register_route() {
		register_rest_route(
			'shctr/v1',
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest' ),
				// Public on purpose: visitors are not logged in. It only adds to an anonymous
				// count and returns nothing. record() requires a valid signed token and
				// applies a limit per connection.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'shctr/v1',
			'/token',
			array(
				// POST so page caches never store the answer.
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_token' ),
				// Public on purpose: visitors are not logged in. It saves nothing and only
				// returns a short-lived signed token.
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function rest_token() {
		if ( ! self::looks_same_site() ) {
			return new WP_REST_Response( null, 403 );
		}
		$response = new WP_REST_Response( array( 'token' => self::create_token() ), 200 );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	public static function ajax_token() {
		if ( ! self::looks_same_site() ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		nocache_headers();
		wp_send_json( array( 'token' => self::create_token() ) );
	}

	public static function rest( WP_REST_Request $request ) {
		self::record( self::decode( $request->get_body() ) );
		return new WP_REST_Response( null, 204 );
	}

	public static function ajax() {
		// Public, anonymous counter. record() checks the signed token (used instead of a nonce, see create_token()) and sanitizes every field.
		$raw = isset( $_POST['data'] ) && is_string( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		self::record( self::decode( $raw ) );
		wp_die( '', '', array( 'response' => 204 ) );
	}

	/**
	 * Turn the request body into an array of plain values.
	 */
	private static function decode( $raw ) {
		$raw = (string) $raw;
		if ( '' === $raw || strlen( $raw ) > self::MAX_BYTES ) {
			return array();
		}
		$data = json_decode( $raw, true, 3 );
		return is_array( $data ) ? array_filter( $data, 'is_scalar' ) : array();
	}

	/**
	 * Create a signed, short-lived token. Every event must carry one.
	 *
	 * The signature uses this site's secret salt, so a token can't be made up.
	 * A WordPress nonce isn't used because every logged-out visitor would share
	 * it, and page caches would keep serving it after it expired. The tracker
	 * asks for a token when it needs one, so cached pages keep working.
	 */
	public static function create_token() {
		$body = ( time() + self::TOKEN_TTL ) . '.' . wp_generate_password( 16, false );
		return $body . '.' . self::sign( $body );
	}

	private static function sign( $body ) {
		return hash_hmac( 'sha256', 'shctr|' . get_current_blog_id() . '|' . $body, wp_salt( 'nonce' ) );
	}

	/**
	 * Was this token issued by this site, and is it still valid?
	 */
	public static function verify_token( $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{10})\.[A-Za-z0-9]{16}\.[a-f0-9]{64}$/', $token, $m ) ) {
			return false;
		}
		$dot = strrpos( $token, '.' );
		if ( ! hash_equals( self::sign( substr( $token, 0, $dot ) ), substr( $token, $dot + 1 ) ) ) {
			return false;
		}
		return (int) $m[1] >= time() && (int) $m[1] <= time() + self::TOKEN_TTL;
	}

	/**
	 * Quick filter for other websites and obvious bots.
	 *
	 * This is not the security check. Browsers set these headers honestly, so it
	 * stops other websites from using a visitor's browser to send events, but
	 * other software can fake them. verify_token() and within_limit() cover that.
	 */
	private static function looks_same_site() {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$from = '';
		if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
			$from = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ), PHP_URL_HOST );
		} elseif ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$from = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST );
		}
		$strip = function ( $h ) {
			return preg_replace( '/^www\./i', '', strtolower( (string) $h ) );
		};
		if ( '' === (string) $from || $strip( $from ) !== $strip( $home ) ) {
			return false;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		return '' !== $ua && ! preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview|monitor|uptime/', $ua );
	}

	/**
	 * Anonymous key for the connection sending the request, used only for the
	 * per-minute limit. The IP address is turned into a salted one-way code that
	 * changes daily. The address itself is never stored, and the code is never
	 * saved with an event.
	 */
	private static function client_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the visitor's IP address used for the per-minute limit.
		 *
		 * Forwarded headers are ignored by default because visitors can fake them.
		 * If the site is behind a proxy that hides the real address, return the
		 * address from the header that proxy sets.
		 *
		 * @param string $ip IP address.
		 */
		$ip = (string) apply_filters( 'shctr_client_ip', $ip );
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			// One IPv6 connection owns a whole /64 block, so count the block as one visitor.
			$packed = inet_pton( $ip );
			if ( false !== $packed && 0 !== strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
				$ip = bin2hex( substr( $packed, 0, 8 ) );
			}
		}
		return substr( hash_hmac( 'sha256', $ip . '|' . gmdate( 'Ymd' ), wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Per-minute limit for each connection. There is no shared site-wide limit,
	 * so one sender reaching theirs doesn't stop anyone else from being counted.
	 */
	private static function within_limit( $type ) {
		$max = 'pageview' === $type ? self::MAX_VIEWS_PER_MINUTE : self::MAX_CLICKS_PER_MINUTE;
		/**
		 * Filter the most events recorded per minute from one connection.
		 *
		 * @param int    $max  Limit.
		 * @param string $type click or pageview.
		 */
		$max   = (int) apply_filters( 'shctr_max_per_minute', $max, $type );
		$key   = 'shctr_rl_' . ( 'pageview' === $type ? 'v_' : 'c_' ) . self::client_key();
		$now   = gmdate( 'YmdHi' );
		$saved = get_transient( $key );
		$count = is_array( $saved ) && isset( $saved['m'], $saved['c'] ) && $now === $saved['m'] ? (int) $saved['c'] : 0;
		if ( $count >= $max ) {
			return false;
		}
		set_transient(
			$key,
			array(
				'm' => $now,
				'c' => $count + 1,
			),
			2 * MINUTE_IN_SECONDS
		);
		return true;
	}

	private static function clean( $value, $max ) {
		$value = sanitize_text_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * Work out a friendly source name from the referrer host/path or UTM tags.
	 */
	public static function classify_source( $ref_host, $ref_path, $utm_source, $utm_medium ) {
		$utm_source = strtolower( trim( $utm_source ) );
		$utm_medium = strtolower( trim( $utm_medium ) );
		if ( '' !== $utm_source ) {
			if ( preg_match( '/gbp|gmb|google.?business|maps/', $utm_source . ' ' . $utm_medium ) ) {
				return 'Google Business Profile';
			}
			return 'Campaign: ' . $utm_source;
		}
		$h = preg_replace( '/^www\./', '', strtolower( $ref_host ) );
		$p = strtolower( $ref_path );
		if ( '' === $h ) {
			return 'Direct';
		}
		if ( 'com.google.android.apps.maps' === $h || 0 === strpos( $h, 'maps.google.' ) || ( preg_match( '/^google\./', $h ) && 0 === strpos( $p, '/maps' ) ) ) {
			return 'Google Maps';
		}
		if ( preg_match( '/^google\.|\.google\.|^com\.google\.android\.googlequicksearchbox$/', $h ) ) {
			return 'Google';
		}
		$map = array(
			'/(^|\.)bing\./'               => 'Bing',
			'/(^|\.)duckduckgo\./'         => 'DuckDuckGo',
			'/(^|\.)yahoo\./'              => 'Yahoo',
			'/(^|\.)(facebook|fb)\.(com|me)$/' => 'Facebook',
			'/(^|\.)instagram\.com$/'      => 'Instagram',
			'/(^|\.)yelp\./'               => 'Yelp',
			'/(^|\.)nextdoor\./'           => 'Nextdoor',
			'/(^|\.)(chatgpt|openai)\.com$/' => 'ChatGPT',
			'/(^|\.)perplexity\.ai$/'      => 'Perplexity',
			'/(^|\.)maps\.apple\.com$/'   => 'Apple Maps',
			'/(^|\.)angi\.com$/'           => 'Angi',
			'/(^|\.)bbb\.org$/'            => 'BBB',
			'/(^|\.)linkedin\.com$/'       => 'LinkedIn',
			'/^(x\.com|t\.co|twitter\.com)$/' => 'X / Twitter',
		);
		foreach ( $map as $pattern => $name ) {
			if ( preg_match( $pattern, $h ) ) {
				return $name;
			}
		}
		$home = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( $h === $home ) {
			return 'Internal';
		}
		return 'Other website';
	}

	public static function record( $d ) {
		$type = isset( $d['t'] ) ? $d['t'] : '';
		if ( 'click' !== $type && 'pageview' !== $type ) {
			return;
		}
		$s    = SHCTR_Settings::get();
		if ( 'pageview' === $type && empty( $s['track_pageviews'] ) ) {
			return;
		}
		if ( ! self::looks_same_site() || ! self::verify_token( isset( $d['k'] ) ? $d['k'] : '' ) || ! self::within_limit( $type ) ) {
			return;
		}

		$link_types = array( 'tel', 'mailto', 'sms', 'external', 'internal', 'button', 'other' );
		$link_type  = isset( $d['lt'] ) && in_array( $d['lt'], $link_types, true ) ? $d['lt'] : ( 'click' === $type ? 'other' : '' );
		$devices    = array( 'mobile', 'tablet', 'desktop' );
		$device     = isset( $d['d'] ) && in_array( $d['d'], $devices, true ) ? $d['d'] : '';

		$path = isset( $d['p'] ) ? (string) $d['p'] : '';
		$path = '/' . ltrim( (string) wp_parse_url( $path, PHP_URL_PATH ), '/' );

		$ref_host = isset( $d['rh'] ) ? self::clean( $d['rh'], 120 ) : '';
		$ref_host = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( $ref_host ) );
		$ref_path = isset( $d['rp'] ) ? self::clean( $d['rp'], 40 ) : '';
		$source   = self::classify_source( $ref_host, $ref_path, isset( $d['us'] ) ? self::clean( $d['us'], 40 ) : '', isset( $d['um'] ) ? self::clean( $d['um'], 40 ) : '' );

		$target = isset( $d['tg'] ) ? self::clean( $d['tg'], 255 ) : '';
		$label  = isset( $d['l'] ) ? self::clean( $d['l'], 120 ) : '';
		if ( 'click' === $type && '' === $label ) {
			$label = '' !== $target ? $target : __( '(unlabeled)', 'silverhawk-click-tracker' );
		}

		SHCTR_DB::insert(
			array(
				'event_type' => $type,
				'label'      => 'pageview' === $type ? '' : $label,
				'link_type'  => $link_type,
				'target'     => 'pageview' === $type ? '' : $target,
				'page_path'  => self::clean( $path, 255 ),
				'device'     => $device,
				'source'     => self::clean( $source, 40 ),
				'ref_domain' => ( 'Direct' === $source || 'Internal' === $source ) ? '' : $ref_host,
			)
		);
	}
}

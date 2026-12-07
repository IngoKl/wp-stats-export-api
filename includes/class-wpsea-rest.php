<?php
/**
 * The single read-only endpoint: GET /wp-json/stats-export/v1/stats
 *
 * Auth:   header "X-API-Key: <key>" or "Authorization: Bearer <key>".
 * Params: from, to (YYYY-MM-DD, site timezone, inclusive) -> returns "range" instead of "periods".
 *         sources (comma-separated provider ids) -> limit to these sources.
 */

defined( 'ABSPATH' ) || exit;

class WPSEA_Rest {

	const NAMESPACE_V1 = 'stats-export/v1';
	const ROUTE        = '/stats';

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( __CLASS__, 'check_key' ),
				'args'                => array(
					'from'    => array(
						'type'              => 'string',
						'description'       => 'Inclusive start date, YYYY-MM-DD (site timezone).',
						'validate_callback' => array( __CLASS__, 'validate_date' ),
					),
					'to'      => array(
						'type'              => 'string',
						'description'       => 'Inclusive end date, YYYY-MM-DD (site timezone). Defaults to today.',
						'validate_callback' => array( __CLASS__, 'validate_date' ),
					),
					'sources' => array(
						'type'        => 'string',
						'description' => 'Comma-separated source ids, e.g. "wp-statistics,statify". Defaults to all enabled sources.',
					),
				),
			)
		);
	}

	public static function url() {
		return rest_url( self::NAMESPACE_V1 . self::ROUTE );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return true|WP_Error
	 */
	public static function check_key( $request ) {
		$hash = get_option( WPSEA_OPT_KEY_HASH );

		$key = (string) $request->get_header( 'x-api-key' );
		if ( '' === $key ) {
			$auth = (string) $request->get_header( 'authorization' );
			if ( 0 === stripos( $auth, 'Bearer ' ) ) {
				$key = trim( substr( $auth, 7 ) );
			}
		}

		if ( is_string( $hash ) && '' !== $hash && '' !== $key && hash_equals( $hash, hash( 'sha256', $key ) ) ) {
			return true;
		}

		return new WP_Error( 'wpsea_unauthorized', 'Missing or invalid API key.', array( 'status' => 401 ) );
	}

	public static function validate_date( $value ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $value );
		if ( $date && $date->format( 'Y-m-d' ) === $value ) {
			return true;
		}
		return new WP_Error( 'wpsea_invalid_date', 'Dates must use the format YYYY-MM-DD.', array( 'status' => 400 ) );
	}

	/**
	 * Predefined periods as [from, to] pairs. [null, null] means all time.
	 * Filterable via 'wpsea_periods'.
	 *
	 * @param DateTimeImmutable $now Current time in the site timezone.
	 * @return array<string,array{0:?string,1:?string}>
	 */
	public static function get_periods( DateTimeImmutable $now ) {
		$today = $now->format( 'Y-m-d' );
		$year  = (int) $now->format( 'Y' );

		$periods = array(
			'today'        => array( $today, $today ),
			'yesterday'    => array( $now->modify( '-1 day' )->format( 'Y-m-d' ), $now->modify( '-1 day' )->format( 'Y-m-d' ) ),
			'last_7_days'  => array( $now->modify( '-6 days' )->format( 'Y-m-d' ), $today ),
			'last_30_days' => array( $now->modify( '-29 days' )->format( 'Y-m-d' ), $today ),
			'this_month'   => array( $now->format( 'Y-m-01' ), $today ),
			'last_month'   => array( $now->modify( 'first day of last month' )->format( 'Y-m-d' ), $now->modify( 'last day of last month' )->format( 'Y-m-d' ) ),
			'this_year'    => array( $year . '-01-01', $today ),
			'last_year'    => array( ( $year - 1 ) . '-01-01', ( $year - 1 ) . '-12-31' ),
			'total'        => array( null, null ),
		);

		return apply_filters( 'wpsea_periods', $periods, $now );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( $request ) {
		$now  = new DateTimeImmutable( 'now', wp_timezone() );
		$from = $request->get_param( 'from' );
		$to   = $request->get_param( 'to' );

		if ( $from || $to ) {
			if ( ! $from ) {
				return new WP_Error( 'wpsea_missing_from', '"from" is required when "to" is given.', array( 'status' => 400 ) );
			}
			$to = $to ? $to : $now->format( 'Y-m-d' );
			if ( $from > $to ) {
				return new WP_Error( 'wpsea_invalid_range', '"from" must not be after "to".', array( 'status' => 400 ) );
			}
		} else {
			$from = null;
			$to   = null;
		}

		$ids     = wpsea_get_enabled_provider_ids();
		$sources = (string) $request->get_param( 'sources' );
		if ( '' !== $sources ) {
			$ids = array_values( array_intersect( $ids, array_map( 'trim', explode( ',', $sources ) ) ) );
		}

		$ttl       = (int) apply_filters( 'wpsea_cache_ttl', 5 * MINUTE_IN_SECONDS );
		$cache_key = 'wpsea_' . md5( wp_json_encode( array( $ids, $from, $to, $now->format( 'Y-m-d' ) ) ) );

		$data = $ttl > 0 ? get_transient( $cache_key ) : false;
		if ( false === $data ) {
			$data = self::build( $ids, $from, $to, $now );
			if ( $ttl > 0 ) {
				set_transient( $cache_key, $data, $ttl );
			}
		}

		return rest_ensure_response( $data );
	}

	private static function build( array $ids, $from, $to, DateTimeImmutable $now ) {
		$providers = wpsea_get_providers();
		$sources   = array();

		foreach ( $ids as $id ) {
			$provider = $providers[ $id ];
			$entry    = array(
				'label'     => $provider->label(),
				'available' => $provider->is_available(),
			);

			if ( $entry['available'] ) {
				$meta = $provider->get_meta();
				if ( $meta ) {
					$entry['meta'] = $meta;
				}

				if ( null !== $from ) {
					$entry['range'] = self::row( $provider, $from, $to );
				} else {
					foreach ( self::get_periods( $now ) as $name => $period ) {
						$entry['periods'][ $name ] = self::row( $provider, $period[0], $period[1] );
					}
				}
			}

			$sources[ $id ] = $entry;
		}

		return array(
			'generated_at' => $now->format( DATE_ATOM ),
			'timezone'     => wp_timezone_string(),
			'sources'      => (object) $sources,
		);
	}

	private static function row( WPSEA_Provider $provider, $from, $to ) {
		return array_merge(
			array(
				'from' => $from,
				'to'   => $to,
			),
			$provider->get_stats( $from, $to )
		);
	}
}

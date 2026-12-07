<?php
/**
 * Base class for statistics providers.
 *
 * A provider knows how to read one analytics plugin's data and returns plain
 * integer metrics for a date range. Dates are site-local 'Y-m-d' strings and
 * both bounds are inclusive. A null range means "all time".
 */

defined( 'ABSPATH' ) || exit;

abstract class WPSEA_Provider {

	/** Human-readable name shown in the admin and the API response. */
	abstract public function label();

	/** Whether the source plugin's data exists on this site. */
	abstract public function is_available();

	/**
	 * Aggregate metrics for a date range.
	 *
	 * @param string|null $from Inclusive start date 'Y-m-d', or null for all time.
	 * @param string|null $to   Inclusive end date 'Y-m-d', or null for all time.
	 * @return array<string,int> e.g. [ 'visitors' => 123, 'views' => 456 ].
	 */
	abstract public function get_stats( $from, $to );

	/**
	 * Optional static info about the source, e.g. data retention. Included once per source.
	 *
	 * @return array
	 */
	public function get_meta() {
		return array();
	}

	/** Helper: does a table exist in the current site's database? */
	protected function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Helper: SQL date condition for a column ('' for all time) to append after WHERE 1=1.
	 *
	 * @param string      $column Trusted column name.
	 * @param string|null $from   'Y-m-d' or null.
	 * @param string|null $to     'Y-m-d' or null.
	 */
	protected function date_where( $column, $from, $to ) {
		global $wpdb;
		if ( null === $from || null === $to ) {
			return '';
		}
		return $wpdb->prepare( " AND {$column} BETWEEN %s AND %s", $from, $to ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

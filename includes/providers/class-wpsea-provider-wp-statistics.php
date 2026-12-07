<?php
/**
 * WP Statistics (https://wp-statistics.com/) provider.
 *
 * Mirrors how WP Statistics 14.x counts:
 * - visitors: rows in {prefix}statistics_visitor (one row per visitor per day, column last_counter).
 *             For multi-day ranges a returning visitor is counted once per day, as in WP Statistics.
 * - views:    SUM(count) in {prefix}statistics_pages (column date).
 * - all time: additionally adds purged/legacy totals from {prefix}statistics_historical
 *             (categories 'visitors' and 'visits').
 * Dates are stored in site-local time.
 */

defined( 'ABSPATH' ) || exit;

class WPSEA_Provider_WP_Statistics extends WPSEA_Provider {

	public function label() {
		return 'WP Statistics';
	}

	private function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'statistics_' . $name;
	}

	public function is_available() {
		return $this->table_exists( $this->table( 'visitor' ) ) && $this->table_exists( $this->table( 'pages' ) );
	}

	public function get_stats( $from, $to ) {
		global $wpdb;

		$visitor = $this->table( 'visitor' );
		$pages   = $this->table( 'pages' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$visitors = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$visitor} WHERE 1=1" . $this->date_where( 'last_counter', $from, $to ) );
		$views    = (int) $wpdb->get_var( "SELECT COALESCE(SUM(`count`), 0) FROM {$pages} WHERE 1=1" . $this->date_where( '`date`', $from, $to ) );

		if ( null === $from && $this->table_exists( $this->table( 'historical' ) ) ) {
			$historical = $this->table( 'historical' );
			$visitors  += (int) $wpdb->get_var( "SELECT COALESCE(SUM(value), 0) FROM {$historical} WHERE category = 'visitors'" );
			$views     += (int) $wpdb->get_var( "SELECT COALESCE(SUM(value), 0) FROM {$historical} WHERE category = 'visits'" );
		}
		// phpcs:enable

		return array(
			'visitors' => $visitors,
			'views'    => $views,
		);
	}
}

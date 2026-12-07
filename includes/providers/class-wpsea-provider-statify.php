<?php
/**
 * Statify (https://wordpress.org/plugins/statify/) provider.
 *
 * Statify is privacy-first: it stores one row per page view in {prefix}statify
 * (column `created`, site-local date) and no visitor identifiers, so only
 * `views` is available. Statify deletes rows older than its "days" setting,
 * so "all time" and long ranges only cover that retention window.
 */

defined( 'ABSPATH' ) || exit;

class WPSEA_Provider_Statify extends WPSEA_Provider {

	public function label() {
		return 'Statify';
	}

	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'statify';
	}

	public function is_available() {
		return $this->table_exists( $this->table() );
	}

	public function get_stats( $from, $to ) {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$views = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE 1=1" . $this->date_where( 'created', $from, $to ) );

		return array( 'views' => $views );
	}

	public function get_meta() {
		$options = get_option( 'statify' );
		$days    = ( is_array( $options ) && isset( $options['days'] ) ) ? (int) $options['days'] : 14;

		return array(
			'data_retention_days' => $days,
		);
	}
}

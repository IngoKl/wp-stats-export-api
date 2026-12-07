<?php
/**
 * Plugin Name:       Stats Export API
 * Plugin URI:        https://github.com/IngoKl/wp-stats-export-api
 * Author:            Ingo Kleiber
 * Description:       Exposes aggregate statistics from analytics plugins (WP Statistics, Statify, ...) through one read-only, API-key protected REST endpoint.
 * Version:           1.0.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       wp-stats-export-api
 */

defined( 'ABSPATH' ) || exit;

define( 'WPSEA_VERSION', '1.0.0' );
define( 'WPSEA_DIR', plugin_dir_path( __FILE__ ) );

// Option names.
define( 'WPSEA_OPT_PROVIDERS', 'wpsea_enabled_providers' ); // string[] of provider ids.
define( 'WPSEA_OPT_KEY_HASH', 'wpsea_api_key_hash' );       // sha256 hash of the API key.

require_once WPSEA_DIR . 'includes/class-wpsea-provider.php';
require_once WPSEA_DIR . 'includes/providers/class-wpsea-provider-wp-statistics.php';
require_once WPSEA_DIR . 'includes/providers/class-wpsea-provider-statify.php';
require_once WPSEA_DIR . 'includes/class-wpsea-rest.php';
require_once WPSEA_DIR . 'includes/class-wpsea-admin.php';

/**
 * All registered providers, keyed by id.
 *
 * To add another analytics plugin, extend WPSEA_Provider and register it:
 *
 *     add_filter( 'wpsea_providers', function ( $providers ) {
 *         $providers['my-plugin'] = new My_Plugin_Provider();
 *         return $providers;
 *     } );
 *
 * @return WPSEA_Provider[]
 */
function wpsea_get_providers() {
	static $providers = null;

	if ( null === $providers ) {
		$providers = array(
			'wp-statistics' => new WPSEA_Provider_WP_Statistics(),
			'statify'       => new WPSEA_Provider_Statify(),
		);
		$providers = apply_filters( 'wpsea_providers', $providers );
		$providers = array_filter(
			$providers,
			function ( $p ) {
				return $p instanceof WPSEA_Provider;
			}
		);
	}

	return $providers;
}

/**
 * Provider ids the admin has chosen to expose.
 *
 * @return string[]
 */
function wpsea_get_enabled_provider_ids() {
	$ids = get_option( WPSEA_OPT_PROVIDERS, array() );
	return is_array( $ids ) ? array_values( array_intersect( $ids, array_keys( wpsea_get_providers() ) ) ) : array();
}

add_action( 'rest_api_init', array( 'WPSEA_Rest', 'register_routes' ) );

if ( is_admin() ) {
	WPSEA_Admin::init();
}

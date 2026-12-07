<?php
/**
 * Removes the plugin's options on uninstall. Data of the source plugins is never touched.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wpsea_enabled_providers' );
delete_option( 'wpsea_api_key_hash' );

<?php
/**
 * Settings → Stats Export API: choose sources and generate the API key.
 */

defined( 'ABSPATH' ) || exit;

class WPSEA_Admin {

	const PAGE = 'wpsea';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_wpsea_generate_key', array( __CLASS__, 'generate_key' ) );
	}

	public static function add_menu() {
		add_options_page( 'Stats Export API', 'Stats Export API', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function register_settings() {
		register_setting(
			'wpsea',
			WPSEA_OPT_PROVIDERS,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_providers' ),
			)
		);
	}

	public static function sanitize_providers( $value ) {
		$value = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
		return array_values( array_intersect( $value, array_keys( wpsea_get_providers() ) ) );
	}

	public static function generate_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sorry, you are not allowed to do this.', 403 );
		}
		check_admin_referer( 'wpsea_generate_key' );

		$key = bin2hex( random_bytes( 24 ) );
		// Only the hash is stored; the plain key is shown to the admin once.
		update_option( WPSEA_OPT_KEY_HASH, hash( 'sha256', $key ), false );
		set_transient( 'wpsea_new_key_' . get_current_user_id(), $key, 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$providers = wpsea_get_providers();
		$enabled   = wpsea_get_enabled_provider_ids();
		$has_key   = (bool) get_option( WPSEA_OPT_KEY_HASH );
		$new_key   = get_transient( 'wpsea_new_key_' . get_current_user_id() );
		if ( $new_key ) {
			delete_transient( 'wpsea_new_key_' . get_current_user_id() );
		}
		$url = WPSEA_Rest::url();
		?>
		<div class="wrap">
			<h1>Stats Export API</h1>

			<?php if ( $new_key ) : ?>
				<div class="notice notice-success">
					<p><strong>New API key generated.</strong> Copy it now. It will not be shown again.</p>
					<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $new_key ); ?>" onclick="this.select();"></p>
				</div>
			<?php endif; ?>

			<h2>Sources</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpsea' ); ?>
				<fieldset>
					<?php foreach ( $providers as $id => $provider ) : ?>
						<label style="display:block;margin:.4em 0;">
							<input type="checkbox" name="<?php echo esc_attr( WPSEA_OPT_PROVIDERS ); ?>[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $enabled, true ) ); ?>>
							<?php echo esc_html( $provider->label() ); ?>
							<code><?php echo esc_html( $id ); ?></code>
							<?php if ( $provider->is_available() ) : ?>
								<span style="color:#008a20;">detected</span>
							<?php else : ?>
								<span style="color:#b32d2e;">no data found (plugin not installed?)</span>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( 'Save sources' ); ?>
			</form>

			<h2>API key</h2>
			<p>
				<?php if ( $has_key ) : ?>
					A key is set. Generating a new one invalidates the old key immediately.
				<?php else : ?>
					<strong>No key yet.</strong> The API rejects every request until you generate one.
				<?php endif; ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wpsea_generate_key">
				<?php wp_nonce_field( 'wpsea_generate_key' ); ?>
				<?php submit_button( $has_key ? 'Regenerate API key' : 'Generate API key', 'secondary', 'submit', false ); ?>
			</form>

			<h2>Usage</h2>
			<p>Endpoint: <code><?php echo esc_html( $url ); ?></code></p>
			<pre style="background:#fff;padding:1em;overflow:auto;"><?php
				echo esc_html(
					"# Predefined periods (today, yesterday, last_7_days, last_30_days, this_month,\n" .
					"# last_month, this_year, last_year, total)\n" .
					"curl -H 'X-API-Key: YOUR_KEY' '{$url}'\n\n" .
					"# Custom date range (inclusive, site timezone)\n" .
					"curl -H 'X-API-Key: YOUR_KEY' '" . add_query_arg( array( 'from' => '2026-01-01', 'to' => '2026-03-31' ), $url ) . "'\n\n" .
					"# Only one source\n" .
					"curl -H 'X-API-Key: YOUR_KEY' '" . add_query_arg( 'sources', 'statify', $url ) . "'"
				);
			?></pre>
		</div>
		<?php
	}
}

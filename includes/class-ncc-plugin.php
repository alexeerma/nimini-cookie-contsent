<?php
/**
 * Plugin bootstrap / service wiring.
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton that wires the plugin's services to WordPress hooks.
 */
final class NCC_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var NCC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get / create the instance.
	 *
	 * @return NCC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		( new NCC_Rest() )->register();
		( new NCC_Frontend() )->register();

		if ( is_admin() ) {
			( new NCC_Admin() )->register();
			// Migrate the consent-log schema on plugin updates (activation hook
			// doesn't fire on update), gated by a stored version so it's cheap.
			add_action( 'admin_init', array( 'NCC_Consent_Log', 'maybe_upgrade' ) );
		}
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'nimini-cookie-consent',
			false,
			dirname( NCC_BASENAME ) . '/languages'
		);
	}
}

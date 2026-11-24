<?php
/**
 * Public REST endpoint for proof-of-consent logging.
 *
 * Security posture:
 *  - Only registered when server-side logging is enabled in settings.
 *  - Strict input validation + hard size caps on every field.
 *  - Per-IP rate limiting via transients to prevent row flooding.
 *  - No sensitive data stored (IP is hashed, not kept in the clear).
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent logging REST controller.
 */
class NCC_Rest {

	const NAMESPACE = 'ncc/v1';

	/**
	 * Hook registration.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register routes (only when logging is on).
	 */
	public function routes() {
		if ( ! NCC_Settings::get( 'log_consent' ) ) {
			return;
		}

		register_rest_route(
			self::NAMESPACE,
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'consent_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && preg_match( '/^[A-Za-z0-9\-]{8,64}$/', $value );
						},
					),
					'action'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => static function ( $value ) {
							return in_array( $value, array( 'accept_all', 'reject_all', 'save', 'accept', 'reject' ), true );
						},
					),
					'categories' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && strlen( $value ) <= 191;
						},
					),
					'version'    => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Rate-limit unauthenticated writes per client IP.
	 *
	 * @return bool|WP_Error
	 */
	public function permission() {
		$ip  = self::client_ip();
		$key = 'ncc_rl_' . md5( $ip );

		// Generous limit: behind a reverse proxy many visitors can share one
		// REMOTE_ADDR, and a too-tight limit would silently drop real consents.
		$hits = (int) get_transient( $key );
		if ( $hits >= 120 ) {
			return new WP_Error(
				'ncc_rate_limited',
				__( 'Too many requests.', 'nimini-cookie-consent' ),
				array( 'status' => 429 )
			);
		}
		set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Persist a consent record.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ) {
		$id = NCC_Consent_Log::record(
			array(
				'consent_id'      => (string) $request->get_param( 'consent_id' ),
				'consent_version' => (int) $request->get_param( 'version' ),
				'categories'      => (string) $request->get_param( 'categories' ),
				'action'          => (string) $request->get_param( 'action' ),
				'ip'              => self::client_ip(),
				'user_agent'      => substr( (string) $request->get_header( 'user_agent' ), 0, 255 ),
				'url'             => (string) $request->get_header( 'referer' ),
			)
		);

		if ( ! $id ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		return new WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Best-effort client IP. Only used to hash + rate limit, never stored raw.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = filter_var( $ip, FILTER_VALIDATE_IP );
		return $ip ? $ip : '0.0.0.0';
	}
}

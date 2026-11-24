<?php
/**
 * Consent logging: table schema + safe writes/reads for proof-of-consent.
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores minimal, privacy-conscious proof-of-consent records.
 * IPs are stored only as a salted hash, never in the clear.
 */
class NCC_Consent_Log {

	const DB_VERSION = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ncc_consent_log';
	}

	/**
	 * Create/upgrade the log table.
	 */
	public static function install_table() {
		global $wpdb;

		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			consent_id VARCHAR(64) NOT NULL,
			consent_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			categories VARCHAR(191) NOT NULL DEFAULT '',
			action VARCHAR(20) NOT NULL DEFAULT '',
			ip_hash CHAR(64) NOT NULL DEFAULT '',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			url VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'ncc_db_version', self::DB_VERSION );
	}

	/**
	 * Run the table installer when the stored schema version is behind.
	 * Hooked on admin_init so plugin updates (which don't fire the activation
	 * hook) still migrate the schema. The dbDelta only runs when out of date.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'ncc_db_version' ) !== self::DB_VERSION ) {
			self::install_table();
		}
	}

	/**
	 * Per-site salt used to hash IPs. Generated once and stored.
	 *
	 * @return string
	 */
	private static function ip_salt() {
		$salt = get_option( 'ncc_ip_salt' );
		if ( ! $salt ) {
			$salt = wp_generate_password( 64, true, true );
			update_option( 'ncc_ip_salt', $salt, false );
		}
		return $salt;
	}

	/**
	 * One-way hash of the visitor IP (never store the raw address).
	 *
	 * @param string $ip Raw IP.
	 * @return string
	 */
	public static function hash_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip ) {
			return '';
		}
		return hash_hmac( 'sha256', $ip, self::ip_salt() );
	}

	/**
	 * Insert a consent record. All fields are sanitized here regardless of caller.
	 *
	 * @param array $data Record data.
	 * @return int|false Inserted row id or false.
	 */
	public static function record( array $data ) {
		global $wpdb;

		$row = array(
			'consent_id'      => substr( sanitize_text_field( $data['consent_id'] ?? '' ), 0, 64 ),
			'consent_version' => absint( $data['consent_version'] ?? 1 ),
			'categories'      => substr( sanitize_text_field( $data['categories'] ?? '' ), 0, 191 ),
			'action'          => substr( sanitize_key( $data['action'] ?? '' ), 0, 20 ),
			'ip_hash'         => self::hash_ip( $data['ip'] ?? '' ),
			'user_agent'      => substr( sanitize_text_field( $data['user_agent'] ?? '' ), 0, 255 ),
			'url'             => esc_url_raw( substr( (string) ( $data['url'] ?? '' ), 0, 255 ) ),
			'created_at'      => current_time( 'mysql', true ),
		);

		if ( '' === $row['consent_id'] ) {
			return false;
		}

		$formats = array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' );

		$ok = $wpdb->insert( self::table(), $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch recent records for the admin log viewer.
	 *
	 * @param int $limit  Max rows.
	 * @param int $offset Offset.
	 * @return array
	 */
	public static function recent( $limit = 50, $offset = 0 ) {
		global $wpdb;

		$limit  = min( 500, max( 1, absint( $limit ) ) );
		$offset = max( 0, absint( $offset ) );
		$table  = self::table();

		// Table name is not user input; values are prepared.
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);
	}

	/**
	 * Fetch a batch of records in ascending id order, for streaming exports.
	 *
	 * @param int $after_id Return rows with id greater than this.
	 * @param int $limit    Batch size.
	 * @return array
	 */
	public static function batch_after( $after_id, $limit = 1000 ) {
		global $wpdb;

		$table = self::table();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d",
				absint( $after_id ),
				min( 5000, max( 1, absint( $limit ) ) )
			)
		);
	}

	/**
	 * Total number of stored records.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

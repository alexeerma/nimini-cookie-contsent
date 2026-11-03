<?php
/**
 * Uninstall cleanup: remove options and the consent-log table.
 *
 * @package NiminiCookieConsent
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'ncc_settings' );
delete_option( 'ncc_db_version' );
delete_option( 'ncc_ip_salt' );

// Drop the consent-log table. Table name is derived, not user input.
$table = $wpdb->prefix . 'ncc_consent_log';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB

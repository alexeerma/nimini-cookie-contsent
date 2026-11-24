<?php
/**
 * Plugin Name:       Nimini Cookie Consent
 * Plugin URI:        https://nimini.ee/
 * Description:        GDPR/ePrivacy cookie consent banner with granular categories, prior-consent script blocking, Google Consent Mode v2 and consent logging.
 * Version:           1.6.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Nimini
 * Author URI:        https://nimini.ee/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nimini-cookie-consent
 * Domain Path:       /languages
 *
 * @package NiminiCookieConsent
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NCC_VERSION', '1.6.0' );
define( 'NCC_FILE', __FILE__ );
define( 'NCC_DIR', plugin_dir_path( __FILE__ ) );
define( 'NCC_URL', plugin_dir_url( __FILE__ ) );
define( 'NCC_BASENAME', plugin_basename( __FILE__ ) );

require_once NCC_DIR . 'includes/class-ncc-settings.php';
require_once NCC_DIR . 'includes/class-ncc-consent-log.php';
require_once NCC_DIR . 'includes/class-ncc-rest.php';
require_once NCC_DIR . 'includes/class-ncc-frontend.php';
require_once NCC_DIR . 'includes/class-ncc-admin.php';
require_once NCC_DIR . 'includes/class-ncc-plugin.php';

/**
 * Activation: create the consent-log table and seed default settings.
 */
function ncc_activate() {
	NCC_Consent_Log::install_table();

	if ( false === get_option( NCC_Settings::OPTION_KEY, false ) ) {
		add_option( NCC_Settings::OPTION_KEY, NCC_Settings::defaults() );
	}
}
register_activation_hook( __FILE__, 'ncc_activate' );

/**
 * Boot the plugin on `init` (priority 0). Settings defaults are translatable, so
 * reading any setting earlier (e.g. on plugins_loaded) would trigger WordPress
 * 6.7+'s "translation loading triggered too early" notice.
 */
function ncc_boot() {
	NCC_Plugin::instance();
}
add_action( 'init', 'ncc_boot', 0 );

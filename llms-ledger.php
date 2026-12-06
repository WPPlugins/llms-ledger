<?php
/**
 * Plugin Name:       LLMs Ledger – llms.txt Generator
 * Plugin URI:        https://llmsledger.com/
 * Description:       Publishes an llms.txt file for your site (llms.txt proposal v2.1), built from your pages and posts and kept up to date automatically.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Mobilize Cloud
 * Author URI:        https://www.mobilizecloud.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       llms-ledger
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LLMS_LEDGER_VERSION', '1.0.1' );
define( 'LLMS_LEDGER_FILE', __FILE__ );
define( 'LLMS_LEDGER_DIR', plugin_dir_path( __FILE__ ) );

require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-settings.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-sources.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-generator.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-server.php';

register_activation_hook( __FILE__, 'llms_ledger_activate' );

/**
 * Opens the guided setup once after activation.
 */
function llms_ledger_activate() {
	set_transient( 'llms_ledger_activation_redirect', 1, 60 );
}

if ( is_admin() ) {
	require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-business.php';
	require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-admin.php';
	LLMs_Ledger_Admin::init();
}

LLMs_Ledger_Server::init();

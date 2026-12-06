<?php
/**
 * Removes the plugin's settings and cached file when it's deleted.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'llms_ledger_settings' );
delete_transient( 'llms_ledger_txt' );
delete_transient( 'llms_ledger_activation_redirect' );
delete_transient( 'llms_ledger_served_by' );

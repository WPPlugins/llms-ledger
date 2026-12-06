<?php
/**
 * Serves /llms.txt and keeps the cached copy fresh.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers requests for llms.txt at the site's address (for a site in a subfolder, that folder's llms.txt,
 * which v2 of the proposal treats as covering the pages under it).
 */
class LLMs_Ledger_Server {

	/**
	 * Response header that marks a file this plugin served.
	 */
	const MARKER_HEADER = 'X-LLMs-Ledger';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'describedby_link' ), 2 );

		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'switch_theme' ) as $hook ) {
			add_action( $hook, array( 'LLMs_Ledger_Generator', 'flush_cache' ) );
		}
		foreach ( array( 'blogname', 'blogdescription', 'page_on_front', 'wp_page_for_privacy_policy', 'permalink_structure' ) as $option ) {
			add_action( 'update_option_' . $option, array( 'LLMs_Ledger_Generator', 'flush_cache' ) );
		}
	}

	/**
	 * The public address of the file.
	 *
	 * @return string
	 */
	public static function url() {
		return home_url( '/llms.txt' );
	}

	/**
	 * True when the current request is for this site's llms.txt.
	 *
	 * @return bool
	 */
	public static function is_request() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}
		$path = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return is_string( $path ) && untrailingslashit( (string) $home ) . '/llms.txt' === $path;
	}

	/**
	 * Sends the file and stops WordPress, before any template work.
	 */
	public static function maybe_serve() {
		if ( ! self::is_request() ) {
			return;
		}
		$settings = LLMs_Ledger_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		$text = LLMs_Ledger_Generator::get();
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Content-Type-Options: nosniff' );
		// Lets the settings screen tell this response apart from a static file or another plugin's.
		header( self::MARKER_HEADER . ': ' . LLMS_LEDGER_VERSION );
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
			exit;
		}
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text file, not HTML.
		exit;
	}

	/**
	 * Points AI agents at the llms.txt from every page (llms.txt v2 link relation).
	 */
	public static function describedby_link() {
		$settings = LLMs_Ledger_Settings::get();
		if ( empty( $settings['enabled'] ) || empty( $settings['describedby'] ) ) {
			return;
		}
		printf( '<link rel="describedby" href="%s">' . "\n", esc_url( self::url() ) );
	}
}

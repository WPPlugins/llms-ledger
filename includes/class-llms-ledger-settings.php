<?php
/**
 * Plugin settings: defaults, reading and sanitizing.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores everything in one option, `llms_ledger_settings`.
 */
class LLMs_Ledger_Settings {

	const OPTION = 'llms_ledger_settings';

	/**
	 * Default settings. New sites start in automatic mode, serving the file.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'      => true,
			'mode'         => 'auto',
			'summary'      => '',
			'details'      => '',
			'sources'      => array(),
			'include_more' => true,
			'custom'       => '',
			'describedby'  => true,
			'experience'   => '',
			'setup_done'   => false,
		);
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Sanitizes the settings form.
	 *
	 * @param mixed $input Raw form values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$out['enabled']      = ! empty( $input['enabled'] );
		$out['mode']         = ( isset( $input['mode'] ) && 'custom' === $input['mode'] ) ? 'custom' : 'auto';
		$out['summary']      = isset( $input['summary'] ) ? sanitize_text_field( wp_unslash( $input['summary'] ) ) : '';
		$out['details']      = isset( $input['details'] ) ? sanitize_textarea_field( wp_unslash( $input['details'] ) ) : '';
		$out['include_more'] = ! empty( $input['include_more'] );
		$out['custom']       = isset( $input['custom'] ) ? sanitize_textarea_field( wp_unslash( $input['custom'] ) ) : '';
		$out['describedby']  = ! empty( $input['describedby'] );

		// The settings form doesn't post these two, so keep the stored values unless they're given.
		$current           = self::get();
		$out['sources']    = isset( $input['sources'] ) ? LLMs_Ledger_Sources::sanitize( wp_unslash( $input['sources'] ) ) : $current['sources'];
		$experience        = isset( $input['experience'] ) ? $input['experience'] : $current['experience'];
		$out['experience'] = in_array( $experience, array( 'simple', 'technical' ), true ) ? $experience : '';
		$out['setup_done'] = isset( $input['setup_done'] ) ? (bool) $input['setup_done'] : (bool) $current['setup_done'];

		LLMs_Ledger_Generator::flush_cache();
		return $out;
	}
}

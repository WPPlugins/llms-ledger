<?php
/**
 * Business details already saved in an SEO plugin, used to pre-fill the guided setup.
 *
 * Reads Rank Math (local SEO), Yoast Local SEO and All in One SEO settings.
 * Nothing is saved until the site owner reviews and publishes.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds address, phone, email and opening hours in SEO plugin settings.
 */
class LLMs_Ledger_Business {

	/**
	 * Details found, with the plugin they came from.
	 *
	 * @return array{source: string, lines: string[]} Empty lines when nothing was found.
	 */
	public static function find() {
		foreach ( array( 'rank_math', 'yoast_local', 'aioseo' ) as $reader ) {
			$lines = self::$reader();
			$lines = array_values( array_filter( array_map( 'trim', $lines ) ) );
			if ( $lines ) {
				$names = array(
					'rank_math'   => 'Rank Math',
					'yoast_local' => 'Yoast Local SEO',
					'aioseo'      => 'All in One SEO',
				);
				$found = array(
					'source' => $names[ $reader ],
					'lines'  => $lines,
				);
				/**
				 * Filters the business details used to pre-fill the guided setup.
				 *
				 * @param array $found source (plugin name) and lines (strings).
				 */
				return apply_filters( 'llms_ledger_business_details', $found );
			}
		}
		return apply_filters(
			'llms_ledger_business_details',
			array(
				'source' => '',
				'lines'  => array(),
			)
		);
	}

	/**
	 * Rank Math: Titles & Meta > Local SEO.
	 *
	 * @return string[]
	 */
	private static function rank_math() {
		$o = get_option( 'rank-math-options-titles' );
		if ( ! is_array( $o ) || ( isset( $o['knowledgegraph_type'] ) && 'company' !== $o['knowledgegraph_type'] ) ) {
			return array();
		}
		$lines = array();

		if ( ! empty( $o['local_address'] ) && is_array( $o['local_address'] ) ) {
			$a       = $o['local_address'];
			$lines[] = self::address(
				array(
					isset( $a['streetAddress'] ) ? $a['streetAddress'] : '',
					isset( $a['addressLocality'] ) ? $a['addressLocality'] : '',
					isset( $a['addressRegion'] ) ? $a['addressRegion'] : '',
					isset( $a['postalCode'] ) ? $a['postalCode'] : '',
					isset( $a['addressCountry'] ) ? $a['addressCountry'] : '',
				)
			);
		}
		if ( ! empty( $o['phone_numbers'] ) && is_array( $o['phone_numbers'] ) ) {
			$phones = array();
			foreach ( $o['phone_numbers'] as $phone ) {
				if ( is_array( $phone ) && ! empty( $phone['number'] ) ) {
					$phones[] = $phone['number'];
				}
			}
			if ( $phones ) {
				/* translators: %s: phone numbers. */
				$lines[] = sprintf( __( 'Phone: %s', 'llms-ledger' ), implode( ', ', array_unique( $phones ) ) );
			}
		}
		if ( ! empty( $o['email'] ) && is_email( $o['email'] ) ) {
			/* translators: %s: email address. */
			$lines[] = sprintf( __( 'Email: %s', 'llms-ledger' ), $o['email'] );
		}
		// Only hours someone has changed: Rank Math starts every site at 09:00-17:00, seven days a week.
		if ( $lines && ! empty( $o['opening_hours'] ) && is_array( $o['opening_hours'] ) ) {
			$hours   = array();
			$default = true;
			foreach ( $o['opening_hours'] as $row ) {
				if ( is_array( $row ) && ! empty( $row['day'] ) && ! empty( $row['time'] ) ) {
					$hours[ $row['day'] ][] = $row['time'];
					if ( '09:00-17:00' !== $row['time'] ) {
						$default = false;
					}
				}
			}
			if ( $hours && ( ! $default || count( $hours ) < 7 ) ) {
				$lines[] = self::hours( $hours );
			}
		}
		return $lines;
	}

	/**
	 * Yoast Local SEO (single location).
	 *
	 * @return string[]
	 */
	private static function yoast_local() {
		$o = get_option( 'wpseo_local' );
		if ( ! is_array( $o ) ) {
			return array();
		}
		$get   = function ( $key ) use ( $o ) {
			return isset( $o[ $key ] ) && is_string( $o[ $key ] ) ? trim( $o[ $key ] ) : '';
		};
		$lines = array(
			self::address(
				array(
					trim( $get( 'location_address' ) . ' ' . $get( 'location_address_2' ) ),
					$get( 'location_city' ),
					$get( 'location_state' ),
					$get( 'location_zipcode' ),
					$get( 'location_country' ),
				)
			),
		);
		$phones = array_filter( array( $get( 'location_phone' ), $get( 'location_phone_2nd' ) ) );
		if ( $phones ) {
			/* translators: %s: phone numbers. */
			$lines[] = sprintf( __( 'Phone: %s', 'llms-ledger' ), implode( ', ', $phones ) );
		}
		if ( is_email( $get( 'location_email' ) ) ) {
			/* translators: %s: email address. */
			$lines[] = sprintf( __( 'Email: %s', 'llms-ledger' ), $get( 'location_email' ) );
		}
		if ( 'on' !== $get( 'hide_opening_hours' ) ) {
			$hours = array();
			foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
				$from = $get( 'opening_hours_' . $day . '_from' );
				$to   = $get( 'opening_hours_' . $day . '_to' );
				if ( '' === $from ) {
					continue;
				}
				$hours[ ucfirst( $day ) ][] = 'closed' === $from ? __( 'closed', 'llms-ledger' ) : $from . '-' . $to;
			}
			if ( $hours ) {
				$lines[] = self::hours( $hours );
			}
		}
		return array_filter( $lines );
	}

	/**
	 * All in One SEO: Search Appearance > Global Settings > Knowledge Graph.
	 *
	 * @return string[]
	 */
	private static function aioseo() {
		$raw = get_option( 'aioseo_options' );
		$o   = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $o ) || empty( $o['searchAppearance']['global']['schema'] ) ) {
			return array();
		}
		$schema = $o['searchAppearance']['global']['schema'];
		$lines  = array();
		if ( ! empty( $schema['phone'] ) && is_string( $schema['phone'] ) ) {
			/* translators: %s: phone number. */
			$lines[] = sprintf( __( 'Phone: %s', 'llms-ledger' ), $schema['phone'] );
		}
		if ( ! empty( $schema['email'] ) && is_email( $schema['email'] ) ) {
			/* translators: %s: email address. */
			$lines[] = sprintf( __( 'Email: %s', 'llms-ledger' ), $schema['email'] );
		}
		return $lines;
	}

	/**
	 * "Address: …" from parts, or '' when there's no street or city.
	 *
	 * @param string[] $parts Street, city, region, postcode, country.
	 * @return string
	 */
	private static function address( array $parts ) {
		$parts = array_map( 'sanitize_text_field', array_map( 'strval', $parts ) );
		if ( '' === $parts[0] && '' === $parts[1] ) {
			return '';
		}
		$region = trim( $parts[2] . ' ' . $parts[3] );
		/* translators: %s: postal address. */
		return sprintf( __( 'Address: %s', 'llms-ledger' ), implode( ', ', array_filter( array( $parts[0], $parts[1], $region, $parts[4] ) ) ) );
	}

	/**
	 * "Opening hours: Monday 09:00-17:00; …", grouping identical days.
	 *
	 * @param array $hours Day => list of time ranges.
	 * @return string
	 */
	private static function hours( array $hours ) {
		$groups = array();
		foreach ( $hours as $day => $times ) {
			$key = implode( ', ', array_map( 'sanitize_text_field', $times ) );
			if ( $groups && end( $groups )['time'] === $key ) {
				$last                  = array_key_last( $groups );
				$groups[ $last ]['to'] = $day;
			} else {
				$groups[] = array(
					'from' => $day,
					'to'   => $day,
					'time' => $key,
				);
			}
		}
		$out = array();
		foreach ( $groups as $g ) {
			$days  = $g['from'] === $g['to'] ? $g['from'] : $g['from'] . '–' . $g['to'];
			$out[] = sanitize_text_field( $days ) . ' ' . $g['time'];
		}
		/* translators: %s: opening hours. */
		return sprintf( __( 'Opening hours: %s', 'llms-ledger' ), implode( '; ', $out ) );
	}
}

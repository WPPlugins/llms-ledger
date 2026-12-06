<?php
/**
 * Builds the llms.txt text (proposal v2.1, https://llmstxt.org/).
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the site's settings, pages and posts into an llms.txt file.
 */
class LLMs_Ledger_Generator {

	const CACHE_KEY = 'llms_ledger_txt';

	/**
	 * The file as served: cached for an hour, and rebuilt whenever content or settings change.
	 *
	 * @return string
	 */
	public static function get() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$text = self::build( LLMs_Ledger_Settings::get() );
		set_transient( self::CACHE_KEY, $text, HOUR_IN_SECONDS );
		return $text;
	}

	/**
	 * Drops the cached file so the next request rebuilds it.
	 */
	public static function flush_cache() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Builds the file from settings.
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	public static function build( array $settings ) {
		if ( 'custom' === $settings['mode'] && '' !== trim( $settings['custom'] ) ) {
			return self::normalize( $settings['custom'] );
		}

		$name    = self::one_line( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$summary = '' !== $settings['summary'] ? $settings['summary'] : wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		$lines   = array( '# ' . ( '' !== $name ? $name : wp_parse_url( home_url(), PHP_URL_HOST ) ) );

		if ( '' !== trim( $summary ) ) {
			$lines[] = '';
			$lines[] = '> ' . self::one_line( $summary );
		}
		if ( '' !== trim( $settings['details'] ) ) {
			$lines[] = '';
			// "#" and "##" are reserved for the title and sections, so details can't start a line with them.
			foreach ( preg_split( '/\R/', trim( $settings['details'] ) ) as $detail ) {
				$lines[] = preg_replace( '/^#{1,2}(\s)/', '###$1', $detail );
			}
		}

		$listed = array();
		foreach ( LLMs_Ledger_Sources::all() as $source ) {
			$items = LLMs_Ledger_Sources::items( $source, $settings );
			$rows  = array();
			foreach ( $items as $item ) {
				if ( $item instanceof WP_Post ) {
					$listed[] = $item->ID;
					$rows[]   = self::link_line( get_the_title( $item ), get_permalink( $item ), self::note( $item ) );
				} elseif ( is_array( $item ) && ! empty( $item['url'] ) ) {
					$rows[] = self::link_line( isset( $item['title'] ) ? $item['title'] : '', $item['url'], isset( $item['note'] ) ? self::one_line( $item['note'] ) : '' );
				}
			}
			if ( $rows ) {
				$lines[] = '';
				$lines[] = '## ' . self::one_line( LLMs_Ledger_Sources::heading( $source, $settings ) );
				$lines[] = '';
				$lines   = array_merge( $lines, $rows );
			}
		}

		if ( ! empty( $settings['include_more'] ) ) {
			$more    = array();
			$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
			if ( $privacy && 'publish' === get_post_status( $privacy ) && ! in_array( $privacy, $listed, true ) ) {
				$more[] = self::link_line( get_the_title( $privacy ), get_permalink( $privacy ), '' );
			}
			$sitemap = self::sitemap_url();
			if ( '' !== $sitemap ) {
				$more[] = self::link_line( __( 'XML sitemap', 'llms-ledger' ), $sitemap, __( 'Every public page', 'llms-ledger' ) );
			}
			if ( $more ) {
				$lines[] = '';
				$lines[] = '## ' . __( 'More', 'llms-ledger' );
				$lines[] = '';
				$lines   = array_merge( $lines, $more );
			}
		}

		/**
		 * Filters the generated llms.txt lines before they're joined.
		 *
		 * @param string[] $lines    Lines of the file.
		 * @param array    $settings Plugin settings.
		 */
		$lines = apply_filters( 'llms_ledger_lines', $lines, $settings );
		return self::normalize( implode( "\n", $lines ) );
	}

	/**
	 * WordPress's own sitemap index address (right for pretty and plain permalinks), or "" when core sitemaps are
	 * off or unavailable (for example when an SEO plugin replaces them).
	 *
	 * @return string
	 */
	public static function sitemap_url() {
		if ( ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return '';
		}
		$server = wp_sitemaps_get_server();
		if ( ! $server || ! $server->sitemaps_enabled() || ! isset( $server->index ) ) {
			return '';
		}
		return (string) $server->index->get_index_url();
	}

	/**
	 * Quick checks shown to the site owner. They run locally; nothing is sent anywhere.
	 *
	 * @param string $text The llms.txt text.
	 * @return array[] Each item has 'ok' (bool) and 'label' (string).
	 */
	public static function checks( $text ) {
		$lines  = preg_split( '/\R/', (string) $text );
		$titles = 0;
		$quote  = false;
		$links  = 0;
		foreach ( $lines as $line ) {
			if ( preg_match( '/^#\s+\S/', $line ) ) {
				++$titles;
			}
			if ( preg_match( '/^>\s*\S/', $line ) ) {
				$quote = true;
			}
			if ( preg_match( '/^\s*[-*]\s*\[[^\]]+\]\([^)\s]+\)/', $line ) ) {
				++$links;
			}
		}
		$first = isset( $lines[0] ) ? $lines[0] : '';
		return array(
			array(
				'ok'    => 1 === $titles && 0 === strpos( $first, '# ' ),
				'label' => __( 'Starts with your site name as the title', 'llms-ledger' ),
			),
			array(
				'ok'    => $quote,
				'label' => __( 'Has a one-line summary of what you do', 'llms-ledger' ),
			),
			array(
				'ok'    => $links >= 3,
				/* translators: %d: number of links found. */
				'label' => sprintf( _n( 'Links to your key pages (%d link)', 'Links to your key pages (%d links)', $links, 'llms-ledger' ), $links ),
			),
			array(
				'ok'    => strlen( (string) $text ) < 50000,
				'label' => __( 'Short enough for AI tools to read in one go', 'llms-ledger' ),
			),
		);
	}

	/**
	 * A short note for a link: the SEO plugin's meta description if there is one, else the excerpt.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function note( $post ) {
		$candidates = array(
			get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ),
			get_post_meta( $post->ID, 'rank_math_description', true ),
			get_post_meta( $post->ID, '_aioseo_description', true ),
			$post->post_excerpt,
		);
		foreach ( $candidates as $text ) {
			$text = is_string( $text ) ? self::one_line( wp_strip_all_tags( $text ) ) : '';
			// Skip SEO-plugin templates like "%%title%% %%sep%%" or "%excerpt%".
			if ( '' !== $text && false === strpos( $text, '%' ) ) {
				return self::trim_words( $text );
			}
		}
		$content = self::one_line( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
		return '' === $content ? '' : self::trim_words( $content );
	}

	/**
	 * One markdown list item: "- [Title](https://…): note".
	 *
	 * @param string $title Link text.
	 * @param string $url   Address.
	 * @param string $note  Optional note.
	 * @return string
	 */
	public static function link_line( $title, $url, $note ) {
		$title = self::one_line( wp_specialchars_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES ) );
		$title = '' === $title ? __( '(untitled)', 'llms-ledger' ) : str_replace( array( '[', ']' ), array( '(', ')' ), $title );
		$url   = str_replace( array( ' ', '(', ')' ), array( '%20', '%28', '%29' ), esc_url_raw( $url ) );
		return '- [' . $title . '](' . $url . ')' . ( '' !== $note ? ': ' . $note : '' );
	}

	/**
	 * Collapses whitespace to a single line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function one_line( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Shortens a note to about 20 words, ending at a sentence when one fits.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function trim_words( $text ) {
		if ( preg_match( '/^(.{20,160}?[.!?])(\s|$)/u', $text, $m ) ) {
			return $m[1];
		}
		return wp_trim_words( $text, 20, '…' );
	}

	/**
	 * Unix line endings, no trailing spaces, one final newline.
	 *
	 * @param string $text File text.
	 * @return string
	 */
	private static function normalize( $text ) {
		$text = preg_replace( "/[ \t]+\n/", "\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		return rtrim( $text ) . "\n";
	}
}

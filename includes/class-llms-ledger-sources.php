<?php
/**
 * Content sources: pages, blog posts and every public custom post type.
 *
 * Add-ons can register their own sources (for example upcoming events or
 * products) with the `llms_ledger_sources` filter, and change the items a
 * source lists with `llms_ledger_source_items`.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the site's content types and turns settings into lists of items.
 */
class LLMs_Ledger_Sources {

	/**
	 * Most items any one section lists.
	 */
	const MAX_ITEMS = 50;

	/**
	 * Types with up to this many items are listed whole by default and shown as tick boxes in the guided setup.
	 */
	const SMALL_TYPE = 15;

	/**
	 * Public post types that aren't content a visitor would look for.
	 *
	 * @var string[]
	 */
	private static $skip = array(
		'attachment',
		'elementor_library',
		'e-floating-buttons',
		'et_pb_layout',
		'fl-builder-template',
		'oxy_user_library',
		'ct_template',
		'brizy_template',
		'kadence_element',
		'astra-advanced-hook',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_navigation',
		'wp_font_family',
		'wp_font_face',
		'wp_global_styles',
	);

	/**
	 * Cached list for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Every source, in the order the file lists them: pages, then custom types, then blog posts.
	 *
	 * Each source is an array with:
	 * - key       (string) Unique key, the post type name for post types.
	 * - label     (string) Plural name shown in the settings, e.g. "Services".
	 * - heading   (string) Default section heading in the file.
	 * - post_type (string) Post type to query, or '' for a source with its own `items` callback.
	 * - count     (int)    Published items, used to pick defaults and the setup layout.
	 * - default   (string) Default mode: auto, all, latest, pick or off.
	 * - items     (callable|null) Optional. Receives the source's settings and returns WP_Post objects
	 *                     or arrays with title, url and note.
	 *
	 * @return array[] Keyed by source key.
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$sources = array();
		$types   = get_post_types( array( 'public' => true ), 'objects' );
		$skip    = apply_filters( 'llms_ledger_skip_post_types', self::$skip );

		// Pages first, blog posts last, everything else in between, by name.
		uasort(
			$types,
			function ( $a, $b ) {
				$rank = function ( $t ) {
					return 'page' === $t->name ? 0 : ( 'post' === $t->name ? 2 : 1 );
				};
				$diff = $rank( $a ) - $rank( $b );
				return 0 !== $diff ? $diff : strcasecmp( $a->labels->name, $b->labels->name );
			}
		);

		foreach ( $types as $type ) {
			if ( in_array( $type->name, $skip, true ) ) {
				continue;
			}
			$label  = $type->labels->name;
			$counts = wp_count_posts( $type->name );
			$count  = isset( $counts->publish ) ? (int) $counts->publish : 0;
			if ( 'page' === $type->name ) {
				$default = 'auto';
				$heading = __( 'Pages', 'llms-ledger' );
			} elseif ( 'post' === $type->name ) {
				$default = 'latest';
				$heading = __( 'Latest posts', 'llms-ledger' );
				$label   = __( 'Blog posts', 'llms-ledger' );
			} else {
				$default = $count <= self::SMALL_TYPE ? 'all' : 'latest';
				$heading = $type->labels->name;
			}
			$sources[ $type->name ] = array(
				'key'       => $type->name,
				'label'     => $label,
				'heading'   => $heading,
				'post_type' => $type->name,
				'count'     => $count,
				'default'   => $default,
				'items'     => null,
			);
		}

		/**
		 * Filters the content sources. Add-ons can add sources, change defaults or remove types.
		 *
		 * @param array[] $sources Sources keyed by key; see LLMs_Ledger_Sources::all().
		 */
		self::$cache = apply_filters( 'llms_ledger_sources', $sources );
		return self::$cache;
	}

	/**
	 * Clears the per-request cache (used in tests and after types are registered late).
	 */
	public static function reset() {
		self::$cache = null;
	}

	/**
	 * A source's settings, with defaults filled in.
	 *
	 * @param array $source   Source.
	 * @param array $settings Plugin settings.
	 * @return array mode, ids, count, heading.
	 */
	public static function config( array $source, array $settings ) {
		$saved = isset( $settings['sources'][ $source['key'] ] ) && is_array( $settings['sources'][ $source['key'] ] ) ? $settings['sources'][ $source['key'] ] : array();
		return wp_parse_args(
			$saved,
			array(
				'mode'    => $source['default'],
				'ids'     => array(),
				'count'   => 'post' === $source['key'] ? 5 : 10,
				'heading' => '',
			)
		);
	}

	/**
	 * The modes a source supports.
	 *
	 * @param array $source Source.
	 * @return string[] Mode => label.
	 */
	public static function modes( array $source ) {
		$modes = array();
		if ( 'page' === $source['key'] ) {
			$modes['auto'] = __( 'Home page and top-level pages', 'llms-ledger' );
		}
		if ( $source['post_type'] || ! empty( $source['items'] ) ) {
			$modes['all'] = sprintf(
				/* translators: %d: most items listed. */
				__( 'All (up to %d)', 'llms-ledger' ),
				self::MAX_ITEMS
			);
			$modes['latest'] = __( 'Newest', 'llms-ledger' );
		}
		if ( $source['post_type'] ) {
			$modes['pick'] = __( 'Only the ones I tick', 'llms-ledger' );
		}
		$modes['off'] = __( 'Don\'t list', 'llms-ledger' );
		return $modes;
	}

	/**
	 * The items a source lists under its settings.
	 *
	 * @param array $source   Source.
	 * @param array $settings Plugin settings.
	 * @return array WP_Post objects, or arrays with title, url and note.
	 */
	public static function items( array $source, array $settings ) {
		$cfg  = self::config( $source, $settings );
		$mode = $cfg['mode'];

		if ( 'off' === $mode ) {
			$items = array();
		} elseif ( is_callable( $source['items'] ) ) {
			$items = call_user_func( $source['items'], $cfg, $source );
		} elseif ( '' === $source['post_type'] ) {
			$items = array();
		} else {
			$items = self::query( $source['post_type'], $mode, $cfg );
		}

		/**
		 * Filters the items one section lists.
		 *
		 * @param array  $items  WP_Post objects, or arrays with title, url and note.
		 * @param string $key    Source key.
		 * @param array  $cfg    The source's settings: mode, ids, count, heading.
		 * @param array  $source The source.
		 */
		$items = apply_filters( 'llms_ledger_source_items', $items, $source['key'], $cfg, $source );
		return is_array( $items ) ? array_slice( $items, 0, self::MAX_ITEMS ) : array();
	}

	/**
	 * The section heading for a source.
	 *
	 * @param array $source   Source.
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	public static function heading( array $source, array $settings ) {
		$cfg = self::config( $source, $settings );
		return '' !== trim( $cfg['heading'] ) ? $cfg['heading'] : $source['heading'];
	}

	/**
	 * Queries a post type for a mode.
	 *
	 * @param string $post_type Post type.
	 * @param string $mode      auto, all, latest or pick.
	 * @param array  $cfg       Source settings.
	 * @return WP_Post[]
	 */
	private static function query( $post_type, $mode, array $cfg ) {
		$args = array(
			'post_type'        => $post_type,
			'post_status'      => 'publish',
			'has_password'     => false,
			'suppress_filters' => false,
			'numberposts'      => self::MAX_ITEMS,
		);
		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );

		if ( 'pick' === $mode ) {
			$ids = array_values( array_filter( array_map( 'absint', (array) $cfg['ids'] ) ) );
			if ( ! $ids ) {
				return array();
			}
			$args['post__in']    = $ids;
			$args['orderby']     = 'post__in';
			$args['numberposts'] = min( count( $ids ), self::MAX_ITEMS );
			return get_posts( $args );
		}

		if ( 'latest' === $mode ) {
			$args['numberposts'] = max( 1, min( self::MAX_ITEMS, (int) $cfg['count'] ) );
			$args['orderby']     = 'date';
			$args['order']       = 'DESC';
			return get_posts( $args );
		}

		if ( 'auto' === $mode && 'page' === $post_type ) {
			$args['post_parent'] = 0;
			$args['numberposts'] = 15;
		}
		$args['orderby'] = array(
			'menu_order' => 'ASC',
			'title'      => 'ASC',
		);
		$items = get_posts( $args );

		if ( 'page' === $post_type ) {
			$front = (int) get_option( 'page_on_front' );
			$skip  = self::utility_page_ids();
			$items = array_values(
				array_filter(
					$items,
					function ( $p ) use ( $privacy, $skip ) {
						return $p->ID !== $privacy && ! in_array( $p->ID, $skip, true );
					}
				)
			);
			// The front page first, when the site uses one.
			usort(
				$items,
				function ( $a, $b ) use ( $front ) {
					return (int) ( $b->ID === $front ) - (int) ( $a->ID === $front );
				}
			);
		}
		return $items;
	}

	/**
	 * Pages that only make sense mid-task (cart, checkout, account), left out of the automatic page list.
	 *
	 * @return int[]
	 */
	public static function utility_page_ids() {
		$ids = array();
		foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $option ) {
			$ids[] = (int) get_option( $option );
		}
		/**
		 * Filters the page IDs left out of the automatic page list.
		 *
		 * @param int[] $ids Page IDs.
		 */
		return array_values( array_filter( array_map( 'intval', (array) apply_filters( 'llms_ledger_utility_page_ids', $ids ) ) ) );
	}

	/**
	 * Items to offer as tick boxes: everything for small types, the newest 200 otherwise.
	 *
	 * @param array $source Source.
	 * @return WP_Post[]
	 */
	public static function choices( array $source ) {
		if ( '' === $source['post_type'] ) {
			return array();
		}
		$args = array(
			'post_type'        => $source['post_type'],
			'post_status'      => 'publish',
			'has_password'     => false,
			'suppress_filters' => false,
			'numberposts'      => 200,
		);
		if ( is_post_type_hierarchical( $source['post_type'] ) ) {
			$args['orderby'] = array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			);
		}
		$items = get_posts( $args );
		if ( 'page' === $source['post_type'] ) {
			$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
			$items   = array_values(
				array_filter(
					$items,
					function ( $p ) use ( $privacy ) {
						return $p->ID !== $privacy;
					}
				)
			);
		}
		return $items;
	}

	/**
	 * IDs the guided setup ticks for a source: the saved choice, else what the current mode lists.
	 *
	 * @param array $source   Source.
	 * @param array $settings Plugin settings.
	 * @return int[]
	 */
	public static function ticked( array $source, array $settings ) {
		$cfg = self::config( $source, $settings );
		if ( 'pick' === $cfg['mode'] ) {
			return array_map( 'intval', (array) $cfg['ids'] );
		}
		if ( 'off' === $cfg['mode'] ) {
			return array();
		}
		$ids = array();
		foreach ( self::items( $source, $settings ) as $item ) {
			if ( $item instanceof WP_Post ) {
				$ids[] = $item->ID;
			}
		}
		// Keep the guided setup's suggestion short for pages.
		return 'page' === $source['key'] && 'auto' === $cfg['mode'] ? array_slice( $ids, 0, 6 ) : $ids;
	}

	/**
	 * Sanitizes posted source settings.
	 *
	 * @param mixed $input Raw `sources` array.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out = array();
		if ( ! is_array( $input ) ) {
			return $out;
		}
		$sources = self::all();
		foreach ( $input as $key => $cfg ) {
			$key = sanitize_key( $key );
			if ( ! isset( $sources[ $key ] ) || ! is_array( $cfg ) ) {
				continue;
			}
			$modes       = self::modes( $sources[ $key ] );
			$mode        = isset( $cfg['mode'] ) ? sanitize_key( $cfg['mode'] ) : $sources[ $key ]['default'];
			$out[ $key ] = array(
				'mode'    => isset( $modes[ $mode ] ) ? $mode : $sources[ $key ]['default'],
				'ids'     => isset( $cfg['ids'] ) && is_array( $cfg['ids'] ) ? array_values( array_filter( array_map( 'absint', $cfg['ids'] ) ) ) : array(),
				'count'   => isset( $cfg['count'] ) ? max( 1, min( self::MAX_ITEMS, absint( $cfg['count'] ) ) ) : 10,
				'heading' => isset( $cfg['heading'] ) ? sanitize_text_field( $cfg['heading'] ) : '',
			);
		}
		return $out;
	}
}

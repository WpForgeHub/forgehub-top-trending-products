<?php
/**
 * Settings repository and sanitizer for ForgeHub Top Trending Products.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_TTP_Settings {

	const OPTION_KEY = 'wpfh_ttp_settings';

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'ranking_mode'         => 'auto',
			'limit'                => 4,
			'category_slugs'       => '',
			'pinned_product_ids'   => array(),
			'excluded_product_ids' => array(),
			'hide_out_of_stock'    => 1,
			'track_views'          => 1,
			'cache_minutes'        => 15,
			'heading'              => __( 'Top Trending Products', 'forgehub-top-trending-products' ),
			'subheading'           => '',
			'badge_label'          => __( 'Trending', 'forgehub-top-trending-products' ),
			'layout'               => 'sidebar-list',
			'columns'              => 3,
			'color_scheme'         => 'dark',
			'bg_color'             => '#0f172a',
			'surface_color'        => '#1e293b',
			'text_color'           => '#f8fafc',
			'muted_color'          => '#cbd5e1',
			'accent_color'         => '#38bdf8',
			'border_radius'        => 14,
			'show_rank_badge'      => 1,
			'show_thumbnail'       => 1,
			'show_price'           => 1,
			'show_rating'          => 1,
			'show_excerpt'         => 0,
			'show_cta'             => 1,
			'cta_text'             => __( 'Explore', 'forgehub-top-trending-products' ),
			'empty_behavior'       => 'hide',
			'custom_css'           => '',
		);
	}

	/**
	 * Return all merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Return a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Optional fallback default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Sanitize a list of positive integer IDs (array or comma-separated string).
	 *
	 * @param mixed $value Raw ID list.
	 * @return int[]
	 */
	public static function sanitize_id_list( $value ) {
		if ( is_string( $value ) ) {
			$parts = explode( ',', $value );
		} elseif ( is_array( $value ) ) {
			$parts = $value;
		} else {
			return array();
		}

		$clean = array();
		foreach ( $parts as $item ) {
			$id = absint( trim( (string) $item ) );
			if ( $id > 0 && ! in_array( $id, $clean, true ) ) {
				$clean[] = $id;
			}
		}
		return $clean;
	}

	/**
	 * Sanitize incoming settings array.
	 *
	 * @param array $raw Raw submitted data.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$d = self::defaults();

		$allowed_modes   = array( 'auto', 'sales', 'views', 'rating', 'newest', 'manual' );
		$allowed_layouts = array( 'sidebar-list', 'cards-grid', 'compact-pills' );
		$allowed_schemes = array( 'dark', 'light', 'custom' );
		$allowed_empty   = array( 'hide', 'message' );

		$ranking_mode = isset( $raw['ranking_mode'] ) ? sanitize_key( $raw['ranking_mode'] ) : $d['ranking_mode'];
		if ( ! in_array( $ranking_mode, $allowed_modes, true ) ) {
			$ranking_mode = $d['ranking_mode'];
		}

		$layout = isset( $raw['layout'] ) ? sanitize_key( $raw['layout'] ) : $d['layout'];
		if ( ! in_array( $layout, $allowed_layouts, true ) ) {
			$layout = $d['layout'];
		}

		$color_scheme = isset( $raw['color_scheme'] ) ? sanitize_key( $raw['color_scheme'] ) : $d['color_scheme'];
		if ( ! in_array( $color_scheme, $allowed_schemes, true ) ) {
			$color_scheme = $d['color_scheme'];
		}

		$empty_behavior = isset( $raw['empty_behavior'] ) ? sanitize_key( $raw['empty_behavior'] ) : $d['empty_behavior'];
		if ( ! in_array( $empty_behavior, $allowed_empty, true ) ) {
			$empty_behavior = $d['empty_behavior'];
		}

		$hex = static function ( $val, $fallback ) {
			$c = sanitize_hex_color( (string) $val );
			return $c ? $c : $fallback;
		};

		return array(
			'ranking_mode'         => $ranking_mode,
			'limit'                => max( 1, min( 20, absint( $raw['limit'] ?? $d['limit'] ) ) ),
			'category_slugs'       => sanitize_text_field( (string) ( $raw['category_slugs'] ?? '' ) ),
			'pinned_product_ids'   => self::sanitize_id_list( $raw['pinned_product_ids'] ?? array() ),
			'excluded_product_ids' => self::sanitize_id_list( $raw['excluded_product_ids'] ?? array() ),
			'hide_out_of_stock'    => ! empty( $raw['hide_out_of_stock'] ) ? 1 : 0,
			'track_views'          => ! empty( $raw['track_views'] ) ? 1 : 0,
			'cache_minutes'        => min( 1440, absint( $raw['cache_minutes'] ?? $d['cache_minutes'] ) ),
			'heading'              => sanitize_text_field( (string) ( $raw['heading'] ?? $d['heading'] ) ),
			'subheading'           => sanitize_text_field( (string) ( $raw['subheading'] ?? '' ) ),
			'badge_label'          => sanitize_text_field( (string) ( $raw['badge_label'] ?? '' ) ),
			'layout'               => $layout,
			'columns'              => max( 1, min( 4, absint( $raw['columns'] ?? $d['columns'] ) ) ),
			'color_scheme'         => $color_scheme,
			'bg_color'             => $hex( $raw['bg_color'] ?? $d['bg_color'], $d['bg_color'] ),
			'surface_color'        => $hex( $raw['surface_color'] ?? $d['surface_color'], $d['surface_color'] ),
			'text_color'           => $hex( $raw['text_color'] ?? $d['text_color'], $d['text_color'] ),
			'muted_color'          => $hex( $raw['muted_color'] ?? $d['muted_color'], $d['muted_color'] ),
			'accent_color'         => $hex( $raw['accent_color'] ?? $d['accent_color'], $d['accent_color'] ),
			'border_radius'        => min( 32, absint( $raw['border_radius'] ?? $d['border_radius'] ) ),
			'show_rank_badge'      => ! empty( $raw['show_rank_badge'] ) ? 1 : 0,
			'show_thumbnail'       => ! empty( $raw['show_thumbnail'] ) ? 1 : 0,
			'show_price'           => ! empty( $raw['show_price'] ) ? 1 : 0,
			'show_rating'          => ! empty( $raw['show_rating'] ) ? 1 : 0,
			'show_excerpt'         => ! empty( $raw['show_excerpt'] ) ? 1 : 0,
			'show_cta'             => ! empty( $raw['show_cta'] ) ? 1 : 0,
			'cta_text'             => sanitize_text_field( (string) ( $raw['cta_text'] ?? $d['cta_text'] ) ),
			'empty_behavior'       => $empty_behavior,
			'custom_css'           => wp_strip_all_tags( (string) ( $raw['custom_css'] ?? '' ) ),
		);
	}
}

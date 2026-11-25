<?php
/**
 * Generic WooCommerce trending product scoring & caching engine.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_TTP_Engine {

	/**
	 * Post meta key for lightweight view counter.
	 */
	const VIEWS_META_KEY = '_wpfh_ttp_views';

	/**
	 * Option key for cache-busting version salt.
	 */
	const CACHE_VERSION_OPTION = 'wpfh_ttp_cache_version';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TTP_Engine|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TTP_Engine
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_track_product_view' ) );
		add_action( 'save_post_product', array( $this, 'bump_cache_version' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'bump_cache_version' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'bump_cache_version' ) );
	}

	/**
	 * Increment view count on single product visits.
	 *
	 * @return void
	 */
	public function maybe_track_product_view() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( ! is_singular( 'product' ) ) {
			return;
		}
		if ( ! WPFH_TTP_Settings::get( 'track_views', 1 ) ) {
			return;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' !== $ua && preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|lighthouse|headless/i', $ua ) ) {
			return;
		}

		$product_id = get_queried_object_id();
		if ( $product_id <= 0 ) {
			return;
		}

		$views = (int) get_post_meta( $product_id, self::VIEWS_META_KEY, true );
		update_post_meta( $product_id, self::VIEWS_META_KEY, $views + 1 );

		/**
		 * Fires after a product view is recorded.
		 *
		 * @param int $product_id Viewed product ID.
		 */
		do_action( 'wpfh_ttp_product_viewed', $product_id );
	}

	/**
	 * Invalidate cached trending queries.
	 *
	 * @return void
	 */
	public function bump_cache_version() {
		update_option( self::CACHE_VERSION_OPTION, (string) time(), false );
	}

	/**
	 * Resolve ranked trending products for given arguments.
	 *
	 * @param array $args Override arguments.
	 * @return array List of arrays: [ 'product' => WC_Product, 'score' => float, 'pinned' => bool, 'sales' => int, 'views' => int ].
	 */
	public function get_trending_products( $args = array() ) {
		if ( ! function_exists( 'wc_get_products' ) || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$settings = WPFH_TTP_Settings::get_all();
		$opts     = wp_parse_args( $args, $settings );

		$limit        = max( 1, min( 20, absint( $opts['limit'] ) ) );
		$mode         = sanitize_key( $opts['ranking_mode'] );
		$pinned_ids   = WPFH_TTP_Settings::sanitize_id_list( $opts['pinned_product_ids'] );
		$excluded_ids = WPFH_TTP_Settings::sanitize_id_list( $opts['excluded_product_ids'] );
		$hide_oos     = ! empty( $opts['hide_out_of_stock'] );
		$cache_mins   = absint( $opts['cache_minutes'] );
		$cat_slugs    = array();

		if ( ! empty( $opts['category_slugs'] ) ) {
			if ( is_string( $opts['category_slugs'] ) ) {
				$cat_slugs = array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', $opts['category_slugs'] ) ) ) );
			} elseif ( is_array( $opts['category_slugs'] ) ) {
				$cat_slugs = array_filter( array_map( 'sanitize_title', $opts['category_slugs'] ) );
			}
		}

		$context = array(
			'limit'        => $limit,
			'mode'         => $mode,
			'pinned_ids'   => $pinned_ids,
			'excluded_ids' => $excluded_ids,
			'category'     => $cat_slugs,
			'hide_oos'     => $hide_oos,
			'post_id'      => get_the_ID() ? (int) get_the_ID() : 0,
		);

		/**
		 * Allow extensions (e.g. Pro category-aware boost) to adjust query context.
		 *
		 * @param array $context Query context.
		 */
		$context = apply_filters( 'wpfh_ttp_query_context', $context );

		$cache_ver = get_option( self::CACHE_VERSION_OPTION, '1' );
		$cache_key = 'wpfh_ttp_' . md5( wp_json_encode( $context ) . '|' . $cache_ver );

		$cached_items = ( $cache_mins > 0 && empty( $args['bypass_cache'] ) ) ? get_transient( $cache_key ) : false;
		if ( is_array( $cached_items ) ) {
			return $this->hydrate_cached_items( $cached_items );
		}

		$results  = array();
		$used_ids = array();

		// 1. Place manually pinned products first in exact order.
		foreach ( $context['pinned_ids'] as $pid ) {
			if ( count( $results ) >= $limit ) {
				break;
			}
			if ( in_array( $pid, $context['excluded_ids'], true ) ) {
				continue;
			}
			$product = wc_get_product( $pid );
			if ( ! $this->is_eligible_product( $product, $hide_oos ) ) {
				continue;
			}
			$metrics    = $this->compute_product_metrics( $product, $context );
			$results[]  = array(
				'product' => $product,
				'score'   => $metrics['score'],
				'sales'   => $metrics['sales'],
				'views'   => $metrics['views'],
				'pinned'  => true,
			);
			$used_ids[] = $pid;
		}

		// 2. Fill remaining slots dynamically unless mode is strictly 'manual'.
		$remaining = $limit - count( $results );
		if ( $remaining > 0 && 'manual' !== $mode ) {
			$exclude_all = array_values( array_unique( array_merge( $context['excluded_ids'], $used_ids ) ) );
			$candidates  = $this->query_candidates( $context );
			$scored      = array();

			foreach ( $candidates as $product ) {
				if ( ! $this->is_eligible_product( $product, $hide_oos ) ) {
					continue;
				}
				if ( in_array( $product->get_id(), $exclude_all, true ) ) {
					continue;
				}
				$metrics  = $this->compute_product_metrics( $product, $context );
				$scored[] = array(
					'product' => $product,
					'score'   => $metrics['score'],
					'sales'   => $metrics['sales'],
					'views'   => $metrics['views'],
					'pinned'  => false,
				);
			}

			usort(
				$scored,
				function ( $a, $b ) {
					if ( $a['score'] === $b['score'] ) {
						return $b['product']->get_id() <=> $a['product']->get_id();
					}
					return ( $b['score'] > $a['score'] ) ? 1 : -1;
				}
			);

			$results = array_merge( $results, array_slice( $scored, 0, $remaining ) );
		}

		if ( $cache_mins > 0 && empty( $args['bypass_cache'] ) ) {
			$compact = array();
			foreach ( $results as $row ) {
				$compact[] = array(
					'id'     => $row['product']->get_id(),
					'score'  => $row['score'],
					'sales'  => $row['sales'],
					'views'  => $row['views'],
					'pinned' => $row['pinned'],
				);
			}
			set_transient( $cache_key, $compact, $cache_mins * MINUTE_IN_SECONDS );
		}

		return $results;
	}

	/**
	 * Hydrate cached ID/metric rows back into WC_Product objects.
	 *
	 * @param array $rows Compact cached rows.
	 * @return array
	 */
	private function hydrate_cached_items( $rows ) {
		$hydrated = array();
		foreach ( $rows as $row ) {
			if ( empty( $row['id'] ) ) {
				continue;
			}
			$product = wc_get_product( absint( $row['id'] ) );
			if ( ! $product || 'publish' !== $product->get_status() ) {
				continue;
			}
			$hydrated[] = array(
				'product' => $product,
				'score'   => isset( $row['score'] ) ? (float) $row['score'] : 0.0,
				'sales'   => isset( $row['sales'] ) ? (int) $row['sales'] : 0,
				'views'   => isset( $row['views'] ) ? (int) $row['views'] : 0,
				'pinned'  => ! empty( $row['pinned'] ),
			);
		}
		return $hydrated;
	}

	/**
	 * Query candidate published WooCommerce products.
	 *
	 * @param array $context Query context.
	 * @return array Array of WC_Product instances.
	 */
	private function query_candidates( $context ) {
		$query_args = array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'limit'      => 60,
			'return'     => 'objects',
		);

		if ( ! empty( $context['category'] ) ) {
			$query_args['category'] = $context['category'];
		}
		if ( ! empty( $context['hide_oos'] ) ) {
			$query_args['stock_status'] = 'instock';
		}

		switch ( $context['mode'] ) {
			case 'newest':
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'DESC';
				break;
			default:
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'DESC';
				break;
		}

		$products = wc_get_products( $query_args );
		return is_array( $products ) ? $products : array();
	}

	/**
	 * Verify product is published, visible, and in stock if required.
	 *
	 * @param WC_Product|false|null $product  Product object.
	 * @param bool                  $hide_oos Whether to exclude out-of-stock products.
	 * @return bool
	 */
	private function is_eligible_product( $product, $hide_oos ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}
		if ( 'publish' !== $product->get_status() ) {
			return false;
		}
		if ( $hide_oos && ! $product->is_in_stock() ) {
			return false;
		}
		return true;
	}

	/**
	 * Calculate generic trend score for a product.
	 *
	 * @param WC_Product $product Product object.
	 * @param array      $context Query context.
	 * @return array{score: float, sales: int, views: int}
	 */
	public function compute_product_metrics( $product, $context ) {
		$product_id = $product->get_id();
		$sales      = (int) $product->get_total_sales();
		$views      = (int) get_post_meta( $product_id, self::VIEWS_META_KEY, true );
		$avg_rating = (float) $product->get_average_rating();
		$rev_count  = (int) $product->get_review_count();
		$featured   = $product->is_featured() ? 1 : 0;

		$created_ts  = $product->get_date_created() ? $product->get_date_created()->getTimestamp() : 0;
		$days_old    = $created_ts > 0 ? max( 0, ( time() - $created_ts ) / DAY_IN_SECONDS ) : 365;
		$recency_pts = ( $days_old <= 30 ) ? round( ( 30 - $days_old ) * 0.4, 2 ) : 0.0;

		switch ( $context['mode'] ) {
			case 'sales':
				$score = (float) $sales;
				break;
			case 'views':
				$score = (float) $views;
				break;
			case 'rating':
				$score = round( ( $avg_rating * 20 ) + ( $rev_count * 2 ), 2 );
				break;
			case 'newest':
				$score = (float) $created_ts;
				break;
			case 'auto':
			default:
				$score = round(
					( $sales * 10.0 )
					+ ( $views * 0.5 )
					+ ( $avg_rating * max( 1, $rev_count ) * 4.0 )
					+ ( $featured * 15.0 )
					+ $recency_pts,
					2
				);
				break;
		}

		/**
		 * Filter the computed trend score for a product.
		 *
		 * @param float      $score   Base trend score.
		 * @param WC_Product $product WooCommerce product.
		 * @param array      $context Query context.
		 */
		$score = (float) apply_filters( 'wpfh_ttp_product_trend_score', $score, $product, $context );

		return array(
			'score' => round( $score, 2 ),
			'sales' => $sales,
			'views' => $views,
		);
	}
}

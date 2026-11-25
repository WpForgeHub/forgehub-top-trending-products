<?php
/**
 * Pro Module for ForgeHub Top Trending Products.
 *
 * Adds rolling time-window velocity (7/14/30 days), custom score weights,
 * REST click-through tracking, and category-aware auto-boost on blog posts.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_TTP_Pro {

	/**
	 * Pro option key.
	 */
	const PRO_OPTION_KEY = 'wpfh_ttp_pro_settings';

	/**
	 * Daily view buckets post meta key.
	 */
	const DAILY_VIEWS_META = '_wpfh_ttp_daily_views';

	/**
	 * Click-through count post meta key.
	 */
	const CLICKS_META = '_wpfh_ttp_clicks';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TTP_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TTP_Pro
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
		add_action( 'wpfh_ttp_product_viewed', array( $this, 'record_daily_view' ) );
		add_filter( 'wpfh_ttp_product_trend_score', array( $this, 'apply_pro_score' ), 10, 3 );
		add_action( 'wpfh_ttp_admin_pro_section', array( $this, 'render_admin_pro_section' ) );
		add_action( 'wpfh_ttp_after_save_settings', array( $this, 'save_pro_settings' ) );
		add_action( 'wpfh_ttp_enqueue_front_assets', array( $this, 'enqueue_click_tracker' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Return Pro default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'window_days'        => 14,
			'weight_sales'       => 10.0,
			'weight_views'       => 1.5,
			'weight_clicks'      => 3.0,
			'weight_rating'      => 4.0,
			'auto_category_boost'=> 1,
			'track_clicks'       => 1,
		);
	}

	/**
	 * Get merged Pro settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$saved = get_option( self::PRO_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Record a daily view bucket (keeps last 30 days).
	 *
	 * @param int $product_id Viewed product ID.
	 * @return void
	 */
	public function record_daily_view( $product_id ) {
		$today   = gmdate( 'Y-m-d' );
		$buckets = get_post_meta( $product_id, self::DAILY_VIEWS_META, true );
		if ( ! is_array( $buckets ) ) {
			$buckets = array();
		}

		$buckets[ $today ] = isset( $buckets[ $today ] ) ? (int) $buckets[ $today ] + 1 : 1;

		$cutoff = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
		foreach ( array_keys( $buckets ) as $day ) {
			if ( $day < $cutoff ) {
				unset( $buckets[ $day ] );
			}
		}

		update_post_meta( $product_id, self::DAILY_VIEWS_META, $buckets );
	}

	/**
	 * Apply Pro rolling window velocity, custom weights, click-throughs, and category boost.
	 *
	 * @param float      $score   Base score.
	 * @param WC_Product $product Product object.
	 * @param array      $context Query context.
	 * @return float
	 */
	public function apply_pro_score( $score, $product, $context ) {
		if ( 'auto' !== ( $context['mode'] ?? 'auto' ) ) {
			return $score;
		}

		$pro        = self::get_settings();
		$product_id = $product->get_id();
		$window     = max( 1, min( 90, absint( $pro['window_days'] ) ) );

		$recent_views = $this->get_window_views( $product_id, $window );
		$clicks       = (int) get_post_meta( $product_id, self::CLICKS_META, true );
		$sales        = (int) $product->get_total_sales();
		$avg_rating   = (float) $product->get_average_rating();
		$rev_count    = (int) $product->get_review_count();
		$featured     = $product->is_featured() ? 15.0 : 0.0;

		$weighted = ( $sales * (float) $pro['weight_sales'] )
			+ ( $recent_views * (float) $pro['weight_views'] )
			+ ( $clicks * (float) $pro['weight_clicks'] )
			+ ( $avg_rating * max( 1, $rev_count ) * (float) $pro['weight_rating'] )
			+ $featured;

		// Category-aware boost when displayed on a single blog post.
		if ( ! empty( $pro['auto_category_boost'] ) && ! empty( $context['post_id'] ) ) {
			$post_terms = wp_get_post_terms( (int) $context['post_id'], array( 'category', 'post_tag' ), array( 'fields' => 'slugs' ) );
			$prod_terms = wp_get_post_terms( $product_id, array( 'product_cat', 'product_tag' ), array( 'fields' => 'slugs' ) );
			if ( is_array( $post_terms ) && is_array( $prod_terms ) ) {
				$overlap = array_intersect( $post_terms, $prod_terms );
				if ( ! empty( $overlap ) ) {
					$weighted += count( $overlap ) * 25.0;
				}
			}
		}

		return round( $weighted, 2 );
	}

	/**
	 * Sum daily views within the rolling window.
	 *
	 * @param int $product_id  Product ID.
	 * @param int $window_days Rolling window in days.
	 * @return int
	 */
	private function get_window_views( $product_id, $window_days ) {
		$buckets = get_post_meta( $product_id, self::DAILY_VIEWS_META, true );
		if ( ! is_array( $buckets ) || empty( $buckets ) ) {
			return (int) get_post_meta( $product_id, WPFH_TTP_Engine::VIEWS_META_KEY, true );
		}

		$cutoff = gmdate( 'Y-m-d', strtotime( '-' . $window_days . ' days' ) );
		$sum    = 0;
		foreach ( $buckets as $day => $count ) {
			if ( $day >= $cutoff ) {
				$sum += (int) $count;
			}
		}
		return $sum;
	}

	/**
	 * Register REST endpoint for click-through tracking.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route(
			'wpfh-ttp/v1',
			'/click',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_click_event' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'product_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Record a product click from a trending widget.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_click_event( $request ) {
		$pro = self::get_settings();
		if ( empty( $pro['track_clicks'] ) ) {
			return new WP_REST_Response( array( 'tracked' => false ), 200 );
		}

		$product_id = absint( $request->get_param( 'product_id' ) );
		if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) ) {
			return new WP_REST_Response( array( 'tracked' => false ), 400 );
		}

		$clicks = (int) get_post_meta( $product_id, self::CLICKS_META, true );
		update_post_meta( $product_id, self::CLICKS_META, $clicks + 1 );

		return new WP_REST_Response( array( 'tracked' => true ), 200 );
	}

	/**
	 * Enqueue lightweight Pro click tracker script.
	 *
	 * @return void
	 */
	public function enqueue_click_tracker() {
		$pro = self::get_settings();
		if ( empty( $pro['track_clicks'] ) ) {
			return;
		}

		$js_path = WPFH_TTP_PATH . 'includes/pro/assets/pro-tracker.js';
		if ( ! file_exists( $js_path ) ) {
			return;
		}

		wp_enqueue_script(
			'wpfh-ttp-pro-tracker',
			WPFH_TTP_URL . 'includes/pro/assets/pro-tracker.js',
			array(),
			(string) filemtime( $js_path ),
			true
		);

		wp_localize_script(
			'wpfh-ttp-pro-tracker',
			'wpfhTtpTracker',
			array(
				'endpoint' => esc_url_raw( rest_url( 'wpfh-ttp/v1/click' ) ),
			)
		);
	}

	/**
	 * Save Pro settings when the main settings form is submitted.
	 *
	 * @return void
	 */
	public function save_pro_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['wpfh_ttp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpfh_ttp_nonce'] ) ), 'wpfh_ttp_save_settings_nonce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['wpfh_ttp_pro'] ) && is_array( $_POST['wpfh_ttp_pro'] ) ? wp_unslash( $_POST['wpfh_ttp_pro'] ) : array();
		$def = self::get_defaults();

		$clean = array(
			'window_days'         => isset( $raw['window_days'] ) ? max( 1, min( 90, absint( $raw['window_days'] ) ) ) : $def['window_days'],
			'weight_sales'        => isset( $raw['weight_sales'] ) ? max( 0.0, min( 100.0, (float) $raw['weight_sales'] ) ) : $def['weight_sales'],
			'weight_views'        => isset( $raw['weight_views'] ) ? max( 0.0, min( 100.0, (float) $raw['weight_views'] ) ) : $def['weight_views'],
			'weight_clicks'       => isset( $raw['weight_clicks'] ) ? max( 0.0, min( 100.0, (float) $raw['weight_clicks'] ) ) : $def['weight_clicks'],
			'weight_rating'       => isset( $raw['weight_rating'] ) ? max( 0.0, min( 100.0, (float) $raw['weight_rating'] ) ) : $def['weight_rating'],
			'auto_category_boost' => ! empty( $raw['auto_category_boost'] ) ? 1 : 0,
			'track_clicks'        => ! empty( $raw['track_clicks'] ) ? 1 : 0,
		);

		update_option( self::PRO_OPTION_KEY, $clean );
	}

	/**
	 * Render Pro settings card inside the admin page.
	 *
	 * @return void
	 */
	public function render_admin_pro_section() {
		$pro = self::get_settings();
		?>
		<div class="wpfh-ttp-card wpfh-ttp-card-pro">
			<h2><?php esc_html_e( '3. Pro Velocity, Weights & Click Analytics', 'forgehub-top-trending-products' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpfh_ttp_pro_window"><?php esc_html_e( 'Rolling Velocity Window (Days)', 'forgehub-top-trending-products' ); ?></label></th>
					<td>
						<select id="wpfh_ttp_pro_window" name="wpfh_ttp_pro[window_days]">
							<option value="7" <?php selected( $pro['window_days'], 7 ); ?>><?php esc_html_e( 'Last 7 Days', 'forgehub-top-trending-products' ); ?></option>
							<option value="14" <?php selected( $pro['window_days'], 14 ); ?>><?php esc_html_e( 'Last 14 Days', 'forgehub-top-trending-products' ); ?></option>
							<option value="30" <?php selected( $pro['window_days'], 30 ); ?>><?php esc_html_e( 'Last 30 Days', 'forgehub-top-trending-products' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Custom Score Weights', 'forgehub-top-trending-products' ); ?></th>
					<td>
						<div class="wpfh-ttp-weights-grid">
							<label><?php esc_html_e( 'Sales x', 'forgehub-top-trending-products' ); ?> <input type="number" step="0.5" min="0" max="100" name="wpfh_ttp_pro[weight_sales]" value="<?php echo esc_attr( (string) $pro['weight_sales'] ); ?>" class="small-text" /></label>
							<label><?php esc_html_e( 'Window Views x', 'forgehub-top-trending-products' ); ?> <input type="number" step="0.5" min="0" max="100" name="wpfh_ttp_pro[weight_views]" value="<?php echo esc_attr( (string) $pro['weight_views'] ); ?>" class="small-text" /></label>
							<label><?php esc_html_e( 'Widget Clicks x', 'forgehub-top-trending-products' ); ?> <input type="number" step="0.5" min="0" max="100" name="wpfh_ttp_pro[weight_clicks]" value="<?php echo esc_attr( (string) $pro['weight_clicks'] ); ?>" class="small-text" /></label>
							<label><?php esc_html_e( 'Rating x', 'forgehub-top-trending-products' ); ?> <input type="number" step="0.5" min="0" max="100" name="wpfh_ttp_pro[weight_rating]" value="<?php echo esc_attr( (string) $pro['weight_rating'] ); ?>" class="small-text" /></label>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Smart Boost & Analytics', 'forgehub-top-trending-products' ); ?></th>
					<td>
						<label><input type="checkbox" name="wpfh_ttp_pro[auto_category_boost]" value="1" <?php checked( $pro['auto_category_boost'], 1 ); ?> /> <?php esc_html_e( 'Boost trending products matching the current blog post category or tags', 'forgehub-top-trending-products' ); ?></label><br />
						<label><input type="checkbox" name="wpfh_ttp_pro[track_clicks]" value="1" <?php checked( $pro['track_clicks'], 1 ); ?> /> <?php esc_html_e( 'Track trending card click-throughs via lightweight REST beacon', 'forgehub-top-trending-products' ); ?></label>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}
}

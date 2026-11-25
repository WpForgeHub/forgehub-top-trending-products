<?php
/**
 * Admin settings page and live ranking preview for ForgeHub Top Trending Products.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_TTP_Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'forgehub-top-trending-products';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TTP_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TTP_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wpfh_ttp_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_wpfh_ttp_clear_cache', array( $this, 'handle_clear_cache' ) );
	}

	/**
	 * Register settings page under Settings menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'Top Trending Products', 'forgehub-top-trending-products' ),
			__( 'Top Trending Products', 'forgehub-top-trending-products' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin CSS & JS with filemtime cache busting.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		$css_path = WPFH_TTP_PATH . 'assets/css/admin.css';
		$js_path  = WPFH_TTP_PATH . 'assets/js/admin.js';

		wp_enqueue_style(
			'wpfh-ttp-admin',
			WPFH_TTP_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_TTP_VERSION
		);

		wp_enqueue_script(
			'wpfh-ttp-admin',
			WPFH_TTP_URL . 'assets/js/admin.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_TTP_VERSION,
			true
		);

		wp_localize_script(
			'wpfh-ttp-admin',
			'wpfhTtpAdmin',
			array(
				'copiedText' => __( 'Copied!', 'forgehub-top-trending-products' ),
				'copyText'   => __( 'Copy Shortcode', 'forgehub-top-trending-products' ),
				'upLabel'    => __( 'Move up', 'forgehub-top-trending-products' ),
				'downLabel'  => __( 'Move down', 'forgehub-top-trending-products' ),
				'removeText' => __( 'Remove', 'forgehub-top-trending-products' ),
			)
		);
	}

	/**
	 * Save plugin settings securely.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to modify these settings.', 'forgehub-top-trending-products' ) );
		}

		check_admin_referer( 'wpfh_ttp_save_settings_nonce', 'wpfh_ttp_nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw       = isset( $_POST['wpfh_ttp'] ) && is_array( $_POST['wpfh_ttp'] ) ? wp_unslash( $_POST['wpfh_ttp'] ) : array();
		$sanitized = WPFH_TTP_Settings::sanitize( $raw );

		update_option( WPFH_TTP_Settings::OPTION_KEY, $sanitized );
		WPFH_TTP_Engine::get_instance()->bump_cache_version();

		/**
		 * Allow Pro modules to save additional settings in the same form submit.
		 *
		 * @param array $sanitized Saved core settings.
		 */
		do_action( 'wpfh_ttp_after_save_settings', $sanitized );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => self::PAGE_SLUG,
					'wpfh_ttp_updated' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Clear cached rankings on demand.
	 *
	 * @return void
	 */
	public function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to clear the cache.', 'forgehub-top-trending-products' ) );
		}

		check_admin_referer( 'wpfh_ttp_clear_cache_nonce', 'wpfh_ttp_cache_nonce' );

		WPFH_TTP_Engine::get_instance()->bump_cache_version();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                  => self::PAGE_SLUG,
					'wpfh_ttp_cache_cleared' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render admin settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s            = WPFH_TTP_Settings::get_all();
		$all_products = $this->get_product_choices();
		$preview_rows = WPFH_TTP_Engine::get_instance()->get_trending_products( array( 'bypass_cache' => true ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$updated = isset( $_GET['wpfh_ttp_updated'] ) && '1' === $_GET['wpfh_ttp_updated'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cleared = isset( $_GET['wpfh_ttp_cache_cleared'] ) && '1' === $_GET['wpfh_ttp_cache_cleared'];
		?>
		<div class="wrap wpfh-ttp-admin-wrap">
			<div class="wpfh-ttp-admin-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub Top Trending Products', 'forgehub-top-trending-products' ); ?></h1>
					<p class="wpfh-ttp-admin-subtitle"><?php esc_html_e( 'Rank and showcase your top trending WooCommerce products in sidebars, blog posts, or landing pages.', 'forgehub-top-trending-products' ); ?></p>
				</div>
				<div class="wpfh-ttp-shortcode-box">
					<code id="wpfh-ttp-shortcode-code">[forgehub_trending_products]</code>
					<button type="button" class="button" id="wpfh-ttp-copy-shortcode"><?php esc_html_e( 'Copy Shortcode', 'forgehub-top-trending-products' ); ?></button>
				</div>
			</div>

			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved and trending cache refreshed.', 'forgehub-top-trending-products' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $cleared ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Trending products cache cleared.', 'forgehub-top-trending-products' ); ?></p></div>
			<?php endif; ?>

			<div class="wpfh-ttp-admin-grid">
				<div class="wpfh-ttp-admin-main">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="wpfh_ttp_save_settings" />
						<?php wp_nonce_field( 'wpfh_ttp_save_settings_nonce', 'wpfh_ttp_nonce' ); ?>

						<div class="wpfh-ttp-card">
							<h2><?php esc_html_e( '1. Ranking & Product Source', 'forgehub-top-trending-products' ); ?></h2>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wpfh_ttp_ranking_mode"><?php esc_html_e( 'Ranking Mode', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<select id="wpfh_ttp_ranking_mode" name="wpfh_ttp[ranking_mode]">
											<option value="auto" <?php selected( $s['ranking_mode'], 'auto' ); ?>><?php esc_html_e( 'Auto Trend Score (Sales + Views + Rating + Recency)', 'forgehub-top-trending-products' ); ?></option>
											<option value="sales" <?php selected( $s['ranking_mode'], 'sales' ); ?>><?php esc_html_e( 'Best Sellers (Total Sales)', 'forgehub-top-trending-products' ); ?></option>
											<option value="views" <?php selected( $s['ranking_mode'], 'views' ); ?>><?php esc_html_e( 'Most Viewed Products', 'forgehub-top-trending-products' ); ?></option>
											<option value="rating" <?php selected( $s['ranking_mode'], 'rating' ); ?>><?php esc_html_e( 'Top Rated Products', 'forgehub-top-trending-products' ); ?></option>
											<option value="newest" <?php selected( $s['ranking_mode'], 'newest' ); ?>><?php esc_html_e( 'Newest Products', 'forgehub-top-trending-products' ); ?></option>
											<option value="manual" <?php selected( $s['ranking_mode'], 'manual' ); ?>><?php esc_html_e( 'Manual Only (Pinned Products)', 'forgehub-top-trending-products' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_limit"><?php esc_html_e( 'Number of Products', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<input type="number" id="wpfh_ttp_limit" name="wpfh_ttp[limit]" min="1" max="20" value="<?php echo esc_attr( (string) $s['limit'] ); ?>" class="small-text" />
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_category_slugs"><?php esc_html_e( 'Filter by Category Slugs', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<input type="text" id="wpfh_ttp_category_slugs" name="wpfh_ttp[category_slugs]" value="<?php echo esc_attr( $s['category_slugs'] ); ?>" class="regular-text" placeholder="plugins, themes" />
										<p class="description"><?php esc_html_e( 'Optional comma-separated WooCommerce product category slugs. Leave empty to include all categories.', 'forgehub-top-trending-products' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Pinned Products (Always First)', 'forgehub-top-trending-products' ); ?></th>
									<td>
										<div class="wpfh-ttp-picker-row">
											<select id="wpfh-ttp-pin-select">
												<option value=""><?php esc_html_e( 'Select a product to pin...', 'forgehub-top-trending-products' ); ?></option>
												<?php foreach ( $all_products as $pid => $pname ) : ?>
													<option value="<?php echo esc_attr( (string) $pid ); ?>"><?php echo esc_html( $pname ); ?></option>
												<?php endforeach; ?>
											</select>
											<button type="button" class="button" id="wpfh-ttp-add-pin"><?php esc_html_e( 'Pin Product', 'forgehub-top-trending-products' ); ?></button>
										</div>
										<ul id="wpfh-ttp-pinned-list" class="wpfh-ttp-pinned-list">
											<?php foreach ( $s['pinned_product_ids'] as $pid ) : ?>
												<?php
												$label = isset( $all_products[ $pid ] ) ? $all_products[ $pid ] : '#' . $pid;
												?>
												<li data-id="<?php echo esc_attr( (string) $pid ); ?>">
													<span class="wpfh-ttp-pin-label"><?php echo esc_html( $label ); ?></span>
													<span class="wpfh-ttp-pin-actions">
														<button type="button" class="button-link wpfh-ttp-move-up" aria-label="<?php esc_attr_e( 'Move up', 'forgehub-top-trending-products' ); ?>">&uarr;</button>
														<button type="button" class="button-link wpfh-ttp-move-down" aria-label="<?php esc_attr_e( 'Move down', 'forgehub-top-trending-products' ); ?>">&darr;</button>
														<button type="button" class="button-link wpfh-ttp-remove-pin"><?php esc_html_e( 'Remove', 'forgehub-top-trending-products' ); ?></button>
													</span>
													<input type="hidden" name="wpfh_ttp[pinned_product_ids][]" value="<?php echo esc_attr( (string) $pid ); ?>" />
												</li>
											<?php endforeach; ?>
										</ul>
										<p class="description"><?php esc_html_e( 'Pinned products always appear at the top in this exact order before automatic trending slots.', 'forgehub-top-trending-products' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_excluded"><?php esc_html_e( 'Excluded Product IDs', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<input type="text" id="wpfh_ttp_excluded" name="wpfh_ttp[excluded_product_ids]" value="<?php echo esc_attr( implode( ', ', $s['excluded_product_ids'] ) ); ?>" class="regular-text" placeholder="12, 45" />
										<p class="description"><?php esc_html_e( 'Comma-separated product IDs to never show in trending lists.', 'forgehub-top-trending-products' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Tracking & Cache', 'forgehub-top-trending-products' ); ?></th>
									<td>
										<label><input type="checkbox" name="wpfh_ttp[hide_out_of_stock]" value="1" <?php checked( $s['hide_out_of_stock'], 1 ); ?> /> <?php esc_html_e( 'Hide out-of-stock products', 'forgehub-top-trending-products' ); ?></label><br />
										<label><input type="checkbox" name="wpfh_ttp[track_views]" value="1" <?php checked( $s['track_views'], 1 ); ?> /> <?php esc_html_e( 'Track product page views for trend scoring', 'forgehub-top-trending-products' ); ?></label><br />
										<label for="wpfh_ttp_cache_minutes" style="display:inline-block;margin-top:8px;">
											<?php esc_html_e( 'Cache duration (minutes):', 'forgehub-top-trending-products' ); ?>
											<input type="number" id="wpfh_ttp_cache_minutes" name="wpfh_ttp[cache_minutes]" min="0" max="1440" value="<?php echo esc_attr( (string) $s['cache_minutes'] ); ?>" class="small-text" />
										</label>
									</td>
								</tr>
							</table>
						</div>

						<div class="wpfh-ttp-card">
							<h2><?php esc_html_e( '2. Display & Design Controls', 'forgehub-top-trending-products' ); ?></h2>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wpfh_ttp_heading"><?php esc_html_e( 'Widget Heading', 'forgehub-top-trending-products' ); ?></label></th>
									<td><input type="text" id="wpfh_ttp_heading" name="wpfh_ttp[heading]" value="<?php echo esc_attr( $s['heading'] ); ?>" class="regular-text" /></td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_subheading"><?php esc_html_e( 'Subheading', 'forgehub-top-trending-products' ); ?></label></th>
									<td><input type="text" id="wpfh_ttp_subheading" name="wpfh_ttp[subheading]" value="<?php echo esc_attr( $s['subheading'] ); ?>" class="regular-text" /></td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_badge_label"><?php esc_html_e( 'Top Badge Label', 'forgehub-top-trending-products' ); ?></label></th>
									<td><input type="text" id="wpfh_ttp_badge_label" name="wpfh_ttp[badge_label]" value="<?php echo esc_attr( $s['badge_label'] ); ?>" class="regular-text" /></td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_layout"><?php esc_html_e( 'Layout', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<select id="wpfh_ttp_layout" name="wpfh_ttp[layout]">
											<option value="sidebar-list" <?php selected( $s['layout'], 'sidebar-list' ); ?>><?php esc_html_e( 'Sidebar List (Ideal for Blog Sidebars)', 'forgehub-top-trending-products' ); ?></option>
											<option value="cards-grid" <?php selected( $s['layout'], 'cards-grid' ); ?>><?php esc_html_e( 'Cards Grid (Full-Width / Content Sections)', 'forgehub-top-trending-products' ); ?></option>
											<option value="compact-pills" <?php selected( $s['layout'], 'compact-pills' ); ?>><?php esc_html_e( 'Compact Pills (Minimal Links)', 'forgehub-top-trending-products' ); ?></option>
										</select>
										<label for="wpfh_ttp_columns" style="margin-left:12px;">
											<?php esc_html_e( 'Grid Columns:', 'forgehub-top-trending-products' ); ?>
											<select id="wpfh_ttp_columns" name="wpfh_ttp[columns]">
												<?php for ( $c = 1; $c <= 4; $c++ ) : ?>
													<option value="<?php echo esc_attr( (string) $c ); ?>" <?php selected( $s['columns'], $c ); ?>><?php echo esc_html( (string) $c ); ?></option>
												<?php endfor; ?>
											</select>
										</label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_color_scheme"><?php esc_html_e( 'Color Scheme', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<select id="wpfh_ttp_color_scheme" name="wpfh_ttp[color_scheme]">
											<option value="dark" <?php selected( $s['color_scheme'], 'dark' ); ?>><?php esc_html_e( 'Dark Slate (High Contrast)', 'forgehub-top-trending-products' ); ?></option>
											<option value="light" <?php selected( $s['color_scheme'], 'light' ); ?>><?php esc_html_e( 'Clean Light (High Contrast)', 'forgehub-top-trending-products' ); ?></option>
											<option value="custom" <?php selected( $s['color_scheme'], 'custom' ); ?>><?php esc_html_e( 'Custom Palette', 'forgehub-top-trending-products' ); ?></option>
										</select>
									</td>
								</tr>
								<tr class="wpfh-ttp-custom-colors-row" <?php echo ( 'custom' !== $s['color_scheme'] ) ? 'style="display:none;"' : ''; ?>>
									<th scope="row"><?php esc_html_e( 'Custom Colors', 'forgehub-top-trending-products' ); ?></th>
									<td>
										<div class="wpfh-ttp-color-grid">
											<label><span><?php esc_html_e( 'Card Background', 'forgehub-top-trending-products' ); ?></span><input type="color" name="wpfh_ttp[bg_color]" value="<?php echo esc_attr( $s['bg_color'] ); ?>" /></label>
											<label><span><?php esc_html_e( 'Item Surface', 'forgehub-top-trending-products' ); ?></span><input type="color" name="wpfh_ttp[surface_color]" value="<?php echo esc_attr( $s['surface_color'] ); ?>" /></label>
											<label><span><?php esc_html_e( 'Primary Text', 'forgehub-top-trending-products' ); ?></span><input type="color" name="wpfh_ttp[text_color]" value="<?php echo esc_attr( $s['text_color'] ); ?>" /></label>
											<label><span><?php esc_html_e( 'Muted Text', 'forgehub-top-trending-products' ); ?></span><input type="color" name="wpfh_ttp[muted_color]" value="<?php echo esc_attr( $s['muted_color'] ); ?>" /></label>
											<label><span><?php esc_html_e( 'Accent', 'forgehub-top-trending-products' ); ?></span><input type="color" name="wpfh_ttp[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" /></label>
										</div>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_border_radius"><?php esc_html_e( 'Border Radius (px)', 'forgehub-top-trending-products' ); ?></label></th>
									<td><input type="number" id="wpfh_ttp_border_radius" name="wpfh_ttp[border_radius]" min="0" max="32" value="<?php echo esc_attr( (string) $s['border_radius'] ); ?>" class="small-text" /></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Visible Elements', 'forgehub-top-trending-products' ); ?></th>
									<td>
										<label><input type="checkbox" name="wpfh_ttp[show_rank_badge]" value="1" <?php checked( $s['show_rank_badge'], 1 ); ?> /> <?php esc_html_e( 'Show #1, #2 rank badges', 'forgehub-top-trending-products' ); ?></label><br />
										<label><input type="checkbox" name="wpfh_ttp[show_thumbnail]" value="1" <?php checked( $s['show_thumbnail'], 1 ); ?> /> <?php esc_html_e( 'Show product thumbnails', 'forgehub-top-trending-products' ); ?></label><br />
										<label><input type="checkbox" name="wpfh_ttp[show_price]" value="1" <?php checked( $s['show_price'], 1 ); ?> /> <?php esc_html_e( 'Show price', 'forgehub-top-trending-products' ); ?></label><br />
										<label><input type="checkbox" name="wpfh_ttp[show_rating]" value="1" <?php checked( $s['show_rating'], 1 ); ?> /> <?php esc_html_e( 'Show star rating', 'forgehub-top-trending-products' ); ?></label><br />
										<label><input type="checkbox" name="wpfh_ttp[show_excerpt]" value="1" <?php checked( $s['show_excerpt'], 1 ); ?> /> <?php esc_html_e( 'Show short description excerpt', 'forgehub-top-trending-products' ); ?></label><br />
										<label><input type="checkbox" name="wpfh_ttp[show_cta]" value="1" <?php checked( $s['show_cta'], 1 ); ?> /> <?php esc_html_e( 'Show CTA link', 'forgehub-top-trending-products' ); ?></label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_cta_text"><?php esc_html_e( 'CTA Button Label', 'forgehub-top-trending-products' ); ?></label></th>
									<td><input type="text" id="wpfh_ttp_cta_text" name="wpfh_ttp[cta_text]" value="<?php echo esc_attr( $s['cta_text'] ); ?>" class="regular-text" /></td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_empty_behavior"><?php esc_html_e( 'When No Products Match', 'forgehub-top-trending-products' ); ?></label></th>
									<td>
										<select id="wpfh_ttp_empty_behavior" name="wpfh_ttp[empty_behavior]">
											<option value="hide" <?php selected( $s['empty_behavior'], 'hide' ); ?>><?php esc_html_e( 'Hide block completely', 'forgehub-top-trending-products' ); ?></option>
											<option value="message" <?php selected( $s['empty_behavior'], 'message' ); ?>><?php esc_html_e( 'Show fallback notice', 'forgehub-top-trending-products' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wpfh_ttp_custom_css"><?php esc_html_e( 'Custom CSS', 'forgehub-top-trending-products' ); ?></label></th>
									<td><textarea id="wpfh_ttp_custom_css" name="wpfh_ttp[custom_css]" rows="3" class="large-text code"><?php echo esc_textarea( $s['custom_css'] ); ?></textarea></td>
								</tr>
							</table>
						</div>

						<?php
						/**
						 * Render Pro-only settings section when Pro is active.
						 *
						 * @param array $s Current core settings.
						 */
						do_action( 'wpfh_ttp_admin_pro_section', $s );
						?>

						<p class="submit">
							<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save Settings', 'forgehub-top-trending-products' ); ?></button>
						</p>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;">
						<input type="hidden" name="action" value="wpfh_ttp_clear_cache" />
						<?php wp_nonce_field( 'wpfh_ttp_clear_cache_nonce', 'wpfh_ttp_cache_nonce' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Clear Trending Cache Now', 'forgehub-top-trending-products' ); ?></button>
					</form>
				</div>

				<div class="wpfh-ttp-admin-side">
					<div class="wpfh-ttp-card">
						<h2><?php esc_html_e( 'Live Ranking Preview', 'forgehub-top-trending-products' ); ?></h2>
						<?php if ( empty( $preview_rows ) ) : ?>
							<p><?php esc_html_e( 'No eligible WooCommerce products found yet.', 'forgehub-top-trending-products' ); ?></p>
						<?php else : ?>
							<table class="widefat striped wpfh-ttp-preview-table">
								<thead>
									<tr>
										<th>#</th>
										<th><?php esc_html_e( 'Product', 'forgehub-top-trending-products' ); ?></th>
										<th><?php esc_html_e( 'Sales', 'forgehub-top-trending-products' ); ?></th>
										<th><?php esc_html_e( 'Views', 'forgehub-top-trending-products' ); ?></th>
										<th><?php esc_html_e( 'Score', 'forgehub-top-trending-products' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php
									$idx = 0;
									foreach ( $preview_rows as $row ) :
										++$idx;
										$prod = $row['product'];
										?>
										<tr>
											<td><strong>#<?php echo esc_html( (string) $idx ); ?></strong></td>
											<td>
												<a href="<?php echo esc_url( get_edit_post_link( $prod->get_id() ) ); ?>"><?php echo esc_html( $prod->get_name() ); ?></a>
												<?php if ( ! empty( $row['pinned'] ) ) : ?>
													<span class="wpfh-ttp-badge-pinned"><?php esc_html_e( 'Pinned', 'forgehub-top-trending-products' ); ?></span>
												<?php endif; ?>
											</td>
											<td><?php echo esc_html( (string) $row['sales'] ); ?></td>
											<td><?php echo esc_html( (string) $row['views'] ); ?></td>
											<td><code><?php echo esc_html( number_format_i18n( $row['score'], 1 ) ); ?></code></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>

					<div class="wpfh-ttp-card">
						<h2><?php esc_html_e( 'Shortcode Attributes', 'forgehub-top-trending-products' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Override any default setting per placement:', 'forgehub-top-trending-products' ); ?></p>
						<pre class="wpfh-ttp-code-sample">[forgehub_trending_products
  limit="4"
  layout="sidebar-list"
  color_scheme="dark"
  heading="Top Trending"
  category="plugins"]</pre>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Fetch published WooCommerce products for admin dropdown.
	 *
	 * @return array<int, string>
	 */
	private function get_product_choices() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 200,
				'orderby' => 'title',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);

		$choices = array();
		if ( is_array( $products ) ) {
			foreach ( $products as $p ) {
				$choices[ $p->get_id() ] = sprintf( '%s (#%d)', $p->get_name(), $p->get_id() );
			}
		}
		return $choices;
	}
}

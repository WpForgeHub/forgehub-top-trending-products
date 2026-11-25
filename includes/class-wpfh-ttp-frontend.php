<?php
/**
 * Frontend shortcode, dynamic block, and renderer for ForgeHub Top Trending Products.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_TTP_Frontend {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TTP_Frontend|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TTP_Frontend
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
		add_shortcode( 'forgehub_trending_products', array( $this, 'render_shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register frontend stylesheet with filemtime cache busting.
	 *
	 * @return void
	 */
	public function register_assets() {
		$css_path = WPFH_TTP_PATH . 'assets/css/front.css';
		$version  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_TTP_VERSION;

		wp_register_style(
			'wpfh-ttp-front',
			WPFH_TTP_URL . 'assets/css/front.css',
			array(),
			$version
		);
	}

	/**
	 * Register server-rendered Gutenberg block.
	 *
	 * @return void
	 */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			'forgehub/top-trending-products',
			array(
				'api_version'     => 2,
				'render_callback' => array( $this, 'render_shortcode' ),
				'attributes'      => array(
					'limit'        => array( 'type' => 'integer' ),
					'layout'       => array( 'type' => 'string' ),
					'columns'      => array( 'type' => 'integer' ),
					'heading'      => array( 'type' => 'string' ),
					'subheading'   => array( 'type' => 'string' ),
					'badge'        => array( 'type' => 'string' ),
					'category'     => array( 'type' => 'string' ),
					'mode'         => array( 'type' => 'string' ),
					'color_scheme' => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Render [forgehub_trending_products] shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ) {
		if ( ! is_array( $atts ) ) {
			$atts = array();
		}

		$settings = WPFH_TTP_Settings::get_all();
		$merged   = $settings;

		$map = array(
			'limit'        => 'limit',
			'layout'       => 'layout',
			'columns'      => 'columns',
			'heading'      => 'heading',
			'subheading'   => 'subheading',
			'badge'        => 'badge_label',
			'category'     => 'category_slugs',
			'mode'         => 'ranking_mode',
			'color_scheme' => 'color_scheme',
			'cta_text'     => 'cta_text',
			'pinned'       => 'pinned_product_ids',
			'exclude_ids'  => 'excluded_product_ids',
		);

		foreach ( $map as $attr_key => $opt_key ) {
			if ( isset( $atts[ $attr_key ] ) && '' !== $atts[ $attr_key ] ) {
				$merged[ $opt_key ] = $atts[ $attr_key ];
			}
		}

		$bool_map = array(
			'show_rank'      => 'show_rank_badge',
			'show_thumbnail' => 'show_thumbnail',
			'show_price'     => 'show_price',
			'show_rating'    => 'show_rating',
			'show_excerpt'   => 'show_excerpt',
			'show_cta'       => 'show_cta',
		);

		foreach ( $bool_map as $attr_key => $opt_key ) {
			if ( isset( $atts[ $attr_key ] ) && '' !== $atts[ $attr_key ] ) {
				$val                = strtolower( (string) $atts[ $attr_key ] );
				$merged[ $opt_key ] = in_array( $val, array( '1', 'true', 'yes', 'on' ), true ) ? 1 : 0;
			}
		}

		$extra_class = isset( $atts['class'] ) ? sanitize_html_class( $atts['class'] ) : '';

		return $this->render( $merged, $extra_class );
	}

	/**
	 * Render trending products markup.
	 *
	 * @param array  $opts        Display & query options.
	 * @param string $extra_class Optional extra CSS class.
	 * @return string
	 */
	public function render( $opts, $extra_class = '' ) {
		$items = WPFH_TTP_Engine::get_instance()->get_trending_products( $opts );

		if ( empty( $items ) ) {
			if ( 'message' === ( $opts['empty_behavior'] ?? 'hide' ) ) {
				return '<div class="wpfh-ttp-empty">' . esc_html__( 'No trending products available right now.', 'forgehub-top-trending-products' ) . '</div>';
			}
			return '';
		}

		$this->enqueue_front_assets( $opts );

		$layout  = sanitize_key( $opts['layout'] ?? 'sidebar-list' );
		$scheme  = sanitize_key( $opts['color_scheme'] ?? 'dark' );
		$columns = max( 1, min( 4, absint( $opts['columns'] ?? 3 ) ) );
		$radius  = min( 32, absint( $opts['border_radius'] ?? 12 ) );

		$palette = $this->resolve_palette( $scheme, $opts );

		$style_vars = sprintf(
			'--wpfh-ttp-bg:%s;--wpfh-ttp-surface:%s;--wpfh-ttp-text:%s;--wpfh-ttp-muted:%s;--wpfh-ttp-accent:%s;--wpfh-ttp-radius:%dpx;--wpfh-ttp-cols:%d;',
			esc_attr( $palette['bg'] ),
			esc_attr( $palette['surface'] ),
			esc_attr( $palette['text'] ),
			esc_attr( $palette['muted'] ),
			esc_attr( $palette['accent'] ),
			$radius,
			$columns
		);

		$classes = array(
			'wpfh-ttp-wrap',
			'wpfh-ttp-layout-' . $layout,
			'wpfh-ttp-scheme-' . $scheme,
		);
		if ( '' !== $extra_class ) {
			$classes[] = $extra_class;
		}

		$heading    = isset( $opts['heading'] ) ? (string) $opts['heading'] : '';
		$subheading = isset( $opts['subheading'] ) ? (string) $opts['subheading'] : '';
		$badge      = isset( $opts['badge_label'] ) ? (string) $opts['badge_label'] : '';

		ob_start();
		?>
		<aside class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style_vars ); ?>" aria-label="<?php echo esc_attr( $heading ? $heading : __( 'Top Trending Products', 'forgehub-top-trending-products' ) ); ?>">
			<?php if ( '' !== $badge || '' !== $heading || '' !== $subheading ) : ?>
				<header class="wpfh-ttp-header">
					<?php if ( '' !== $badge ) : ?>
						<span class="wpfh-ttp-kicker"><?php echo esc_html( $badge ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $heading ) : ?>
						<h3 class="wpfh-ttp-heading"><?php echo esc_html( $heading ); ?></h3>
					<?php endif; ?>
					<?php if ( '' !== $subheading ) : ?>
						<p class="wpfh-ttp-subheading"><?php echo esc_html( $subheading ); ?></p>
					<?php endif; ?>
				</header>
			<?php endif; ?>

			<ol class="wpfh-ttp-list">
				<?php
				$rank = 0;
				foreach ( $items as $row ) :
					++$rank;
					/** @var WC_Product $product */
					$product    = $row['product'];
					$product_id = $product->get_id();
					$permalink  = $product->get_permalink();
					$title      = $product->get_name();
					$price_html = $this->format_price_text( $product );
					$rating     = (float) $product->get_average_rating();
					$rev_count  = (int) $product->get_review_count();
					$excerpt    = wp_strip_all_tags( $product->get_short_description() );
					if ( '' === $excerpt ) {
						$excerpt = wp_trim_words( wp_strip_all_tags( $product->get_description() ), 16, '...' );
					} else {
						$excerpt = wp_trim_words( $excerpt, 16, '...' );
					}
					?>
					<li class="wpfh-ttp-item" data-wpfh-ttp-product="<?php echo esc_attr( (string) $product_id ); ?>">
						<?php if ( ! empty( $opts['show_thumbnail'] ) && 'compact-pills' !== $layout ) : ?>
							<a class="wpfh-ttp-thumb-link" href="<?php echo esc_url( $permalink ); ?>" data-wpfh-ttp-click="<?php echo esc_attr( (string) $product_id ); ?>">
								<?php
								$thumb_id = $product->get_image_id();
								if ( $thumb_id ) {
									echo wp_get_attachment_image(
										$thumb_id,
										'woocommerce_thumbnail',
										false,
										array(
											'class'   => 'wpfh-ttp-thumb',
											'loading' => 'lazy',
											'alt'     => $title,
										)
									);
								} else {
									echo '<span class="wpfh-ttp-thumb-placeholder" aria-hidden="true">' . esc_html( '#' . $rank ) . '</span>';
								}
								?>
								<?php if ( ! empty( $opts['show_rank_badge'] ) ) : ?>
									<span class="wpfh-ttp-rank" aria-label="<?php /* translators: %d: product rank position */ echo esc_attr( sprintf( __( 'Rank %d', 'forgehub-top-trending-products' ), $rank ) ); ?>">#<?php echo esc_html( (string) $rank ); ?></span>
								<?php endif; ?>
							</a>
						<?php endif; ?>

						<div class="wpfh-ttp-body">
							<div class="wpfh-ttp-title-row">
								<?php if ( ! empty( $opts['show_rank_badge'] ) && ( empty( $opts['show_thumbnail'] ) || 'compact-pills' === $layout ) ) : ?>
									<span class="wpfh-ttp-rank-inline">#<?php echo esc_html( (string) $rank ); ?></span>
								<?php endif; ?>
								<a class="wpfh-ttp-title" href="<?php echo esc_url( $permalink ); ?>" data-wpfh-ttp-click="<?php echo esc_attr( (string) $product_id ); ?>">
									<?php echo esc_html( $title ); ?>
								</a>
							</div>

							<?php if ( ! empty( $opts['show_excerpt'] ) && '' !== $excerpt && 'compact-pills' !== $layout ) : ?>
								<p class="wpfh-ttp-excerpt"><?php echo esc_html( $excerpt ); ?></p>
							<?php endif; ?>

							<div class="wpfh-ttp-meta">
								<?php if ( ! empty( $opts['show_price'] ) && '' !== $price_html ) : ?>
									<span class="wpfh-ttp-price"><?php echo wp_kses_post( $price_html ); ?></span>
								<?php endif; ?>

								<?php if ( ! empty( $opts['show_rating'] ) && $rating > 0 ) : ?>
									<span class="wpfh-ttp-rating" aria-label="<?php /* translators: 1: average rating, 2: review count */ echo esc_attr( sprintf( __( 'Rated %1$.1f out of 5 based on %2$d reviews', 'forgehub-top-trending-products' ), $rating, $rev_count ) ); ?>">
										&#9733; <?php echo esc_html( number_format_i18n( $rating, 1 ) ); ?>
									</span>
								<?php endif; ?>
							</div>

							<?php if ( ! empty( $opts['show_cta'] ) && 'compact-pills' !== $layout ) : ?>
								<a class="wpfh-ttp-cta" href="<?php echo esc_url( $permalink ); ?>" data-wpfh-ttp-click="<?php echo esc_attr( (string) $product_id ); ?>">
									<?php echo esc_html( ! empty( $opts['cta_text'] ) ? $opts['cta_text'] : __( 'View Product', 'forgehub-top-trending-products' ) ); ?>
									<span aria-hidden="true">&rarr;</span>
								</a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Enqueue stylesheet and optional custom CSS when rendered.
	 *
	 * @param array $opts Options.
	 * @return void
	 */
	private function enqueue_front_assets( $opts ) {
		if ( ! wp_style_is( 'wpfh-ttp-front', 'registered' ) ) {
			$this->register_assets();
		}
		wp_enqueue_style( 'wpfh-ttp-front' );

		if ( ! empty( $opts['custom_css'] ) ) {
			wp_add_inline_style( 'wpfh-ttp-front', wp_strip_all_tags( (string) $opts['custom_css'] ) );
		}

		/**
		 * Fires when trending products assets are enqueued on the frontend.
		 *
		 * @param array $opts Render options.
		 */
		do_action( 'wpfh_ttp_enqueue_front_assets', $opts );
	}

	/**
	 * Resolve accessible color palette based on selected scheme.
	 *
	 * @param string $scheme Selected scheme (dark|light|custom).
	 * @param array  $opts   Options array.
	 * @return array{bg: string, surface: string, text: string, muted: string, accent: string}
	 */
	private function resolve_palette( $scheme, $opts ) {
		if ( 'light' === $scheme ) {
			return array(
				'bg'      => '#ffffff',
				'surface' => '#f8fafc',
				'text'    => '#0f172a',
				'muted'   => '#475569',
				'accent'  => '#0369a1',
			);
		}

		if ( 'custom' === $scheme ) {
			return array(
				'bg'      => sanitize_hex_color( $opts['bg_color'] ?? '#0f172a' ) ?: '#0f172a',
				'surface' => sanitize_hex_color( $opts['surface_color'] ?? '#1e293b' ) ?: '#1e293b',
				'text'    => sanitize_hex_color( $opts['text_color'] ?? '#f8fafc' ) ?: '#f8fafc',
				'muted'   => sanitize_hex_color( $opts['muted_color'] ?? '#cbd5e1' ) ?: '#cbd5e1',
				'accent'  => sanitize_hex_color( $opts['accent_color'] ?? '#38bdf8' ) ?: '#38bdf8',
			);
		}

		// Default: high-contrast dark slate (WCAG 2.1 AA >= 7:1).
		return array(
			'bg'      => '#0f172a',
			'surface' => '#1e293b',
			'text'    => '#f8fafc',
			'muted'   => '#cbd5e1',
			'accent'  => '#38bdf8',
		);
	}

	/**
	 * Format product price cleanly (supports free/variable products).
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	private function format_price_text( $product ) {
		$price = $product->get_price();
		if ( '' === $price || 0.0 === (float) $price ) {
			if ( $product->is_type( 'variable' ) ) {
				$min = (float) $product->get_variation_price( 'min', true );
				$max = (float) $product->get_variation_price( 'max', true );
				if ( $min <= 0.0 && $max > 0.0 ) {
					/* translators: %s: formatted starting pro price */
					return sprintf( esc_html__( 'Free / %s', 'forgehub-top-trending-products' ), wc_price( $max ) );
				}
			}
			return esc_html__( 'Free', 'forgehub-top-trending-products' );
		}
		return (string) $product->get_price_html();
	}
}

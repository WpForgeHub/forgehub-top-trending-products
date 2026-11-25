<?php
/**
 * Classic sidebar widget for ForgeHub Top Trending Products.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_TTP_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'wpfh_ttp_widget',
			__( 'ForgeHub Top Trending Products', 'forgehub-top-trending-products' ),
			array(
				'description' => __( 'Display top trending WooCommerce products in any widget area.', 'forgehub-top-trending-products' ),
			)
		);
	}

	/**
	 * Render widget on the frontend.
	 *
	 * @param array $args     Widget display arguments.
	 * @param array $instance Saved widget settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$atts = array();
		if ( ! empty( $instance['heading'] ) ) {
			$atts['heading'] = sanitize_text_field( $instance['heading'] );
		}
		if ( ! empty( $instance['limit'] ) ) {
			$atts['limit'] = absint( $instance['limit'] );
		}
		if ( ! empty( $instance['layout'] ) ) {
			$atts['layout'] = sanitize_key( $instance['layout'] );
		}

		$html = WPFH_TTP_Frontend::get_instance()->render_shortcode( $atts );
		if ( '' === $html ) {
			return;
		}

		echo wp_kses_post( $args['before_widget'] );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside WPFH_TTP_Frontend::render().
		echo $html;
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Widget settings form in wp-admin.
	 *
	 * @param array $instance Current settings.
	 * @return void
	 */
	public function form( $instance ) {
		$heading = isset( $instance['heading'] ) ? (string) $instance['heading'] : '';
		$limit   = isset( $instance['limit'] ) ? absint( $instance['limit'] ) : 4;
		$layout  = isset( $instance['layout'] ) ? sanitize_key( $instance['layout'] ) : 'sidebar-list';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'heading' ) ); ?>"><?php esc_html_e( 'Heading Override:', 'forgehub-top-trending-products' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'heading' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'heading' ) ); ?>" type="text" value="<?php echo esc_attr( $heading ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Products to Show:', 'forgehub-top-trending-products' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" type="number" min="1" max="20" value="<?php echo esc_attr( (string) $limit ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'layout' ) ); ?>"><?php esc_html_e( 'Layout:', 'forgehub-top-trending-products' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'layout' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'layout' ) ); ?>">
				<option value="sidebar-list" <?php selected( $layout, 'sidebar-list' ); ?>><?php esc_html_e( 'Sidebar List', 'forgehub-top-trending-products' ); ?></option>
				<option value="cards-grid" <?php selected( $layout, 'cards-grid' ); ?>><?php esc_html_e( 'Cards Grid', 'forgehub-top-trending-products' ); ?></option>
				<option value="compact-pills" <?php selected( $layout, 'compact-pills' ); ?>><?php esc_html_e( 'Compact Pills', 'forgehub-top-trending-products' ); ?></option>
			</select>
		</p>
		<?php
	}

	/**
	 * Sanitize widget form values.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'heading' => isset( $new_instance['heading'] ) ? sanitize_text_field( $new_instance['heading'] ) : '',
			'limit'   => isset( $new_instance['limit'] ) ? max( 1, min( 20, absint( $new_instance['limit'] ) ) ) : 4,
			'layout'  => isset( $new_instance['layout'] ) ? sanitize_key( $new_instance['layout'] ) : 'sidebar-list',
		);
	}
}

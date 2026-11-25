<?php
/**
 * Plugin Name:       ForgeHub Top Trending Products
 * Plugin URI:        https://wpforgehub.com/product/top-trending-products/
 * Description:       Display top trending WooCommerce products anywhere with composite trend scoring, manual pinning, customizable sidebar and grid layouts, and zero bloat.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-top-trending-products
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_TTP_VERSION', '1.0.1' );
define( 'WPFH_TTP_FILE', __FILE__ );
define( 'WPFH_TTP_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_TTP_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_ttp_fs' ) ) {
	function wpfh_ttp_fs() {
		global $wpfh_ttp_fs;

		if ( ! isset( $wpfh_ttp_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_ttp_fs_config',
				array(
					'id'         => get_option( 'wpfh_ttp_fs_id', '' ),
					'public_key' => get_option( 'wpfh_ttp_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_TTP_FORCE_PRO' ) && WPFH_TTP_FORCE_PRO;
			$fs_path   = WPFH_TTP_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_ttp_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-top-trending-products',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-top-trending-products',
							'first-path' => 'options-general.php?page=forgehub-top-trending-products',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_ttp_fs->add_action( 'after_uninstall', 'wpfh_ttp_uninstall_cleanup' );
			} else {
				$wpfh_ttp_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-top-trending-products', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-top-trending-products', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/top-trending-products/#pricing';
					}
				};
			}
		}

		return $wpfh_ttp_fs;
	}

	wpfh_ttp_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_ttp_uninstall_cleanup() {
	delete_option( 'wpfh_ttp_settings' );
	delete_option( 'wpfh_ttp_pro_settings' );
	delete_option( 'wpfh_ttp_cache_version' );
}
// </wpfh-pro-only>

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_ttp_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_TTP_PATH . 'includes/pro/class-wpfh-ttp-pro.php' )
		&& function_exists( 'wpfh_ttp_fs' )
		&& wpfh_ttp_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_Top_Trending_Products {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_Top_Trending_Products|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_Top_Trending_Products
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
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_TTP_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_notices', array( $this, 'woocommerce_notice' ) );
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_TTP_PATH . 'includes/class-wpfh-ttp-settings.php';
		require_once WPFH_TTP_PATH . 'includes/class-wpfh-ttp-engine.php';
		require_once WPFH_TTP_PATH . 'includes/class-wpfh-ttp-frontend.php';
		require_once WPFH_TTP_PATH . 'includes/class-wpfh-ttp-widget.php';
		require_once WPFH_TTP_PATH . 'includes/class-wpfh-ttp-admin.php';

		WPFH_TTP_Engine::get_instance();
		WPFH_TTP_Frontend::get_instance();
		WPFH_TTP_Admin::get_instance();

		add_action( 'widgets_init', array( $this, 'register_widget' ) );

		// <wpfh-pro-only>
		if ( wpfh_ttp_is_pro() ) {
			$pro_file = WPFH_TTP_PATH . 'includes/pro/class-wpfh-ttp-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_TTP_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Register classic sidebar widget.
	 *
	 * @return void
	 */
	public function register_widget() {
		register_widget( 'WPFH_TTP_Widget' );
	}

	/**
	 * Add Settings link to the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=forgehub-top-trending-products' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'forgehub-top-trending-products' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Display admin notice if WooCommerce is inactive.
	 *
	 * @return void
	 */
	public function woocommerce_notice() {
		if ( ! class_exists( 'WooCommerce' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p><strong>'
				. esc_html__( 'ForgeHub Top Trending Products:', 'forgehub-top-trending-products' )
				. '</strong> '
				. esc_html__( 'WooCommerce is required to rank and display trending products. Please install and activate WooCommerce.', 'forgehub-top-trending-products' )
				. '</p></div>';
		}
	}
}

WPFH_Top_Trending_Products::get_instance();

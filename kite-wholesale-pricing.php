<?php
/**
 * Plugin Name:          Kite Wholesale Pricing
 * Plugin URI:           https://github.com/saleh-mousavi/kite-wholesale-pricing
 * Description:          قیمت‌گذاری پله‌ای بر اساس تعداد برای فروش عمده در ووکامرس: تعداد پایه، کمترین سفارش، گام تعداد، جمع تعداد واریشن‌ها و نمایش زنده‌ی قیمت.
 * Version:              1.1.0
 * Author:               Kite Digital
 * Author URI:           https://kitedigital.net
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          kite-wholesale-pricing
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * WC requires at least: 7.0
 *
 * @package KiteWholesalePricing
 */

defined( 'ABSPATH' ) || exit;

define( 'KWP_VERSION', '1.1.0' );
define( 'KWP_FILE', __FILE__ );
define( 'KWP_DIR', plugin_dir_path( __FILE__ ) );
define( 'KWP_URL', plugin_dir_url( __FILE__ ) );

/* سازگاری با ذخیره‌سازی جدید سفارش‌ها (HPOS)؛ افزونه فقط با متای محصول کار می‌کند. */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KWP_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'افزونه‌ی Kite Wholesale Pricing برای کار به ووکامرس نیاز دارد.', 'kite-wholesale-pricing' ) . '</p></div>';
				}
			);
			return;
		}

		require_once KWP_DIR . 'includes/class-kwp-rules.php';
		require_once KWP_DIR . 'includes/class-kwp-settings.php';
		require_once KWP_DIR . 'includes/class-kwp-admin.php';
		require_once KWP_DIR . 'includes/class-kwp-cart.php';
		require_once KWP_DIR . 'includes/class-kwp-frontend.php';

		KWP_Settings::init();
		KWP_Admin::init();
		KWP_Cart::init();
		KWP_Frontend::init();
	}
);

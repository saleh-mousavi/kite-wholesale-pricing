<?php
/**
 * تنظیمات سراسری در «ووکامرس › پیکربندی › محصولات › قیمت‌گذاری عمده».
 *
 * @package KiteWholesalePricing
 */

defined( 'ABSPATH' ) || exit;

final class KWP_Settings {

	public static function init() {
		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'fields' ), 10, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_kwp_tiers', array( __CLASS__, 'sanitize_tiers' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_kwp_floor_ratio', array( __CLASS__, 'sanitize_ratio' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_kwp_accent', array( __CLASS__, 'sanitize_color' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KWP_FILE ), array( __CLASS__, 'action_link' ) );
	}

	public static function section( $sections ) {
		$sections['kwp'] = __( 'قیمت‌گذاری عمده', 'kite-wholesale-pricing' );
		return $sections;
	}

	public static function fields( $settings, $section ) {
		if ( 'kwp' !== $section ) {
			return $settings;
		}
		return array(
			array(
				'title' => __( 'قیمت‌گذاری عمده بر اساس تعداد', 'kite-wholesale-pricing' ),
				'type'  => 'title',
				'desc'  => __( 'تعداد پایه، واحد و گام هر محصول در تب «همگانی» همان محصول تنظیم می‌شود. اینجا فقط قواعد مشترک است.', 'kite-wholesale-pricing' ),
				'id'    => 'kwp_options',
			),
			array(
				'title'    => __( 'پله‌های قیمت', 'kite-wholesale-pricing' ),
				'id'       => 'kwp_tiers',
				'type'     => 'textarea',
				'default'  => KWP_Rules::DEFAULT_TIERS,
				'css'      => 'direction:ltr;text-align:left;min-height:70px',
				'desc'     => __( 'هر پله «نسبت به تعداد پایه:درصد افزایش». مثال: 0.5:5 یعنی سفارش نصف تعداد پایه، ۵٪ گران‌تر. بین دو پله خطی محاسبه می‌شود.', 'kite-wholesale-pricing' ),
				'desc_tip' => false,
			),
			array(
				'title'             => __( 'کمترین سفارش (نسبت به تعداد پایه)', 'kite-wholesale-pricing' ),
				'id'                => 'kwp_floor_ratio',
				'type'              => 'number',
				'default'           => '0.5',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0.01',
					'max'  => '1',
				),
				'desc'              => __( '0.5 یعنی کمترین سفارش نصف تعداد پایه است.', 'kite-wholesale-pricing' ),
			),
			array(
				'title'   => __( 'قیمت حراج', 'kite-wholesale-pricing' ),
				'id'      => 'kwp_use_sale_price',
				'type'    => 'checkbox',
				'default' => 'yes',
				'desc'    => __( 'وقتی محصول در حراج است، پله‌ها از قیمت حراج حساب شوند. اگر خاموش باشد، همیشه قیمت عادی مبناست و حراج در سبد خرید اثری ندارد.', 'kite-wholesale-pricing' ),
			),
			array(
				'title'   => __( 'واحد پیش‌فرض', 'kite-wholesale-pricing' ),
				'id'      => 'kwp_default_unit',
				'type'    => 'text',
				'default' => __( 'عدد', 'kite-wholesale-pricing' ),
			),
			array(
				'title'   => __( 'متن محصول بدون قیمت', 'kite-wholesale-pricing' ),
				'id'      => 'kwp_no_price_text',
				'type'    => 'text',
				'default' => __( 'قیمت به‌زودی اعلام می‌شود', 'kite-wholesale-pricing' ),
				'desc'    => __( 'به‌جای قیمت خالی نمایش داده می‌شود. خالی بگذارید تا غیرفعال شود.', 'kite-wholesale-pricing' ),
			),
			array(
				'title'   => __( 'پیام استعلام قیمت', 'kite-wholesale-pricing' ),
				'id'      => 'kwp_inquiry_text',
				'type'    => 'textarea',
				'default' => __( 'قیمت این محصول به‌زودی اعلام می‌شود. برای استعلام با ما تماس بگیرید.', 'kite-wholesale-pricing' ),
				'desc'    => __( 'برای محصول موجودی که هنوز قیمت ندارد، به‌جای پیام «ناموجود». خالی بگذارید تا غیرفعال شود.', 'kite-wholesale-pricing' ),
			),
			array(
				'title'   => __( 'رنگ کادر قیمت', 'kite-wholesale-pricing' ),
				'id'      => 'kwp_accent',
				'type'    => 'color',
				'default' => '#2271b1',
				'css'     => 'width:7em',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'kwp_options',
			),
		);
	}

	public static function sanitize_tiers( $value ) {
		return KWP_Rules::tiers_to_string( KWP_Rules::parse_tiers( (string) $value ) );
	}

	public static function sanitize_ratio( $value ) {
		$ratio = (float) KWP_Rules::to_latin_digits( (string) $value );
		return (string) min( 1, max( 0.01, $ratio ) );
	}

	public static function sanitize_color( $value ) {
		$color = sanitize_hex_color( (string) $value );
		return $color ? $color : '#2271b1';
	}

	public static function action_link( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=products&section=kwp' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'تنظیمات', 'kite-wholesale-pricing' ) . '</a>' );
		return $links;
	}
}

<?php
/**
 * فیلدهای محصول و واریشن در پیشخوان.
 *
 * بررسی nonce و دسترسی را خود ووکامرس پیش از اجرای این قلاب‌ها انجام می‌دهد
 * (woocommerce_process_product_meta و ذخیره‌ی ایجکسی واریشن‌ها).
 *
 * @package KiteWholesalePricing
 */

defined( 'ABSPATH' ) || exit;

final class KWP_Admin {

	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'variation_field' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 10, 2 );
	}

	public static function product_fields() {
		echo '<div class="options_group kwp-options">';
		woocommerce_wp_text_input(
			array(
				'id'                => KWP_Rules::META_BASE,
				'label'             => __( 'تعداد پایه (حداقل سفارش کاتالوگ)', 'kite-wholesale-pricing' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
				'desc_tip'          => true,
				'description'       => __( 'از این تعداد به بالا قیمت عادی اعمال می‌شود. خالی یا صفر یعنی قیمت‌گذاری عمده برای این محصول خاموش است.', 'kite-wholesale-pricing' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => KWP_Rules::META_UNIT,
				'label'       => __( 'واحد', 'kite-wholesale-pricing' ),
				'placeholder' => KWP_Rules::default_unit(),
				'desc_tip'    => true,
				'description' => __( 'مثلاً عدد، کیلوگرم یا بسته.', 'kite-wholesale-pricing' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => KWP_Rules::META_STEP,
				'label'             => __( 'گام تعداد', 'kite-wholesale-pricing' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
				'desc_tip'          => true,
				'description'       => __( 'تعداد سفارش باید مضرب این عدد باشد. خالی = خودکار (واحد پیش‌فرض با تعداد پایه‌ی ۱۰۰ یا بیشتر ← ۱۰۰، بقیه ← ۱).', 'kite-wholesale-pricing' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => KWP_Rules::META_NO_BELOW,
				'label'       => __( 'فروش زیر تعداد پایه ممنوع', 'kite-wholesale-pricing' ),
				'description' => __( 'کمتر از تعداد پایه قابل سفارش نیست.', 'kite-wholesale-pricing' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => KWP_Rules::META_GROUP,
				'label'       => __( 'جمع تعداد همه‌ی واریشن‌ها', 'kite-wholesale-pricing' ),
				'description' => __( 'برای سفارش چندرنگ: تعداد همه‌ی واریشن‌های این محصول در سبد با هم برای پله‌ی قیمت حساب می‌شود.', 'kite-wholesale-pricing' ),
			)
		);
		echo '</div>';
	}

	/**
	 * @param WC_Product $product محصول در حال ذخیره.
	 */
	public static function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- ووکامرس nonce را پیش‌تر بررسی کرده است.
		$product->update_meta_data( KWP_Rules::META_BASE, self::number_from_post( KWP_Rules::META_BASE ) );
		$product->update_meta_data( KWP_Rules::META_STEP, self::number_from_post( KWP_Rules::META_STEP ) );
		$unit = isset( $_POST[ KWP_Rules::META_UNIT ] ) ? sanitize_text_field( wp_unslash( $_POST[ KWP_Rules::META_UNIT ] ) ) : '';
		$product->update_meta_data( KWP_Rules::META_UNIT, mb_substr( $unit, 0, 30 ) );
		$product->update_meta_data( KWP_Rules::META_NO_BELOW, isset( $_POST[ KWP_Rules::META_NO_BELOW ] ) ? 'yes' : 'no' );
		$product->update_meta_data( KWP_Rules::META_GROUP, isset( $_POST[ KWP_Rules::META_GROUP ] ) ? 'yes' : 'no' );
		// phpcs:enable
	}

	public static function variation_field( $loop, $variation_data, $variation ) {
		woocommerce_wp_text_input(
			array(
				'id'                => 'kwp_base_qty_' . $loop,
				'name'              => 'kwp_base_qty[' . $loop . ']',
				'label'             => __( 'تعداد پایه‌ی این واریشن (اختیاری)', 'kite-wholesale-pricing' ),
				'value'             => get_post_meta( $variation->ID, KWP_Rules::META_BASE, true ),
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
				'wrapper_class'     => 'form-row form-row-full',
			)
		);
	}

	public static function save_variation( $variation_id, $loop ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- ووکامرس nonce را پیش‌تر بررسی کرده است.
		if ( ! isset( $_POST['kwp_base_qty'][ $loop ] ) ) {
			return;
		}
		$raw = KWP_Rules::to_latin_digits( sanitize_text_field( wp_unslash( $_POST['kwp_base_qty'][ $loop ] ) ) );
		// phpcs:enable
		$value = ( '' !== $raw && is_numeric( $raw ) && (float) $raw > 0 ) ? wc_format_decimal( $raw ) : '';
		update_post_meta( $variation_id, KWP_Rules::META_BASE, $value );
	}

	/** عدد مثبت یا رشته‌ی خالی؛ ارقام فارسی هم پذیرفته می‌شود. */
	private static function number_from_post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ $key ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = KWP_Rules::to_latin_digits( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
		return ( '' !== $raw && is_numeric( $raw ) && (float) $raw > 0 ) ? wc_format_decimal( $raw ) : '';
	}
}

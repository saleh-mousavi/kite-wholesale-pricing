<?php
/**
 * نمایش در فروشگاه: «/ هر عدد» کنار قیمت، کادر تعداد، داده‌ی واریشن و کادر قیمت زنده.
 *
 * کادر زنده فقط برای راهنمایی خریدار است؛ قیمت نهایی همیشه در سبد و سمت سرور حساب می‌شود.
 *
 * @package KiteWholesalePricing
 */

defined( 'ABSPATH' ) || exit;

final class KWP_Frontend {

	public static function init() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 10, 2 );
		add_filter( 'woocommerce_quantity_input_args', array( __CLASS__, 'quantity_args' ), 10, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 10, 3 );
		add_action( 'woocommerce_before_add_to_cart_quantity', array( __CLASS__, 'qty_label' ) );
		add_action( 'woocommerce_after_add_to_cart_quantity', array( __CLASS__, 'live_box' ) );
		add_filter( 'woocommerce_out_of_stock_message', array( __CLASS__, 'inquiry_message' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	private static function parent_id( $product ) {
		return $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	}

	/** آیا این محصول (یا یکی از واریشن‌هایش) قاعده‌ی عمده دارد؟ */
	private static function has_rules( $product ) {
		if ( KWP_Rules::base_qty( $product->get_id() ) > 0 ) {
			return true;
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				if ( (float) get_post_meta( $child_id, KWP_Rules::META_BASE, true ) > 0 ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function price_html( $html, $product ) {
		$soon = trim( (string) get_option( 'kwp_no_price_text', __( 'قیمت به‌زودی اعلام می‌شود', 'kite-wholesale-pricing' ) ) );
		if ( '' === (string) $product->get_price() ) {
			return '' !== $soon ? '<span class="kwp-price-soon">' . esc_html( $soon ) . '</span>' : $html;
		}
		$pid  = self::parent_id( $product );
		$base = KWP_Rules::base_qty( $pid );
		if ( $base > 0 ) {
			$unit  = KWP_Rules::unit( $pid );
			$html .= ' <span class="kwp-unit">' . esc_html(
				/* translators: %s: unit */
				sprintf( __( '/ هر %s', 'kite-wholesale-pricing' ), $unit )
			) . '</span><small class="kwp-base-note">' . esc_html(
				/* translators: 1: base quantity, 2: unit */
				sprintf( __( 'قیمت پایه برای %1$s %2$s و بیشتر', 'kite-wholesale-pricing' ), KWP_Rules::fmt( $base ), $unit )
			) . '</small>';
		}
		return $html;
	}

	public static function quantity_args( $args, $product ) {
		$pid  = self::parent_id( $product );
		$base = KWP_Rules::base_qty( $pid, $product->is_type( 'variation' ) ? $product->get_id() : 0 );
		if ( $base <= 0 ) {
			return $args;
		}
		$step              = KWP_Rules::step( $pid, $base );
		$args['min_value'] = KWP_Rules::min_line_qty( $pid, $base );
		$args['step']      = $step;
		/* مقدار پیش‌فرض فقط برای محصول اصلی همان صفحه، نه محصولات مرتبط. */
		if ( is_product() && get_queried_object_id() === $pid ) {
			$args['input_value'] = KWP_Rules::round_up( $base, $step );
		}
		return $args;
	}

	public static function variation_data( $data, $product, $variation ) {
		$pid                = $product->get_id();
		$base               = KWP_Rules::base_qty( $pid, $variation->get_id() );
		$data['kwp_base']   = $base;
		$data['kwp_floor']  = KWP_Rules::min_line_qty( $pid, $base );
		$data['kwp_step']   = KWP_Rules::step( $pid, $base );
		$data['kwp_regular'] = (float) $variation->get_regular_price();
		return $data;
	}

	public static function qty_label() {
		global $product;
		if ( ! $product instanceof WC_Product || ! self::has_rules( $product ) ) {
			return;
		}
		echo '<div class="kwp-qty-label">' . esc_html__( 'تعداد را وارد کنید', 'kite-wholesale-pricing' )
			. ' <small>' . esc_html__( '(ارقام فارسی یا انگلیسی)', 'kite-wholesale-pricing' ) . '</small></div>';
	}

	public static function live_box() {
		global $product;
		if ( ! $product instanceof WC_Product || ! self::has_rules( $product ) ) {
			return;
		}
		$pid  = $product->get_id();
		$base = KWP_Rules::base_qty( $pid );
		$cfg  = array(
			'tiers'   => KWP_Rules::tiers(),
			'unit'    => KWP_Rules::unit( $pid ),
			'base'    => $base,
			'floor'   => KWP_Rules::min_line_qty( $pid, $base ),
			'step'    => KWP_Rules::step( $pid, $base ),
			'regular' => $product->is_type( 'simple' ) ? (float) $product->get_regular_price() : 0,
			'grouped' => KWP_Rules::is_grouped( $pid ),
		);
		/* داده در ویژگی data و با escape؛ بدون اسکریپت درون‌خطی. */
		echo '<div class="kwp-live" aria-live="polite" hidden data-kwp="' . esc_attr( wp_json_encode( $cfg ) ) . '"></div>';
	}

	public static function inquiry_message( $message ) {
		global $product;
		$text = trim( (string) get_option( 'kwp_inquiry_text', '' ) );
		if ( '' !== $text && $product instanceof WC_Product && '' === (string) $product->get_price() && $product->is_in_stock() ) {
			return esc_html( $text );
		}
		return $message;
	}

	public static function assets() {
		if ( ! function_exists( 'is_product' ) || ! ( is_product() || is_cart() ) ) {
			return;
		}
		wp_enqueue_style( 'kwp-frontend', KWP_URL . 'assets/css/frontend.css', array(), KWP_VERSION );
		$accent = sanitize_hex_color( (string) get_option( 'kwp_accent', '#2271b1' ) );
		wp_add_inline_style( 'kwp-frontend', ':root{--kwp-accent:' . ( $accent ? $accent : '#2271b1' ) . '}' );

		wp_enqueue_script( 'kwp-frontend', KWP_URL . 'assets/js/frontend.js', array( 'jquery' ), KWP_VERSION, true );
		wp_localize_script(
			'kwp-frontend',
			'kwpL10n',
			array(
				'locale'      => str_replace( '_', '-', get_locale() ),
				'decimals'    => wc_get_price_decimals(),
				'currency'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'priceFormat' => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
				/* translators: 1: base quantity, 2: unit */
				'basePrice'   => __( 'قیمت پایه برای سفارش %1$s %2$s و بیشتر', 'kite-wholesale-pricing' ),
				/* translators: 1: minimum quantity, 2: unit */
				'minOrder'    => __( 'کمترین تعداد قابل سفارش: %1$s %2$s', 'kite-wholesale-pricing' ),
				/* translators: %1$s: step */
				'stepOf'      => __( 'تعداد باید مضربی از %1$s باشد', 'kite-wholesale-pricing' ),
				'enterQty'    => __( 'لطفاً تعداد را وارد کنید.', 'kite-wholesale-pricing' ),
				/* translators: 1: step, 2: unit, 3: nearest allowed quantities */
				'notMultiple' => __( 'تعداد باید مضربی از %1$s %2$s باشد. نزدیک‌ترین تعداد مجاز: %3$s.', 'kite-wholesale-pricing' ),
				/* translators: 1: minimum quantity, 2: unit, 3: link that sets the minimum */
				'belowMin'    => __( 'کمترین تعداد قابل سفارش %1$s %2$s است (%3$s). برای سفارش کمتر با ما تماس بگیرید.', 'kite-wholesale-pricing' ),
				'or'          => __( ' یا ', 'kite-wholesale-pricing' ),
				/* translators: 1: unit, 2: quantity, 3: unit price */
				'unitPrice'   => __( 'قیمت هر %1$s برای %2$s %1$s: %3$s', 'kite-wholesale-pricing' ),
				/* translators: %1$s: total price */
				'total'       => __( 'جمع کل: %1$s', 'kite-wholesale-pricing' ),
				/* translators: 1: base quantity, 2: unit */
				'aboveBase'   => __( 'چون تعداد کمتر از %1$s %2$s است، قیمت هر %2$s بالاتر از قیمت پایه محاسبه شده است.', 'kite-wholesale-pricing' ),
				'groupNote'   => __( 'تعداد همه‌ی واریشن‌های این محصول در سبد با هم حساب می‌شود و قیمت نهایی در سبد خرید نمایش داده می‌شود.', 'kite-wholesale-pricing' ),
			)
		);
	}
}

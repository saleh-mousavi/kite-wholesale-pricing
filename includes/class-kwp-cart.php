<?php
/**
 * اعتبارسنجی تعداد و محاسبه‌ی قیمت در سبد خرید (سمت سرور؛ مرجع نهایی قیمت).
 *
 * @package KiteWholesalePricing
 */

defined( 'ABSPATH' ) || exit;

final class KWP_Cart {

	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add' ), 10, 4 );
		add_filter( 'woocommerce_update_cart_validation', array( __CLASS__, 'validate_update' ), 10, 4 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_prices' ), 20 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_group_totals' ) );
		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'item_note' ), 10, 3 );
	}

	public static function validate_add( $passed, $product_id, $qty, $variation_id = 0 ) {
		if ( ! $passed ) {
			return $passed;
		}
		$error = KWP_Rules::check_qty( $product_id, KWP_Rules::base_qty( $product_id, $variation_id ), (float) $qty );
		if ( $error ) {
			wc_add_notice( esc_html( $error ), 'error' );
			return false;
		}
		return $passed;
	}

	public static function validate_update( $passed, $cart_item_key, $values, $qty ) {
		if ( ! $passed ) {
			return $passed;
		}
		$error = KWP_Rules::check_qty( $values['product_id'], KWP_Rules::base_qty( $values['product_id'], $values['variation_id'] ), (float) $qty );
		if ( $error ) {
			wc_add_notice( esc_html( $error ), 'error' );
			return false;
		}
		return $passed;
	}

	/** جمع تعداد هر محصول در سبد (برای حالت گروهی). */
	private static function group_totals( $cart ) {
		$totals = array();
		foreach ( $cart->get_cart() as $item ) {
			$pid            = (int) $item['product_id'];
			$totals[ $pid ] = ( isset( $totals[ $pid ] ) ? $totals[ $pid ] : 0 ) + (float) $item['quantity'];
		}
		return $totals;
	}

	/**
	 * قیمت هر ردیف را از قیمت مبنای محصول (حراج یا عادی؛ KWP_Rules::base_price) و پله‌ی تعداد حساب می‌کند.
	 * تعداد کمتر از کمترین سفارش هرگز ارزان‌تر از گران‌ترین پله‌ی مجاز نمی‌شود.
	 *
	 * @param WC_Cart $cart سبد.
	 */
	public static function apply_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$totals = self::group_totals( $cart );
		foreach ( $cart->get_cart() as $item ) {
			$pid  = (int) $item['product_id'];
			$base = KWP_Rules::base_qty( $pid, (int) $item['variation_id'] );
			if ( $base <= 0 ) {
				continue;
			}
			$regular = KWP_Rules::base_price( $item['data'] );
			if ( $regular <= 0 ) {
				continue;
			}
			if ( KWP_Rules::is_grouped( $pid ) ) {
				$qty   = $totals[ $pid ];
				$floor = KWP_Rules::min_total_qty( $pid, $base );
			} else {
				$qty   = (float) $item['quantity'];
				$floor = KWP_Rules::min_line_qty( $pid, $base );
			}
			$pct = KWP_Rules::pct( max( $qty, $floor ), $base, $floor );
			$item['data']->set_price( KWP_Rules::price( $regular, (float) $pct ) );
		}
	}

	/** در حالت گروهی، جمع واریشن‌ها باید به کمترین سفارش برسد؛ وگرنه تسویه حساب متوقف می‌شود. */
	public static function check_group_totals() {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return;
		}
		$totals = self::group_totals( $cart );
		$seen   = array();
		foreach ( $cart->get_cart() as $item ) {
			$pid = (int) $item['product_id'];
			if ( isset( $seen[ $pid ] ) || ! KWP_Rules::is_grouped( $pid ) ) {
				continue;
			}
			$seen[ $pid ] = true;
			$base         = KWP_Rules::base_qty( $pid, (int) $item['variation_id'] );
			if ( $base <= 0 ) {
				continue;
			}
			$floor = KWP_Rules::min_total_qty( $pid, $base );
			if ( $totals[ $pid ] < $floor ) {
				wc_add_notice(
					esc_html(
						sprintf(
							/* translators: 1: product name, 2: minimum total quantity, 3: unit */
							__( 'جمع سفارش «%1$s» (همه‌ی واریشن‌ها) باید دست‌کم %2$s %3$s باشد.', 'kite-wholesale-pricing' ),
							get_the_title( $pid ),
							KWP_Rules::fmt( $floor ),
							KWP_Rules::unit( $pid )
						)
					),
					'error'
				);
			}
		}
	}

	public static function item_note( $name, $item, $key ) {
		$pid  = (int) $item['product_id'];
		$base = KWP_Rules::base_qty( $pid, (int) $item['variation_id'] );
		if ( $base <= 0 || KWP_Rules::is_grouped( $pid ) ) {
			return $name;
		}
		$pct = KWP_Rules::pct( (float) $item['quantity'], $base, KWP_Rules::min_line_qty( $pid, $base ) );
		if ( $pct ) {
			$unit  = KWP_Rules::unit( $pid );
			$name .= '<br><small class="kwp-cart-note">' . esc_html(
				sprintf(
					/* translators: 1: base quantity, 2: unit */
					__( 'تعداد کمتر از %1$s %2$s؛ قیمت هر %2$s بالاتر از قیمت پایه محاسبه شده است.', 'kite-wholesale-pricing' ),
					KWP_Rules::fmt( $base ),
					$unit
				)
			) . '</small>';
		}
		return $name;
	}
}

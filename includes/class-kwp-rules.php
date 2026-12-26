<?php
/**
 * قواعد محاسبه: تعداد پایه، کمترین سفارش، گام و درصد افزایش قیمت.
 *
 * این کلاس هیچ خروجی و هیچ اثر جانبی ندارد؛ فقط حساب می‌کند.
 *
 * @package KiteWholesalePricing
 */

defined( 'ABSPATH' ) || exit;

final class KWP_Rules {

	const META_BASE     = '_kwp_base_qty';
	const META_UNIT     = '_kwp_unit';
	const META_STEP     = '_kwp_step';
	const META_NO_BELOW = '_kwp_no_below';
	const META_GROUP    = '_kwp_group_variations';

	/** پله‌های پیش‌فرض: «نسبت تعداد به تعداد پایه:درصد افزایش». */
	const DEFAULT_TIERS = '1:0, 0.5:5, 0.25:10, 0.1:20';

	/**
	 * پله‌های قیمت، مرتب از بزرگ‌ترین نسبت به کوچک‌ترین.
	 *
	 * @return array<int, array{0: float, 1: float}>
	 */
	public static function tiers() {
		static $cache = null;
		if ( null === $cache ) {
			$tiers = self::parse_tiers( (string) get_option( 'kwp_tiers', self::DEFAULT_TIERS ) );
			/**
			 * تغییر پله‌ها از کد. هر پله: array( نسبت, درصد ).
			 */
			$cache = self::normalize_tiers( apply_filters( 'kwp_tiers', $tiers ) );
		}
		return $cache;
	}

	/**
	 * متن «1:0, 0.5:5» را به آرایه تبدیل می‌کند؛ ارقام فارسی و عربی هم پذیرفته می‌شوند.
	 *
	 * @param string $raw متن تنظیمات.
	 * @return array
	 */
	public static function parse_tiers( $raw ) {
		$raw   = self::to_latin_digits( $raw );
		$tiers = array();
		foreach ( preg_split( '/[\s,;،]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $pair ) {
			$bits = explode( ':', $pair );
			if ( 2 === count( $bits ) && is_numeric( $bits[0] ) && is_numeric( $bits[1] ) ) {
				$tiers[] = array( (float) $bits[0], (float) $bits[1] );
			}
		}
		return $tiers;
	}

	/**
	 * پله‌های نامعتبر را حذف، نسبت‌های تکراری را یکی و آرایه را مرتب می‌کند.
	 *
	 * @param mixed $tiers پله‌ها.
	 * @return array
	 */
	public static function normalize_tiers( $tiers ) {
		$clean = array();
		foreach ( (array) $tiers as $tier ) {
			if ( ! is_array( $tier ) || count( $tier ) < 2 ) {
				continue;
			}
			$tier  = array_values( $tier );
			$ratio = (float) $tier[0];
			$pct   = (float) $tier[1];
			if ( $ratio <= 0 || $pct < 0 || $pct > 1000 ) {
				continue;
			}
			$clean[ (string) $ratio ] = array( $ratio, $pct );
		}
		$clean = array_values( $clean );
		usort(
			$clean,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);
		return $clean ? $clean : array( array( 1.0, 0.0 ) );
	}

	/**
	 * @param array $tiers پله‌ها.
	 * @return string
	 */
	public static function tiers_to_string( $tiers ) {
		$out = array();
		foreach ( self::normalize_tiers( $tiers ) as $tier ) {
			$out[] = ( $tier[0] + 0 ) . ':' . ( $tier[1] + 0 );
		}
		return implode( ', ', $out );
	}

	/** کمترین سفارش به‌صورت نسبتی از تعداد پایه (پیش‌فرض نصف). */
	public static function floor_ratio() {
		$ratio = (float) apply_filters( 'kwp_floor_ratio', (float) get_option( 'kwp_floor_ratio', 0.5 ) );
		return min( 1.0, max( 0.01, $ratio ) );
	}

	/** تعداد پایه: اول واریشن، بعد خود محصول. صفر یعنی قاعده‌ای برای این محصول نیست. */
	public static function base_qty( $product_id, $variation_id = 0 ) {
		$value = $variation_id ? get_post_meta( $variation_id, self::META_BASE, true ) : '';
		if ( '' === $value || false === $value ) {
			$value = get_post_meta( $product_id, self::META_BASE, true );
		}
		return max( 0.0, (float) $value );
	}

	public static function default_unit() {
		$unit = trim( (string) get_option( 'kwp_default_unit', '' ) );
		return '' !== $unit ? $unit : __( 'عدد', 'kite-wholesale-pricing' );
	}

	public static function unit( $product_id ) {
		$unit = trim( (string) get_post_meta( $product_id, self::META_UNIT, true ) );
		return '' !== $unit ? $unit : self::default_unit();
	}

	/**
	 * گام تعداد. اگر در محصول پر نشده باشد: واحد پیش‌فرض با تعداد پایه‌ی ۱۰۰ یا بیشتر ← ۱۰۰، بقیه ← ۱.
	 */
	public static function step( $product_id, $base ) {
		$step = (float) get_post_meta( $product_id, self::META_STEP, true );
		if ( $step > 0 ) {
			return $step;
		}
		$auto = ( self::unit( $product_id ) === self::default_unit() && $base >= 100 ) ? 100.0 : 1.0;
		$auto = (float) apply_filters( 'kwp_auto_step', $auto, $product_id, $base );
		return $auto > 0 ? $auto : 1.0;
	}

	public static function no_below( $product_id ) {
		return 'yes' === get_post_meta( $product_id, self::META_NO_BELOW, true );
	}

	/** تعداد همه‌ی واریشن‌ها (مثلاً رنگ‌ها) با هم برای پله‌ی قیمت حساب شود؟ */
	public static function is_grouped( $product_id ) {
		return 'yes' === get_post_meta( $product_id, self::META_GROUP, true );
	}

	public static function round_up( $qty, $step ) {
		return ceil( round( $qty / $step, 6 ) ) * $step;
	}

	public static function is_multiple( $qty, $step ) {
		return $step <= 0 || abs( round( $qty / $step ) * $step - $qty ) < 0.000001;
	}

	/** کمترین تعداد کل قابل سفارش، گردشده به بالا تا مضرب گام. */
	public static function min_total_qty( $product_id, $base ) {
		if ( $base <= 0 ) {
			return 1.0;
		}
		$step   = self::step( $product_id, $base );
		$target = self::no_below( $product_id ) ? $base : $base * self::floor_ratio();
		return max( $step, self::round_up( $target, $step ) );
	}

	/** کمترین تعداد برای هر ردیف سبد؛ در حالت گروهی هر ردیف فقط باید یک گام باشد. */
	public static function min_line_qty( $product_id, $base ) {
		if ( $base <= 0 ) {
			return 1.0;
		}
		return self::is_grouped( $product_id ) ? self::step( $product_id, $base ) : self::min_total_qty( $product_id, $base );
	}

	/**
	 * درصد افزایش قیمت برای یک تعداد. بین دو پله خطی محاسبه می‌شود.
	 *
	 * @return float|null null یعنی تعداد کمتر از کمترین سفارش است.
	 */
	public static function pct( $qty, $base, $floor ) {
		if ( $base <= 0 ) {
			return 0.0;
		}
		if ( $qty < $floor ) {
			return null;
		}
		$ratio = round( $qty / $base, 4 );
		$tiers = self::tiers();
		if ( $ratio >= $tiers[0][0] ) {
			return (float) $tiers[0][1];
		}
		for ( $i = 0, $n = count( $tiers ) - 1; $i < $n; $i++ ) {
			$hi = $tiers[ $i ];
			$lo = $tiers[ $i + 1 ];
			if ( $ratio >= $lo[0] ) {
				return $hi[1] + ( $lo[1] - $hi[1] ) * ( $hi[0] - $ratio ) / ( $hi[0] - $lo[0] );
			}
		}
		$last = end( $tiers );
		return (float) $last[1];
	}

	/** آیا قیمت حراج (وقتی محصول در حراج است) مبنای پله‌ها باشد؟ پیش‌فرض: بله. */
	public static function use_sale_price() {
		return (bool) apply_filters( 'kwp_use_sale_price', 'no' !== get_option( 'kwp_use_sale_price', 'yes' ) );
	}

	/**
	 * قیمت مبنای پله‌ها: قیمت حراج اگر محصول همین حالا در حراج باشد، وگرنه قیمت عادی.
	 *
	 * عمداً از get_price() استفاده نمی‌شود، چون در سبد خرید set_price() آن را تغییر می‌دهد
	 * و با هر بار محاسبه‌ی دوباره، افزایش قیمت روی هم انباشته می‌شد. همه‌ی مقادیر با context «edit»
	 * خوانده می‌شوند تا فیلترهای قیمت افزونه‌های دیگر دو بار اعمال نشوند.
	 *
	 * @param WC_Product $product محصول یا واریشن.
	 * @return float صفر یعنی قیمتی ثبت نشده است.
	 */
	public static function base_price( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return 0.0;
		}
		$price = (float) $product->get_regular_price( 'edit' );
		if ( self::use_sale_price() && $product->is_on_sale( 'edit' ) ) {
			$sale = (float) $product->get_sale_price( 'edit' );
			if ( $sale > 0 ) {
				$price = $sale;
			}
		}
		/**
		 * تغییر قیمت مبنا از کد (مثلاً قیمت ویژه‌ی نقش کاربری).
		 */
		return max( 0.0, (float) apply_filters( 'kwp_base_price', $price, $product ) );
	}

	/** قیمت واحد پس از افزایش، گردشده به تعداد اعشار فروشگاه. */
	public static function price( $regular, $pct ) {
		return round( $regular * ( 1 + $pct / 100 ), wc_get_price_decimals() );
	}

	/**
	 * بررسی تعداد یک ردیف.
	 *
	 * @return string متن خطا؛ رشته‌ی خالی یعنی تعداد درست است.
	 */
	public static function check_qty( $product_id, $base, $qty ) {
		if ( $base <= 0 ) {
			return '';
		}
		$step  = self::step( $product_id, $base );
		$floor = self::min_line_qty( $product_id, $base );
		$unit  = self::unit( $product_id );

		if ( ! self::is_multiple( $qty, $step ) ) {
			$lo   = floor( $qty / $step ) * $step;
			$hi   = ceil( $qty / $step ) * $step;
			$near = $lo >= $floor
				/* translators: 1: smaller allowed quantity, 2: larger allowed quantity */
				? sprintf( __( '%1$s یا %2$s', 'kite-wholesale-pricing' ), self::fmt( $lo ), self::fmt( $hi ) )
				: self::fmt( max( $hi, $floor ) );
			/* translators: 1: step, 2: unit, 3: nearest allowed quantities */
			return sprintf( __( 'تعداد باید مضربی از %1$s %2$s باشد. نزدیک‌ترین تعداد مجاز: %3$s.', 'kite-wholesale-pricing' ), self::fmt( $step ), $unit, $near );
		}
		if ( $qty < $floor ) {
			/* translators: 1: minimum quantity, 2: unit */
			return sprintf( __( 'کمترین تعداد قابل سفارش %1$s %2$s است. برای سفارش کمتر با ما تماس بگیرید.', 'kite-wholesale-pricing' ), self::fmt( $floor ), $unit );
		}
		return '';
	}

	/** نمایش عدد با اعشار فقط در صورت نیاز (مثلاً ۱٫۵ کیلوگرم). */
	public static function fmt( $number ) {
		$number = (float) $number;
		return number_format_i18n( $number, floor( $number ) === $number ? 0 : 2 );
	}

	public static function to_latin_digits( $text ) {
		return strtr(
			(string) $text,
			array(
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
				'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
				'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
				'٫' => '.',
			)
		);
	}
}

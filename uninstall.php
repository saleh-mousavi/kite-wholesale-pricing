<?php
/**
 * حذف تنظیمات افزونه هنگام پاک کردن آن. متای محصولات دست نمی‌خورد تا با نصب دوباره چیزی از دست نرود.
 *
 * @package KiteWholesalePricing
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'kwp_tiers', 'kwp_floor_ratio', 'kwp_use_sale_price','kwp_default_unit', 'kwp_no_price_text', 'kwp_inquiry_text', 'kwp_accent' ) as $kwp_option ) {
	delete_option( $kwp_option );
}

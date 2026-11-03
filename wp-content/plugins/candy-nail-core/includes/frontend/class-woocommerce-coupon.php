<?php

if (!defined('ABSPATH')) {
    exit;
}

class CN_WooCommerce_Coupon
{
    public static function init()
    {
        add_filter(
            'woocommerce_coupons_enabled',
            [self::class, 'disable_cart_coupon'],
            10
        );
    }

    public static function disable_cart_coupon($enabled)
    {
        if (is_cart()) {
            return false;
        }

        return $enabled;
    }
}
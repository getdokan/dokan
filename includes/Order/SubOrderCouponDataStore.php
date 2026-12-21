<?php

namespace WeDevs\Dokan\Order;

use WC_Coupon;
use WC_Coupon_Data_Store_CPT;

// don't call the file directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Coupon data store that leaves usage counts unchanged while a coupon edit is copied to a sub-order.
 *
 * @since 5.3.10
 */
class SubOrderCouponDataStore extends WC_Coupon_Data_Store_CPT {

    /**
     * Keep the usage count; the parent order already counted this use.
     *
     * @since 5.3.10
     *
     * @param WC_Coupon $coupon  Coupon object.
     * @param string    $used_by User ID or billing email.
     * @param mixed     $order   Order object.
     *
     * @return int
     */
    public function increase_usage_count( &$coupon, $used_by = '', $order = null ) {
        return $coupon->get_usage_count( 'edit' );
    }

    /**
     * Keep the usage count; the parent order already released this use.
     *
     * @since 5.3.10
     *
     * @param WC_Coupon $coupon  Coupon object.
     * @param string    $used_by User ID or billing email.
     *
     * @return int
     */
    public function decrease_usage_count( &$coupon, $used_by = '' ) {
        return $coupon->get_usage_count( 'edit' );
    }
}

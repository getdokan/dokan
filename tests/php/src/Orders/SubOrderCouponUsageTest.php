<?php

namespace WeDevs\Dokan\Test\Orders;

use WC_Coupon;
use WC_Order;
use WeDevs\Dokan\Order\Manager;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * A coupon used on a multi-vendor order counts one use, on the parent order.
 *
 * @group orders
 * @group coupon
 */
class SubOrderCouponUsageTest extends DokanTestCase {

    public function test_multi_vendor_checkout_counts_one_coupon_use() {
        $code     = $this->create_percent_coupon();
        $order_id = $this->place_order( [ $this->seller_id1, $this->seller_id2 ], $code );

        $sub_orders = dokan()->order->get_child_orders( $order_id );
        $this->assertCount( 2, $sub_orders );

        foreach ( $sub_orders as $sub_order ) {
            $this->assertContains( $code, $sub_order->get_coupon_codes() );
            $this->assertSame( 'yes', $sub_order->get_meta( Manager::COUPON_USAGE_ON_PARENT_META ) );
        }

        $coupon = new WC_Coupon( $code );
        $this->assertSame( 1, $coupon->get_usage_count() );
        $this->assertCount( 1, $coupon->get_used_by() );
    }

    public function test_single_vendor_checkout_counts_one_coupon_use() {
        $code = $this->create_percent_coupon();
        $this->place_order( [ $this->seller_id1 ], $code );

        $this->assertSame( 1, ( new WC_Coupon( $code ) )->get_usage_count() );
    }

    public function test_cancelling_the_order_gives_the_use_back() {
        $code     = $this->create_percent_coupon();
        $order_id = $this->place_order( [ $this->seller_id1, $this->seller_id2 ], $code );

        wc_get_order( $order_id )->update_status( 'cancelled' );

        $this->assertSame( 0, ( new WC_Coupon( $code ) )->get_usage_count() );
    }

    public function test_cancelling_an_on_hold_order_gives_the_use_back() {
        $code     = $this->create_percent_coupon();
        $order_id = $this->place_order( [ $this->seller_id1, $this->seller_id2 ], $code, 'on-hold' );

        wc_get_order( $order_id )->update_status( 'cancelled' );

        $this->assertSame( 0, ( new WC_Coupon( $code ) )->get_usage_count() );
    }

    public function test_cancelling_one_sub_order_keeps_the_use() {
        $code     = $this->create_percent_coupon();
        $order_id = $this->place_order( [ $this->seller_id1, $this->seller_id2 ], $code );

        $sub_orders = dokan()->order->get_child_orders( $order_id );
        reset( $sub_orders )->update_status( 'cancelled' );

        $this->assertSame( 1, ( new WC_Coupon( $code ) )->get_usage_count() );
    }

    public function test_coupon_added_to_and_removed_from_parent_after_checkout_counts_once() {
        $code     = $this->create_percent_coupon();
        $order_id = $this->place_order( [ $this->seller_id1, $this->seller_id2 ], $code );
        $late     = $this->create_percent_coupon();

        wc_get_order( $order_id )->apply_coupon( $late );

        foreach ( dokan()->order->get_child_orders( $order_id ) as $sub_order ) {
            $this->assertContains( $late, $sub_order->get_coupon_codes() );
        }
        $this->assertSame( 1, ( new WC_Coupon( $late ) )->get_usage_count() );
        $this->assertSame( 1, ( new WC_Coupon( $code ) )->get_usage_count() );

        $order = wc_get_order( $order_id );
        $order->remove_coupon( $late );
        $order->save();

        foreach ( dokan()->order->get_child_orders( $order_id ) as $sub_order ) {
            $this->assertNotContains( $late, $sub_order->get_coupon_codes() );
        }
        $this->assertSame( 0, ( new WC_Coupon( $late ) )->get_usage_count() );
        $this->assertSame( 1, ( new WC_Coupon( $code ) )->get_usage_count() );
    }

    public function test_sub_order_created_before_the_fix_keeps_woocommerce_counting() {
        $code     = $this->create_percent_coupon();
        $order_id = $this->place_order( [ $this->seller_id1, $this->seller_id2 ], $code );

        // Recreate a sub-order counted the old way: own use recorded, no marker.
        $sub_orders = dokan()->order->get_child_orders( $order_id );
        $legacy     = reset( $sub_orders );
        $legacy->delete_meta_data( Manager::COUPON_USAGE_ON_PARENT_META );
        $legacy->save();
        ( new WC_Coupon( $code ) )->increase_usage_count( $legacy->get_customer_id() );
        $this->assertSame( 2, ( new WC_Coupon( $code ) )->get_usage_count() );

        wc_get_order( $legacy->get_id() )->update_status( 'cancelled' );

        $this->assertSame( 1, ( new WC_Coupon( $code ) )->get_usage_count() );
    }

    /**
     * Create a 10% coupon with no restrictions.
     *
     * @return string Coupon code.
     */
    private function create_percent_coupon(): string {
        $meta   = [
            'discount_type' => 'percent',
            'coupon_amount' => 10,
        ];
        $coupon = new WC_Coupon( $this->factory()->coupon->create( [ 'meta' => $meta ] ) );

        return $coupon->get_code();
    }

    /**
     * Place an order the way checkout does: pending parent, vendor split, then payment.
     *
     * @param int[]  $seller_ids  One product per vendor.
     * @param string $code        Coupon code.
     * @param string $paid_status Status after payment.
     *
     * @return int Parent order ID.
     */
    private function place_order( array $seller_ids, string $code, string $paid_status = 'processing' ): int {
        $order = wc_create_order( [ 'customer_id' => $this->customer_id ] );

        foreach ( $seller_ids as $seller_id ) {
            $product_id = $this->factory()->product->set_seller_id( $seller_id )->create(
                [
                    'name'          => 'Coupon usage product',
                    'regular_price' => 10,
                    'price'         => 10,
                ]
            );
            $order->add_product( wc_get_product( $product_id ), 1 );
        }

        $order->apply_coupon( $code );
        $order->calculate_totals();
        $order->save();

        do_action( 'woocommerce_checkout_update_order_meta', $order->get_id() );

        /** @var WC_Order $order */
        $order = wc_get_order( $order->get_id() );
        $order->update_status( $paid_status );

        return $order->get_id();
    }
}

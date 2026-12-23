<?php

namespace WeDevs\Dokan\Test\Orders;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group orders
 * @group order-status
 */
class OrderStatusChangeTest extends DokanTestCase {

    /**
     * Test standard status transitions that should be allowed
     *
     * @dataProvider allowed_status_transitions
     *
     * @param string $from The initial status
     * @param string $to The status to transition to
     */
    public function test_allowed_status_transitions( string $from, string $to ) {
        $this->verify_status_transition( $from, $to, true );
    }

    /**
     * Test status transitions that should be blocked
     *
     * @dataProvider not_allowed_status_transitions
     *
     * @param string $from The initial status
     * @param string $to The status to transition to
     */
    public function test_blocked_status_transitions( string $from, string $to ) {
        $this->verify_status_transition( $from, $to, false );
    }

    /**
     * Test custom status transitions
     *
     * @see \Automattic\WooCommerce\Blocks\Domain\Services\DraftOrders
     *
     * @dataProvider custom_status_transitions
     *
     * @param string $from The initial status
     * @param string $to The status to transition to
     */
    public function test_custom_status_transitions( string $from, string $to ) {
        add_filter(
            'wc_order_statuses', function ( $statuses ) {
				$statuses['wc-checkout-draft'] = _x( 'Checkout Draft', 'Order status', 'dokan-lite' );
				$statuses['wc-delivered'] = _x( 'Delivered', 'Order status', 'dokan-lite' );

				return $statuses;
			}
        );

        $this->verify_status_transition( $from, $to, true );
    }

    /**
     * Test that sub-orders follow parent order status changes when allowed
     */
    public function test_sub_orders_status_sync() {
        $order = $this->create_order( 'pending' );

        $order->update_status( 'processing' );

        // Verify parent order status
        $this->assertEquals( 'processing', $order->get_status() );

        // Refresh sub-orders
        $sub_orders = dokan()->order->get_child_orders( $order->get_id() );

        // Verify all sub-orders followed the status change
        foreach ( $sub_orders as $sub_order ) {
            $this->assertEquals( 'processing', $sub_order->get_status() );
        }
    }

    /**
     * Test the 'any' status transition rule for pending orders
     *
     * @see \Automattic\WooCommerce\Blocks\Domain\Services\DraftOrders
     *
     * @dataProvider pending_to_any_status
     *
     * @param string $from The initial status
     * @param string $to The status to transition to
     */
    public function test_pending_to_any_status( string $from, string $to ) {
        add_filter(
            'wc_order_statuses', function ( $statuses ) {
				$statuses['wc-checkout-draft'] = _x( 'Checkout Draft', 'Order status', 'dokan-lite' );

				return $statuses;
			}
        );
        $this->verify_status_transition( $from, $to, true );
    }

    /**
     * Test status transitions with custom whitelist filter
     */
    public function test_custom_whitelist_filter() {
        add_filter(
            'dokan_sub_order_status_update_whitelist', function ( $whitelist ) {
				$whitelist['wc-completed'][] = 'wc-processing';
				return $whitelist;
			}
        );

        // This should now be allowed due to our custom filter
        $this->verify_status_transition( 'completed', 'processing', true );

        // Cleanup
        remove_all_filters( 'dokan_sub_order_status_update_whitelist' );
    }

    /**
     * Cancelling an on-hold parent returns each product's stock once.
     *
     * The sub-orders reduce the stock; the parent must not restore it as well
     * when the cancellation cascades to them.
     */
    public function test_cancelling_on_hold_parent_restores_stock_once() {
        update_option( 'woocommerce_manage_stock', 'yes' );

        $params = $this->get_multi_vendor_order_data();
        $params['status'] = 'pending';
        foreach ( $params['line_items'] as $key => $line_item ) {
            $params['line_items'][ $key ]['product']['manage_stock']   = true;
            $params['line_items'][ $key ]['product']['stock_quantity'] = 10;
        }

        $order = wc_get_order( $this->create_multi_vendor_order( $params ) );

        $product_ids = [];
        foreach ( $order->get_items() as $item ) {
            $product_ids[ $item->get_product_id() ] = $item->get_quantity();
        }

        $order->update_status( 'on-hold' );

        foreach ( $product_ids as $product_id => $qty ) {
            $this->assertSame( 10 - $qty, wc_get_product( $product_id )->get_stock_quantity(), 'Sub-orders reduce stock once.' );
        }

        $order = wc_get_order( $order->get_id() );
        $order->update_status( 'cancelled' );

        foreach ( dokan()->order->get_child_orders( $order->get_id() ) as $sub_order ) {
            $this->assertSame( 'cancelled', $sub_order->get_status() );
        }

        foreach ( array_keys( $product_ids ) as $product_id ) {
            $this->assertSame( 10, wc_get_product( $product_id )->get_stock_quantity(), 'Stock is restored once.' );
        }
    }

    /**
     * An order the Store Admin creates in wp-admin reduces stock on the parent before it is split.
     *
     * The sub-orders copy the parent items' `_reduced_stock`, so they do not reduce the stock again,
     * and cancelling the parent gives the stock back once, through the sub-orders.
     */
    public function test_admin_created_order_reduces_and_restores_stock_once() {
        update_option( 'woocommerce_manage_stock', 'yes' );

        $quantities = [];
        $order      = wc_create_order( [ 'customer_id' => $this->customer_id ] );
        $lines      = [
            $this->seller_id1 => 3,
            $this->seller_id2 => 2,
        ];

        foreach ( $lines as $seller_id => $qty ) {
            $product_id = $this->factory()->product->set_seller_id( $seller_id )->create(
                [
                    'name'           => 'Admin Order Product ' . $seller_id,
                    'regular_price'  => 10,
                    'price'          => 10,
                    'manage_stock'   => true,
                    'stock_quantity' => 10,
                ]
            );

            $order->add_product( wc_get_product( $product_id ), $qty );
            $quantities[ $product_id ] = $qty;
        }

        $order->calculate_totals();
        $order->save();

        // The order is split in on_order_status_change(), which only runs in wp-admin.
        set_current_screen( 'edit-shop_order' );

        $order = wc_get_order( $order->get_id() );
        $order->update_status( 'processing' );

        $order = wc_get_order( $order->get_id() );

        $this->assertTrue( $order->get_order_stock_reduced(), 'The parent reduced the stock before it was split.' );
        $this->assertCount( 2, dokan()->order->get_child_orders( $order->get_id() ) );

        foreach ( $quantities as $product_id => $qty ) {
            $this->assertSame( 10 - $qty, wc_get_product( $product_id )->get_stock_quantity(), 'Stock is reduced once.' );
        }

        $order->update_status( 'cancelled' );

        foreach ( dokan()->order->get_child_orders( $order->get_id() ) as $sub_order ) {
            $this->assertSame( 'cancelled', $sub_order->get_status() );
        }

        foreach ( array_keys( $quantities ) as $product_id ) {
            $this->assertSame( 10, wc_get_product( $product_id )->get_stock_quantity(), 'Stock is restored once.' );
        }

        set_current_screen( 'front' );
    }

    /**
     * Helper method to verify status transitions
     */
    private function verify_status_transition( $from_status, $to_status, $should_change ) {
        $order = $this->create_order( $from_status );
        $sub_orders = dokan()->order->get_child_orders( $order->get_id() );

        // Verify initial status
        $this->assertEquals( $from_status, $order->get_status() );
        foreach ( $sub_orders as $sub_order ) {
            $this->assertEquals( $from_status, $sub_order->get_status() );
        }

        // Attempt status change
        $order->update_status( $to_status );

        // Verify parent order status
        $this->assertEquals( $to_status, $order->get_status() );

        // Refresh sub-orders
        $sub_orders = dokan()->order->get_child_orders( $order->get_id() );

        // If should change is true, verify new status, otherwise verify old status maintained
        $expected_status = $should_change ? $to_status : $from_status;

        foreach ( $sub_orders as $sub_order ) {
            $this->assertEquals( $expected_status, $sub_order->get_status() );
        }
    }

    /**
     * Create test order with initial status
     */
    private function create_order( string $status ) {
        $params = $this->get_multi_vendor_order_data();
        $params['status'] = $status;

        $order_id = $this->create_multi_vendor_order( $params );

        return wc_get_order( $order_id );
    }

    /**
     * Data provider for allowed status transitions
     */
    public function allowed_status_transitions(): array {
        return [
            [ 'pending', 'processing' ],
            [ 'pending', 'on-hold' ],
            [ 'on-hold', 'processing' ],
            [ 'processing', 'completed' ],
            [ 'pending', 'cancelled' ],
            [ 'completed', 'refunded' ],
            // The sub-order whitelist has allowed wc-processing => wc-cancelled since
            // #2354. Cancelling the parent must cancel the vendor's sub-order, otherwise
            // vendors keep fulfilling an order the customer already cancelled.
            [ 'processing', 'cancelled' ],
            // Cancelling an on-hold parent must cancel its on-hold sub-orders (dokan-pro#6444).
            [ 'on-hold', 'cancelled' ],
        ];
    }

    /**
     * Data provider for blocked status transitions
     */
    public function not_allowed_status_transitions(): array {
        return [
            [ 'completed', 'processing' ],
            [ 'refunded', 'completed' ],
            [ 'cancelled', 'processing' ],
            [ 'on-hold', 'refunded' ],
        ];
    }

    /**
     * Data provider for pending to any status transitions
     */
    public function pending_to_any_status(): array {
        return [
            [ 'pending', 'processing' ],
            [ 'pending', 'on-hold' ],
            [ 'pending', 'completed' ],
            [ 'pending', 'cancelled' ],
            [ 'pending', 'refunded' ],
            [ 'pending', 'checkout-draft' ],
        ];
    }

    /**
     * Data provider for custom status transitions
     */
    public function custom_status_transitions(): array {
        return [
            [ 'pending', 'checkout-draft' ],
            [ 'checkout-draft', 'processing' ],
            [ 'checkout-draft', 'delivered' ],
        ];
    }

    public function tearDown(): void {
        parent::tearDown();
        remove_all_filters( 'dokan_sub_order_status_update_whitelist' );
        remove_all_filters( 'wc_order_statuses' );
    }
}

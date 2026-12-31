<?php

namespace WeDevs\Dokan\Test\CJDropshipping;

use WeDevs\Dokan\CJDropshipping\Data\LinkRepository;
use WeDevs\Dokan\CJDropshipping\Data\Schema;
use WeDevs\Dokan\CJDropshipping\Order\Fulfilment;
use WeDevs\Dokan\CJDropshipping\Order\Panel;
use WeDevs\Dokan\CJDropshipping\Settings;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;

/**
 * CJ panel on the vendor's order page.
 *
 * @since DOKAN_SINCE
 *
 * @group cj-dropshipping
 */
class OrderPanelTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();

        Schema::install();
        update_option( Settings::OPTION, [ 'enabled' => 'on' ] );
        add_filter( 'pre_wp_mail', '__return_true' );
    }

    protected function cj_order( int $vendor_id, array $warehouses = [ 'CN' ] ): \WC_Order {
        $order = wc_create_order();

        foreach ( $warehouses as $i => $warehouse ) {
            $item = new \WC_Order_Item_Product();
            $item->set_name( 'Case ' . $i );
            $item->set_quantity( 2 );
            $item->add_meta_data( '_dokan_cj_vid', 'V' . $i, true );
            $item->add_meta_data( '_dokan_cj_sku', 'CJ-V' . $i, true );
            $item->add_meta_data( '_dokan_cj_cost', '2.50', true );
            $item->add_meta_data( '_dokan_cj_warehouse', $warehouse, true );
            $order->add_item( $item );
        }

        $order->set_shipping_country( 'MX' );
        $order->set_shipping_address_1( 'Calle 1' );
        $order->set_status( 'processing' );
        $order->update_meta_data( '_dokan_vendor_id', $vendor_id );
        $order->save();

        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'dokan_orders', [
				'order_id'     => $order->get_id(),
				'seller_id'    => $vendor_id,
				'order_total'  => 10,
				'net_amount'   => 10,
				'order_status' => 'wc-processing',
			]
        );

        return $order;
    }

    protected function save( int $order_id, array $body ) {
        $request = new WP_REST_Request( 'POST', '/dokan/v1/cj-dropshipping/orders/' . $order_id );
        $request->set_body_params( $body );

        return rest_do_request( $request );
    }

    public function test_groups_by_warehouse_with_cj_cost() {
        $groups = ( new Fulfilment() )->groups( $this->cj_order( $this->seller_id1, [ 'CN', 'US', 'CN' ] ) );

        $this->assertSame( [ 'CN', 'US' ], array_keys( $groups ) );
        $this->assertCount( 2, $groups['CN']['items'] );
        $this->assertEquals( 10.0, $groups['CN']['cost'], '2 items x 2 qty x 2.50' );
    }

    public function test_only_the_owner_can_save_and_duplicates_are_reported() {
        $order = $this->cj_order( $this->seller_id1 );
        $other = $this->cj_order( $this->seller_id1 );

        wp_set_current_user( $this->seller_id2 );
        $this->assertSame( 404, $this->save( $order->get_id(), [ 'warehouse' => 'CN', 'cj_order_no' => 'X' ] )->get_status() ); // phpcs:ignore

        wp_set_current_user( $this->seller_id1 );
        $this->assertSame( 200, $this->save( $other->get_id(), [ 'warehouse' => 'CN', 'cj_order_no' => 'CJ-1' ] )->get_status() ); // phpcs:ignore

        $response = $this->save( $order->get_id(), [ 'warehouse' => 'CN', 'cj_order_no' => 'CJ-1', 'tracking_no' => 'YT1' ] ); // phpcs:ignore
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [ $other->get_order_number() ], $response->get_data()['duplicates'] );
        $this->assertTrue( $response->get_data()['fully_ordered'] );

        $notes = wp_list_pluck( wc_get_order_notes( [ 'order_id' => $order->get_id() ] ), 'content' );
        $this->assertNotEmpty( preg_grep( '/Ordered on CJ: CJ-1/', $notes ) );
        $this->assertNotEmpty( preg_grep( '/CJ tracking number: YT1/', $notes ) );
    }

    public function test_mark_delivered_needs_every_group_ordered_then_completes() {
        $order = $this->cj_order( $this->seller_id1, [ 'CN', 'US' ] );
        wp_set_current_user( $this->seller_id1 );
        $delivered = new WP_REST_Request( 'POST', '/dokan/v1/cj-dropshipping/orders/' . $order->get_id() . '/delivered' );

        $this->save( $order->get_id(), [ 'warehouse' => 'CN', 'cj_order_no' => 'CJ-A' ] ); // phpcs:ignore
        $this->assertSame( 400, rest_do_request( $delivered )->get_status() );

        $this->save( $order->get_id(), [ 'warehouse' => 'US', 'cj_order_no' => 'CJ-B' ] ); // phpcs:ignore
        $this->assertSame( 200, rest_do_request( $delivered )->get_status() );
        $this->assertSame( 'completed', wc_get_order( $order->get_id() )->get_status() );
    }

    public function test_order_changed_after_ordering_on_cj_is_flagged_once() {
        $order = $this->cj_order( $this->seller_id1 );
        ( new Fulfilment() )->save( $order, $this->seller_id1, 'CN', 'CJ-9', '' );
        $order = wc_get_order( $order->get_id() );

        $this->assertFalse( Fulfilment::changed_since_ordered( $order ) );

        $order->set_shipping_address_1( 'Calle 2' );
        $order->save();
        $order = wc_get_order( $order->get_id() );

        $this->assertTrue( Fulfilment::changed_since_ordered( $order ) );
        $this->assertNotEmpty( $order->get_meta( Fulfilment::CHANGED_META ) );
    }

    public function test_cancelled_or_refunded_after_ordering_on_cj_warns_and_emails_again() {
        $sent = [];
        add_filter(
            'pre_wp_mail',
            static function ( $short, $mail ) use ( &$sent ) {
                // WooCommerce's own status emails go out too; count only the CJ ones.
                if ( false !== strpos( $mail['subject'], 'after you ordered on CJ' ) ) {
                    $sent[] = $mail['subject'];
                }

                return true;
            },
            5,
            2
        );

        $order = $this->cj_order( $this->seller_id1 );
        ( new Fulfilment() )->save( $order, $this->seller_id1, 'CN', 'CJ-9', '' );
        $order = wc_get_order( $order->get_id() );

        $order->set_shipping_address_1( 'Calle 2' );
        $order->save();
        $order = wc_get_order( $order->get_id() );
        $this->assertSame( 'changed', Fulfilment::change_reason( $order ) );

        $order->update_status( 'cancelled' );
        $order = wc_get_order( $order->get_id() );

        $this->assertSame( 'cancelled', Fulfilment::change_reason( $order ) );
        $this->assertSame( 'cancelled', $order->get_meta( Fulfilment::CHANGED_META ) );
        $this->assertCount( 2, $sent );
        $this->assertStringContainsString( 'was cancelled after you ordered on CJ', $sent[1] );

        wp_set_current_user( $this->seller_id1 );
        ob_start();
        ( new Panel() )->render( $order );
        $this->assertStringContainsString( 'Cancel your CJ order', ob_get_clean() );

        // A refund after the cancellation asks for the same thing, so no second email.
        $order->update_status( 'refunded' );
        $this->assertSame( 'refunded', Fulfilment::change_reason( wc_get_order( $order->get_id() ) ) );
        $this->assertCount( 2, $sent );
    }

    public function test_cancelling_an_order_not_yet_ordered_on_cj_sends_nothing() {
        $order = $this->cj_order( $this->seller_id1 );
        $order->update_status( 'cancelled' );

        $this->assertSame( '', Fulfilment::change_reason( wc_get_order( $order->get_id() ) ) );
    }

    public function test_order_list_asks_to_order_on_cj_only_once_paid() {
        $order = $this->cj_order( $this->seller_id1 );
        $flags = static fn( $o ) => ( new Panel() )->add_rest_flags( new \WP_REST_Response( [] ), wc_get_order( $o->get_id() ) )->get_data()['dokan_cj'];

        $this->assertTrue( $flags( $order )['to_order'] );

        foreach ( [ 'on-hold', 'pending', 'cancelled', 'refunded', 'completed' ] as $status ) {
            $order->set_status( $status );
            $order->save();
            $this->assertFalse( $flags( $order )['to_order'], $status );
        }

        $order->set_status( 'processing' );
        $order->save();
        ( new Fulfilment() )->save( wc_get_order( $order->get_id() ), $this->seller_id1, 'CN', 'CJ-7', '' );
        $order->update_status( 'cancelled' );

        // Already ordered on CJ: the badge stays so the vendor sees the cancellation.
        $this->assertTrue( $flags( $order )['ordered'] );
        $this->assertFalse( $flags( $order )['to_order'] );
    }

    public function test_unpaid_order_panel_says_to_wait_for_payment() {
        $order = $this->cj_order( $this->seller_id1 );
        $order->set_status( 'on-hold' );
        $order->save();

        wp_set_current_user( $this->seller_id1 );
        ob_start();
        ( new Panel() )->render( wc_get_order( $order->get_id() ) );
        $this->assertStringContainsString( 'cj-unpaid', ob_get_clean() );

        $order->set_status( 'cancelled' );
        $order->save();
        ob_start();
        ( new Panel() )->render( wc_get_order( $order->get_id() ) );
        $this->assertStringNotContainsString( 'cj-unpaid', ob_get_clean() );
    }

    public function test_cj_products_cannot_be_added_to_manual_orders() {
        $product = $this->factory()->product->create_and_get();
        ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'V9', 'P9' );
        $plain = $this->factory()->product->create_and_get();

        $panel = new Panel();
        $this->assertTrue( is_wp_error( $panel->block_manual_add( null, $product ) ) );
        $this->assertNull( $panel->block_manual_add( null, $plain ) );
    }

    public function test_awaiting_lists_paid_orders_not_yet_ordered_on_cj() {
        $waiting = $this->cj_order( $this->seller_id1 );
        $done    = $this->cj_order( $this->seller_id1 );
        ( new Fulfilment() )->save( $done, $this->seller_id1, 'CN', 'CJ-5', '' );

        $this->assertSame( [ $waiting->get_id() ], ( new Fulfilment() )->awaiting( $this->seller_id1 ) );
    }

    public function test_delivered_only_for_processing_orders_and_rest_orders_reject_cj_items() {
        $order = $this->cj_order( $this->seller_id1 );
        ( new Fulfilment() )->save( $order, $this->seller_id1, 'CN', 'CJ-7', '' );
        $order->set_status( 'refunded' );
        $order->save();

        $this->assertSame( 'dokan_cj_not_processing', ( new Fulfilment() )->mark_delivered( wc_get_order( $order->get_id() ) )->get_error_code() );

        $product = $this->factory()->product->create_and_get();
        ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'V8', 'P8' );
        $manual = new \WC_Order();
        $item   = new \WC_Order_Item_Product();
        $item->set_product( $product );
        $manual->add_item( $item );

        $this->assertSame( 'dokan_cj_manual_order', ( new Panel() )->block_rest_add( $manual, null, true )->get_error_code() );
    }

    public function test_freight_ignores_shipping_lines_without_cj_routes() {
        $order    = $this->cj_order( $this->seller_id1 );
        $shipping = new \WC_Order_Item_Shipping();
        $shipping->add_meta_data( '_dokan_cj_groups', '', true );
        $order->add_item( $shipping );
        $order->save();

        $this->assertSame( [], Fulfilment::quoted_freight( wc_get_order( $order->get_id() ) ) );
    }

    public function test_orders_cj_does_not_cover_get_the_warning_and_the_list_flag() {
        $order      = $this->cj_order( $this->seller_id1 );
        $fulfilment = new Fulfilment();

        $this->assertSame( '', $fulfilment->no_cover( $order ) );

        $order->set_shipping_country( 'NG' );
        $order->save();
        $this->assertSame( 'country', $fulfilment->no_cover( $order ) );

        $order->set_shipping_country( 'MX' );
        foreach ( $order->get_items() as $item ) {
            $item->update_meta_data( '_dokan_cj_method', 'CJPacket Postal' );
            $item->save();
        }
        $order->save();
        $this->assertSame( 'method', $fulfilment->no_cover( $order ) );

        $response = ( new Panel() )->add_rest_flags( new \WP_REST_Response( [] ), $order );
        $this->assertTrue( $response->get_data()['dokan_cj']['no_cover'] );

        wp_set_current_user( $this->seller_id1 );
        ob_start();
        ( new Panel() )->render( wc_get_order( $order->get_id() ) );
        $html = ob_get_clean();
        $this->assertStringContainsString( 'cj-no-cover', $html );
        $this->assertStringContainsString( 'CJ takes no disputes for this shipping method', $html );
    }

    public function test_empty_boxes_are_not_saved_and_clearing_saved_numbers_says_so() {
        $order      = $this->cj_order( $this->seller_id1 );
        $fulfilment = new Fulfilment();
        $group      = array_key_first( $fulfilment->groups( $order ) );

        $empty = $fulfilment->save( $order, $this->seller_id1, $group, '', '' );
        $this->assertWPError( $empty );
        $this->assertSame( 'dokan_cj_order_no_missing', $empty->get_error_code() );

        $tracking_only = $fulfilment->save( $order, $this->seller_id1, $group, '', 'TRK1' );
        $this->assertSame( 'dokan_cj_order_no_missing', $tracking_only->get_error_code(), 'Tracking needs a CJ order number' );

        $saved = $fulfilment->save( $order, $this->seller_id1, $group, 'CJ-1', 'TRK1' );
        $this->assertFalse( $saved['cleared'] );

        $cleared = $fulfilment->save( wc_get_order( $order->get_id() ), $this->seller_id1, $group, '', '' );
        $this->assertTrue( $cleared['cleared'], 'Emptying saved numbers clears them' );
    }
}

<?php

namespace WeDevs\Dokan\Test\Orders;

use WeDevs\Dokan\Order\Hooks;
use WeDevs\Dokan\REST\OrderController;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Response;

/**
 * @group orders
 * @group rest-order-split
 */
class RestOrderSplitTest extends DokanTestCase {

    /**
     * WooCommerce's order routes create the orders under test.
     *
     * @var string
     */
    protected $namespace = 'wc/v3';

    /**
     * Orders created while a test runs: the order itself and its Suborders.
     *
     * @var int
     */
    protected int $created_orders = 0;

    public function set_up() {
        parent::set_up();

        wp_set_current_user( $this->admin_id );

        add_action( 'woocommerce_new_order', [ $this, 'count_created_order' ] );
    }

    public function count_created_order(): void {
        ++$this->created_orders;
    }

    /**
     * Every REST order controller version is built on rest_api_init, and none of them may add the hooks again.
     *
     * @dataProvider order_create_hooks
     *
     * @param string $hook
     *
     * @return void
     */
    public function test_order_create_hook_is_registered_once( string $hook ): void {
        $this->assertSame( 1, $this->count_callbacks_of( $hook, Hooks::class ) );
        $this->assertSame( 0, $this->count_callbacks_of( $hook, OrderController::class ) );
    }

    public function order_create_hooks(): array {
        return [
            'order author'   => [ 'woocommerce_new_order_data' ],
            'parent marker'  => [ 'woocommerce_rest_pre_insert_shop_order_object' ],
            'Suborder split' => [ 'woocommerce_rest_insert_shop_order_object' ],
        ];
    }

    public function test_multi_vendor_rest_order_gets_one_suborder_per_vendor(): void {
        $response = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] );

        $this->assertSame( 201, $response->get_status() );

        $vendor_ids = array_map(
            fn( $suborder ) => (int) $suborder->get_meta( '_dokan_vendor_id' ),
            dokan()->order->get_child_orders( $response->get_data()['id'] )
        );

        $this->assertEqualsCanonicalizing( [ $this->seller_id1, $this->seller_id2 ], $vendor_ids );
        $this->assertSame( 3, $this->created_orders, 'Only the order and one Suborder per vendor are created.' );
    }

    public function test_single_vendor_rest_order_gets_no_suborder(): void {
        $response = $this->create_rest_order( [ $this->seller_id1 ] );

        $this->assertSame( 201, $response->get_status() );

        $order = wc_get_order( $response->get_data()['id'] );

        $this->assertEmpty( dokan()->order->get_child_orders( $order->get_id() ) );
        $this->assertSame( $this->seller_id1, (int) $order->get_meta( '_dokan_vendor_id' ) );
        $this->assertSame( 1, $this->created_orders );
    }

    public function test_status_update_keeps_the_suborders(): void {
        $order_id  = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] )->get_data()['id'];
        $suborders = $this->get_suborders_by_vendor( $order_id );

        $this->put_request( "orders/$order_id", [ 'status' => 'completed' ] );

        $updated = $this->get_suborders_by_vendor( $order_id );

        foreach ( [ $this->seller_id1, $this->seller_id2 ] as $vendor_id ) {
            $this->assertSame( $suborders[ $vendor_id ]->get_id(), $updated[ $vendor_id ]->get_id() );
            $this->assertSame( 'completed', $updated[ $vendor_id ]->get_status() );
        }

        $this->assertSame( 3, $this->created_orders );
    }

    public function test_line_item_update_edits_the_suborders_in_place(): void {
        $response  = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] );
        $order_id  = $response->get_data()['id'];
        $items     = $response->get_data()['line_items'];
        $suborders = $this->get_suborders_by_vendor( $order_id );
        $vendor3   = $this->factory()->seller->create();
        $product3  = $this->factory()->product->set_seller_id( $vendor3 )->create();

        $this->put_request(
            "orders/$order_id",
            [
                'line_items' => [
                    [
                        'id'       => $items[0]['id'],
                        'quantity' => 3,
                        'total'    => '30',
                    ],
                    [
                        'id'       => $items[1]['id'],
                        'quantity' => 0,
                    ],
                    [
                        'product_id' => $product3,
                        'quantity'   => 1,
                    ],
                ],
            ]
        );

        $updated = $this->get_suborders_by_vendor( $order_id );
        $edited  = $updated[ $this->seller_id1 ];

        $this->assertCount( 3, $updated );
        $this->assertSame( $suborders[ $this->seller_id1 ]->get_id(), $edited->get_id() );
        $this->assertSame( array_keys( $suborders[ $this->seller_id1 ]->get_items() ), array_keys( $edited->get_items() ) );
        $this->assertSame( 3, $edited->get_item_count() );
        $this->assertEquals( 30, $edited->get_total() );
        $this->assertSame( $suborders[ $this->seller_id2 ]->get_id(), $updated[ $this->seller_id2 ]->get_id() );
        $this->assertCount( 0, $updated[ $this->seller_id2 ]->get_items() );
        $this->assertSame( 1, $updated[ $vendor3 ]->get_item_count() );
    }

    /**
     * A vendor's shipping line follows the order, tax and earning included.
     *
     * @dataProvider shipping_changes
     *
     * @param array $change   Shipping line sent in the update; the vendor's first line when it has no method.
     * @param float $shipping Shipping of the vendor's Suborder afterwards.
     *
     * @return void
     */
    public function test_shipping_update_reaches_the_vendors_suborder( array $change, float $shipping ): void {
        global $wpdb;

        update_option( 'woocommerce_calc_taxes', 'yes' );
        \WC_Tax::_insert_tax_rate(
            [
                'tax_rate_country'  => '',
                'tax_rate'          => '10',
                'tax_rate_name'     => 'Tax',
                'tax_rate_shipping' => 1,
            ]
        );
        update_option( 'dokan_selling', array_merge( (array) get_option( 'dokan_selling', [] ), [ 'shipping_fee_recipient' => 'seller' ] ) );

        $line = fn( $vendor_id, $total ) => [
            'method_id'    => 'flat_rate',
            'method_title' => 'Flat rate',
            'total'        => $total,
            'meta_data'    => [
                [
                    'key'   => 'seller_id',
                    'value' => $vendor_id,
                ],
            ],
        ];

        $order_id = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] )->get_data()['id'];
        $response = $this->put_request( "orders/$order_id", [ 'shipping_lines' => [ $line( $this->seller_id1, '10' ), $line( $this->seller_id2, '5' ) ] ] );

        $before = $this->get_suborders_by_vendor( $order_id );
        $this->assertSame( 10.0, (float) $before[ $this->seller_id1 ]->get_shipping_total() );

        $earning = fn( $suborder ) => (float) $wpdb->get_var( $wpdb->prepare( "SELECT net_amount FROM {$wpdb->prefix}dokan_orders WHERE order_id = %d", $suborder->get_id() ) );
        $earned  = $earning( $before[ $this->seller_id1 ] );

        $change = isset( $change['new'] ) ? $line( $this->seller_id1, $change['new'] ) : array_merge( [ 'id' => $response->get_data()['shipping_lines'][0]['id'] ], $change );
        $this->put_request( "orders/$order_id", [ 'shipping_lines' => [ $change ] ] );

        $after = $this->get_suborders_by_vendor( $order_id );
        $this->assertSame( $before[ $this->seller_id1 ]->get_id(), $after[ $this->seller_id1 ]->get_id() );
        $this->assertSame( $shipping, (float) $after[ $this->seller_id1 ]->get_shipping_total() );
        $this->assertEqualsWithDelta( $shipping / 10, (float) $after[ $this->seller_id1 ]->get_shipping_tax(), 0.001 );
        $this->assertSame( 5.0, (float) $after[ $this->seller_id2 ]->get_shipping_total() );
        $this->assertEqualsWithDelta( $shipping - 10, $earning( $after[ $this->seller_id1 ] ) - $earned, 1.001, 'The vendor earning follows the shipping.' );

        $sum = array_sum( array_map( fn( $suborder ) => (float) $suborder->get_total(), $after ) );
        $this->assertEqualsWithDelta( (float) wc_get_order( $order_id )->get_total(), $sum, 0.001 );
    }

    public function shipping_changes(): array {
        return [
            'changed'     => [ [ 'total' => '20' ], 20.0 ],
            'removed'     => [ [ 'method_id' => null ], 0.0 ],
            'second line' => [ [ 'new' => '7' ], 17.0 ],
        ];
    }

    public function test_order_details_update_reaches_the_suborders(): void {
        $order_id = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] )->get_data()['id'];
        $customer = $this->factory()->user->create( [ 'role' => 'customer' ] );

        $this->put_request(
            "orders/$order_id",
            [
                'customer_id'    => $customer,
                'customer_note'  => 'Leave at the door',
                'payment_method' => 'cod',
                'shipping'       => [ 'address_1' => '9 New Street' ],
            ]
        );

        foreach ( $this->get_suborders_by_vendor( $order_id ) as $suborder ) {
            $this->assertSame( $customer, $suborder->get_customer_id() );
            $this->assertSame( 'Leave at the door', $suborder->get_customer_note() );
            $this->assertSame( 'cod', $suborder->get_payment_method() );
            $this->assertSame( '9 New Street', $suborder->get_shipping_address_1() );
        }

        $this->assertSame( 3, $this->created_orders );
    }

    public function test_copied_props_are_filterable(): void {
        $response = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] );
        $order_id = $response->get_data()['id'];

        add_filter( 'dokan_update_sub_order_props', fn( $props ) => array_diff( $props, [ 'customer_note' ] ) );
        add_filter( 'dokan_update_sub_order_item_props', fn( $props ) => array_diff( $props, [ 'name' ] ) );

        $this->put_request(
            "orders/$order_id",
            [
                'customer_note'  => 'Internal note',
                'payment_method' => 'cod',
                'line_items'     => [
                    [
                        'id'       => $response->get_data()['line_items'][0]['id'],
                        'name'     => 'Renamed item',
                        'quantity' => 2,
                    ],
                ],
            ]
        );

        $suborder = $this->get_suborders_by_vendor( $order_id )[ $this->seller_id1 ];
        $item     = current( $suborder->get_items() );

        $this->assertSame( '', $suborder->get_customer_note() );
        $this->assertSame( 'cod', $suborder->get_payment_method() );
        $this->assertNotSame( 'Renamed item', $item->get_name() );
        $this->assertSame( 2, $item->get_quantity() );
    }

    /**
     * @dataProvider product_changes
     *
     * @param bool $delete
     *
     * @return void
     */
    public function test_item_stays_in_its_suborder_after_its_product_changes( bool $delete ): void {
        $response = $this->create_rest_order( [ $this->seller_id1, $this->seller_id2 ] );
        $order_id = $response->get_data()['id'];
        $items    = $response->get_data()['line_items'];

        if ( $delete ) {
            wp_delete_post( $items[1]['product_id'], true );
        } else {
            wp_update_post(
                [
                    'ID'          => $items[1]['product_id'],
                    'post_author' => $this->factory()->seller->create(),
                ]
            );
        }

        $this->put_request(
            "orders/$order_id",
            [
                'line_items' => [
                    [
                        'id'       => $items[0]['id'],
                        'quantity' => 2,
                    ],
                ],
            ]
        );

        $suborders = $this->get_suborders_by_vendor( $order_id );

        $this->assertCount( 2, $suborders );
        $this->assertCount( 1, $suborders[ $this->seller_id2 ]->get_items() );
    }

    public function product_changes(): array {
        return [
            'deleted'                 => [ true ],
            'moved to another vendor' => [ false ],
        ];
    }

    /**
     * Get the Suborders of an order, keyed by vendor.
     *
     * @param int $order_id
     *
     * @return \WC_Order[]
     */
    protected function get_suborders_by_vendor( int $order_id ): array {
        $suborders = [];

        foreach ( dokan()->order->get_child_orders( $order_id ) as $suborder ) {
            $suborders[ (int) $suborder->get_meta( '_dokan_vendor_id' ) ] = $suborder;
        }

        return $suborders;
    }

    /**
     * Create an order through the WooCommerce REST API with one product of each given vendor.
     *
     * @param int[] $vendor_ids
     *
     * @return WP_REST_Response
     */
    protected function create_rest_order( array $vendor_ids ): WP_REST_Response {
        $line_items = [];

        foreach ( $vendor_ids as $vendor_id ) {
            $line_items[] = [
                'product_id' => $this->factory()->product->set_seller_id( $vendor_id )->create(),
                'quantity'   => 1,
            ];
        }

        return $this->post_request(
            'orders',
            [
                'status'     => 'processing',
                'line_items' => $line_items,
            ]
        );
    }

    /**
     * Count the callbacks on a hook that are bound to an instance of the given class.
     *
     * @param string $hook
     * @param string $class_name
     *
     * @return int
     */
    protected function count_callbacks_of( string $hook, string $class_name ): int {
        global $wp_filter;

        $count = 0;

        foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof $class_name ) {
                    ++$count;
                }
            }
        }

        return $count;
    }
}

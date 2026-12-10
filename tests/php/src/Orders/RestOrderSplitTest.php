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

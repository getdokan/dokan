<?php

namespace WeDevs\Dokan\Test\Orders;

use WC_Order;
use WC_Product_Simple;
use WeDevs\Dokan\Order\Admin\Permissions;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Utilities\OrderUtil;

/**
 * Products are not looked up in the orders table, and vendors keep access to their own orders only.
 *
 * @group orders
 * @group order-util
 */
class OrderLookupTest extends DokanTestCase {

    /**
     * Number of orders table queries run so far.
     *
     * @var int
     */
    protected $order_queries = 0;

    public function set_up() {
        parent::set_up();

        // The suite bootstrap returns true here, but WooCommerce only treats 'yes' as HPOS on.
        add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', [ $this, 'enable_hpos' ], 20 );
        add_filter( 'query', [ $this, 'watch_order_queries' ] );

        // The permission check only runs in wp-admin.
        set_current_screen( 'edit-product' );
        new Permissions();
    }

    public function tear_down() {
        set_current_screen( 'front' );
        remove_filter( 'query', [ $this, 'watch_order_queries' ] );
        remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', [ $this, 'enable_hpos' ], 20 );

        parent::tear_down();
    }

    public function enable_hpos() {
        return 'yes';
    }

    /**
     * Notice each query on the orders table.
     *
     * @param string $query
     *
     * @return string
     */
    public function watch_order_queries( $query ) {
        global $wpdb;

        if ( preg_match( "/FROM `?{$wpdb->prefix}wc_orders\b/", $query ) ) {
            ++$this->order_queries;
        }

        return $query;
    }

    /**
     * Create a product owned by the vendor.
     *
     * @param int $vendor_id
     *
     * @return int
     */
    protected function create_product( $vendor_id ) {
        $product = new WC_Product_Simple();
        $product->set_name( 'Lookup product' );
        $product->set_status( 'publish' );
        $product->save();

        wp_update_post(
            [
                'ID'          => $product->get_id(),
                'post_author' => $vendor_id,
            ]
        );

        return $product->get_id();
    }

    public function test_product_permission_check_does_not_query_orders() {
        $product_id = $this->create_product( $this->seller_id1 );

        $this->assertTrue( OrderUtil::is_hpos_enabled() );
        $this->order_queries = 0;

        $this->assertTrue( user_can( $this->admin_id, 'edit_post', $product_id ) );
        $this->assertSame( 0, $this->order_queries );
    }

    public function test_product_is_not_an_order_without_querying_orders() {
        $product_id = $this->create_product( $this->seller_id1 );

        $this->order_queries = 0;

        $this->assertFalse( OrderUtil::is_order( $product_id ) );
        $this->assertFalse( OrderUtil::is_order( get_post( $product_id ) ) );
        $this->assertSame( 0, $this->order_queries );
    }

    public function test_order_is_still_an_order() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        $this->assertTrue( OrderUtil::is_order( $order_id ) );
        $this->assertTrue( OrderUtil::is_order( wc_get_order( $order_id ) ) );
        $this->assertFalse( OrderUtil::is_order( $order_id, [ 'shop_order_refund' ] ) );
    }

    /**
     * The orders list hands the loaded order to every column of every row.
     */
    public function test_order_object_is_checked_without_querying_orders() {
        $order = wc_get_order( $this->create_single_vendor_order( $this->seller_id1 ) );

        $this->order_queries = 0;

        $this->assertTrue( OrderUtil::is_order( $order ) );
        $this->assertTrue( OrderUtil::is_order( $order, [ 'shop_order' ] ) );
        $this->assertFalse( OrderUtil::is_order( $order, [ 'shop_order_refund' ] ) );
        $this->assertSame( 0, $this->order_queries );
    }

    public function test_unsaved_order_object_is_not_an_order() {
        $this->assertFalse( OrderUtil::is_order( new WC_Order() ) );
    }

    /**
     * With HPOS on and sync off, WooCommerce keeps only a placeholder post for the order.
     */
    public function test_order_with_placeholder_post_is_still_an_order() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );
        set_post_type( $order_id, 'shop_order_placehold' );

        $this->assertTrue( OrderUtil::is_order( $order_id ) );
        $this->assertSame( [ 'edit_shop_orders' ], map_meta_cap( 'edit_post', $this->seller_id1, $order_id ) );
    }

    public function test_order_without_a_post_is_still_an_order() {
        global $wpdb;

        $order_id = $this->create_single_vendor_order( $this->seller_id1 );
        $wpdb->delete( $wpdb->posts, [ 'ID' => $order_id ] );
        clean_post_cache( $order_id );

        $this->assertTrue( OrderUtil::is_order( $order_id ) );
    }

    public function test_vendor_is_mapped_to_own_order_only() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        $this->assertSame( [ 'edit_shop_orders' ], map_meta_cap( 'edit_post', $this->seller_id1, $order_id ) );
        $this->assertNotSame( [ 'edit_shop_orders' ], map_meta_cap( 'edit_post', $this->seller_id2, $order_id ) );
    }
}

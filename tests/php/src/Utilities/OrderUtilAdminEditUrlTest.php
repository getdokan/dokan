<?php

namespace WeDevs\Dokan\Test\Utilities;

use Automattic\WooCommerce\Utilities\OrderUtil as WCOrderUtil;
use WC_Logger;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Utilities\OrderUtil;

/**
 * @group order-util
 */
class OrderUtilAdminEditUrlTest extends DokanTestCase {

    private $logger;

    public function set_up() {
        parent::set_up();

        // The suite bootstrap returns true here, but WooCommerce only treats 'yes' as HPOS on.
        add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', [ $this, 'enable_hpos' ], 20 );

        $this->logger = new class() extends WC_Logger {
            public $messages = [];

            public function log( $level, $message, $context = [] ) {
                $this->messages[] = $message;
            }
        };
        add_filter( 'woocommerce_logging_class', [ $this, 'get_logger' ] );
    }

    public function tear_down() {
        remove_filter( 'woocommerce_logging_class', [ $this, 'get_logger' ] );
        remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', [ $this, 'enable_hpos' ], 20 );

        // wc_get_logger() keeps the last logger object, so hand it a normal one again.
        $reset = function () {
            return new WC_Logger();
        };
        add_filter( 'woocommerce_logging_class', $reset );
        wc_get_logger();
        remove_filter( 'woocommerce_logging_class', $reset );

        parent::tear_down();
    }

    public function enable_hpos() {
        return 'yes';
    }

    public function get_logger() {
        return $this->logger;
    }

    public function test_url_without_an_order_does_not_make_woocommerce_log() {
        $this->assertTrue( OrderUtil::is_hpos_enabled() );
        $this->assertSame( admin_url( 'admin.php?page=wc-orders&action=edit&id=0' ), OrderUtil::get_admin_order_edit_url() );
        $this->assertSame( [], $this->logger->messages );
    }

    public function test_real_order_keeps_the_woocommerce_edit_url() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        $this->assertSame( WCOrderUtil::get_order_admin_edit_url( $order_id ), OrderUtil::get_admin_order_edit_url( $order_id ) );
        $this->assertStringContainsString( 'id=' . $order_id, OrderUtil::get_admin_order_edit_url( $order_id ) );
    }
}

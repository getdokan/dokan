<?php

namespace WeDevs\Dokan\Test\Utilities;

use Automattic\WooCommerce\Utilities\OrderUtil as WCOrderUtil;
use WC_Logger_Interface;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Utilities\OrderUtil;

/**
 * @group order-util
 *
 * @covers \WeDevs\Dokan\Utilities\OrderUtil::get_admin_order_edit_url
 */
class OrderUtilAdminEditUrlTest extends DokanTestCase {

    /**
     * Messages WooCommerce logged during the test.
     *
     * @var string[]
     */
    private $logged = [];

    public function set_up() {
        parent::set_up();

        // The suite bootstrap returns true for this option, but WooCommerce only treats 'yes' as on.
        add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', [ $this, 'enable_hpos' ], 20 );

        $this->logged = [];
        add_filter( 'woocommerce_logging_class', [ $this, 'spy_logger' ] );
    }

    public function tear_down() {
        remove_filter( 'woocommerce_logging_class', [ $this, 'spy_logger' ] );
        remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', [ $this, 'enable_hpos' ], 20 );

        parent::tear_down();
    }

    public function enable_hpos() {
        return 'yes';
    }

    /**
     * Swap in a logger that records messages; it is not a WC_Logger, so WooCommerce drops it once the filter is removed.
     *
     * @return WC_Logger_Interface
     */
    public function spy_logger() {
        $logged = &$this->logged;

        return new class( $logged ) implements WC_Logger_Interface {
            private $logged;

            public function __construct( array &$logged ) {
                $this->logged = &$logged;
            }

            public function add( $handle, $message, $level = 'notice' ) {
                $this->logged[] = $message;
                return true;
            }

            public function log( $level, $message, $context = [] ) {
                $this->logged[] = $message;
            }

            public function emergency( $message, $context = [] ) {
                $this->log( 'emergency', $message );
            }

            public function alert( $message, $context = [] ) {
                $this->log( 'alert', $message );
            }

            public function critical( $message, $context = [] ) {
                $this->log( 'critical', $message );
            }

            public function error( $message, $context = [] ) {
                $this->log( 'error', $message );
            }

            public function warning( $message, $context = [] ) {
                $this->log( 'warning', $message );
            }

            public function notice( $message, $context = [] ) {
                $this->log( 'notice', $message );
            }

            public function info( $message, $context = [] ) {
                $this->log( 'info', $message );
            }

            public function debug( $message, $context = [] ) {
                $this->log( 'debug', $message );
            }
        };
    }

    public function test_hpos_is_enabled_for_these_tests() {
        $this->assertTrue( OrderUtil::is_hpos_enabled() );
    }

    public function test_url_without_an_order_does_not_make_woocommerce_log() {
        $this->assertSame(
            admin_url( 'admin.php?page=wc-orders&action=edit&id=0' ),
            OrderUtil::get_admin_order_edit_url()
        );
        $this->assertSame( [], $this->logged );
    }

    public function test_real_order_keeps_the_woocommerce_edit_url() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        // Creating the order logs its emails; only the URL lookups below matter here.
        $this->logged = [];

        $this->assertSame(
            WCOrderUtil::get_order_admin_edit_url( $order_id ),
            OrderUtil::get_admin_order_edit_url( $order_id )
        );
        $this->assertStringContainsString( 'id=' . $order_id, OrderUtil::get_admin_order_edit_url( $order_id ) );
        $this->assertSame( [], $this->logged );
    }
}

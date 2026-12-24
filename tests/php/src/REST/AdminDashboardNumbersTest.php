<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Analytics\Reports\OrderType;
use WeDevs\Dokan\Models\VendorOrderStats;
use WeDevs\Dokan\REST\AdminDashboardStatsController;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The admin dashboard figures for January 2025, checked against known orders.
 *
 * @group admin-dashboard
 */
class AdminDashboardNumbersTest extends DokanTestCase {

    /**
     * @var int
     */
    protected $order_id = 900000;

    /**
     * Add an order the way the analytics tables hold it, with a 10% commission.
     */
    protected function add_order( string $date, int $type, int $vendor = 0, float $total = 100, string $status = 'wc-completed', int $customer = 0, int $parent = 0 ): int {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'wc_order_stats',
            [
                'order_id'     => ++$this->order_id,
                'parent_id'    => $parent,
                'date_created' => $date,
                'total_sales'  => $total,
                'status'       => $status,
                'customer_id'  => $customer,
            ]
        );
        $wpdb->insert(
            $wpdb->prefix . 'dokan_order_stats',
            [
                'order_id'         => $this->order_id,
                'vendor_id'        => $vendor,
                'order_type'       => $type,
                'vendor_earning'   => $total * 0.9,
                'admin_commission' => $total * 0.1,
            ]
        );

        return $this->order_id;
    }

    /**
     * Add one 100.00 checkout from two vendors: a parent order and, a second later, its two sub-orders.
     */
    protected function add_checkout( string $date, int $customer = 0 ): void {
        $parent = $this->add_order( $date, OrderType::DOKAN_PARENT_ORDER, 0, 100, 'wc-completed', $customer );

        foreach ( [ 60, 40 ] as $total ) {
            $this->add_order( gmdate( 'Y-m-d H:i:s', strtotime( $date ) + 1 ), OrderType::DOKAN_SUBORDER, $this->factory()->seller->create(), $total, 'wc-completed', $customer, $parent );
        }
    }

    public function test_the_sales_chart_counts_a_two_vendor_checkout_once() {
        $this->add_checkout( '2025-01-10 10:00:00' );

        $chart = VendorOrderStats::get_sales_chart_data( '2025-01-01', '2025-01-31' );

        $this->assertEquals( [ 100, 10, 2 ], [ $chart['total_sales'], $chart['commissions'], $chart['order_count'] ] );
    }

    public function test_top_vendors_are_ranked_on_their_own_counted_orders() {
        $vendor_a = $this->factory()->seller->create();
        $vendor_b = $this->factory()->seller->create();

        $this->add_order( '2025-01-10 10:00:00', OrderType::DOKAN_SINGLE_ORDER, $vendor_a );
        $this->add_order( '2025-01-10 10:00:00', OrderType::DOKAN_SINGLE_ORDER, $vendor_b, 50 );

        // None of these is a counted order of a vendor.
        $this->add_order( '2025-01-11 10:00:00', OrderType::DOKAN_SINGLE_ORDER, $vendor_b, 500, 'wc-cancelled' );
        $this->add_order( '2025-01-11 10:00:00', OrderType::DOKAN_SINGLE_ORDER, $vendor_b, 500, 'wc-pending' );
        $this->add_order( '2025-01-12 10:00:00', OrderType::DOKAN_SINGLE_ORDER_REFUND, $vendor_a, 0 );
        $this->add_order( '2025-01-12 10:00:00', OrderType::DOKAN_PARENT_ORDER, 0, 1000 );

        $vendors = ( new AdminDashboardStatsController() )->get_top_performing_vendors( '2025-01' );

        $this->assertEquals( [ 90, 45 ], wp_list_pluck( $vendors, 'total_earning' ) );
        $this->assertSame( [ 1, 1 ], wp_list_pluck( $vendors, 'total_orders' ) );
    }

    public function test_the_last_day_of_the_month_is_counted() {
        $this->add_checkout( '2025-01-31 15:00:00' );
        $this->factory()->user->create(
            [
                'role'            => 'customer',
                'user_registered' => '2025-01-31 15:00:00',
            ]
        );

        foreach ( [ 'completed', 'cancelled' ] as $status ) {
            $order = wc_create_order( [ 'status' => $status ] );
            $order->set_date_created( '2025-01-31 15:00:00' );
            $order->save();
        }

        $overview = ( new AdminDashboardStatsController() )->get_monthly_overview( '2025-01' );

        // The parent order of the checkout is stored under vendor 0, which is not a vendor.
        $this->assertSame( 2, $overview['active_vendors']['current'] );
        $this->assertSame( 1, $overview['new_customers']['current'] );
        $this->assertSame( [ 2, 1 ], array_values( $overview['order_cancellation_rate']['current'] ) );
    }

    public function test_recurring_customers_have_bought_before() {
        // Bought in December and again in January.
        $this->add_order( '2024-12-20 10:00:00', OrderType::DOKAN_SINGLE_ORDER, 0, 100, 'wc-completed', 501 );
        $this->add_order( '2025-01-10 10:00:00', OrderType::DOKAN_SINGLE_ORDER, 0, 100, 'wc-completed', 501 );

        // Bought twice in January.
        $this->add_order( '2025-01-05 10:00:00', OrderType::DOKAN_SINGLE_ORDER, 0, 100, 'wc-completed', 502 );
        $this->add_order( '2025-01-15 10:00:00', OrderType::DOKAN_SINGLE_ORDER, 0, 100, 'wc-completed', 502 );

        // Bought once, from two vendors: the sub-orders are part of the same purchase.
        $this->add_checkout( '2025-01-20 10:00:00', 503 );

        $overview = ( new AdminDashboardStatsController() )->get_monthly_overview( '2025-01' );

        $this->assertSame( 2, $overview['recurring_customers']['current'] );
    }
}

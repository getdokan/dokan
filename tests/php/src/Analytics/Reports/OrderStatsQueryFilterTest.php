<?php
namespace WeDevs\Dokan\Test\Analytics\Reports;

use Exception;
use Mockery;
use WeDevs\Dokan\Analytics\Reports\Orders\Stats\QueryFilter;
use WeDevs\Dokan\Commission;
use WeDevs\Dokan\Commission\OrderCommission;
use WeDevs\Dokan\Test\Analytics\Reports\ReportTestCase;

/**
 * Class OrderStatsTest
 * @group analytics
 *
 * Unit tests for Order statistics in the Dokan plugin.
 */
class OrderStatsQueryFilterTest extends ReportTestCase {
    /**
     *
     * @var QueryFilter
     */
    private $sut;


    public function setUp(): void {
        parent::setUp();
        $this->sut = dokan_get_container()->get( QueryFilter::class );
    }

    protected function tearDown(): void {
        parent::tearDown();
        dokan_get_container()->extend( QueryFilter::class )->setConcrete( $this->sut );
    }

    /**
     * Test that the order statistics hooks are registered correctly.
     *
     * @see https://giuseppe-mazzapica.gitbook.io/brain-monkey/wordpress-specific-tools/wordpress-hooks-added
     *
     * @return void
     */
    public function test_order_stats_hook_registered() {
        $order_stats_query_filter = dokan_get_container()->get( QueryFilter::class );
        // Assert the Join Clause filters are registered
        self::assertNotFalse( has_filter( 'woocommerce_analytics_clauses_join_orders_stats_total', [ $order_stats_query_filter, 'add_join_subquery' ] ) );
        self::assertNotFalse( has_filter( 'woocommerce_analytics_clauses_join_orders_stats_interval', [ $order_stats_query_filter, 'add_join_subquery' ] ) );
        // Assert the Where Clause filters are registered
        // self::assertNotFalse( has_filter( 'woocommerce_analytics_clauses_where_orders_stats_total', [ $order_stats_query_filter, 'add_where_subquery' ] ) );
        // self::assertNotFalse( has_filter( 'woocommerce_analytics_clauses_where_orders_stats_interval', [ $order_stats_query_filter, 'add_where_subquery' ] ) );
    }


	/**
	 * Test dokan_order_stats JOIN and WHERE clauses are applied on order_stats select Query.
	 *
	 * Method(partial) mocking @see http://docs.mockery.io/en/latest/reference/partial_mocks.html
	 *
     * @param int $order_id   The order ID.
     * @param int $vendor_id1 The first seller ID.
     * @param int $vendor_id2 The second seller ID.
     * @return void
	 */
	public function test_dokan_order_states_query_filter_hooks_are_order_stats_update() {
		$order_id = $this->create_multi_vendor_order();

		$this->run_all_pending_queue();

        $mocking_methods = [
            'add_join_subquery',
            // 'add_where_subquery', // For Coupon amount distribution to sub-orders issue.
            'add_select_subquery_for_total',
        ];

		$service = Mockery::mock( QueryFilter::class . '[' . implode( ',', $mocking_methods ) . ']' );
		dokan_get_container()->extend( QueryFilter::class )->setConcrete( $service );
		dokan_get_container()->get( QueryFilter::class )->register_hooks();

        foreach ( $mocking_methods as $method ) {
            $service->shouldReceive( $method )
            ->atLeast()
			->once()
			->andReturnUsing(
                function ( $clauses ) {
					return $clauses;
				}
            );
        }

		$wc_stats_query = new \Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\Query( [], 'orders-stats' );

		$wc_stats_query->get_data();
	}


    /**
     * @dataProvider get_dokan_stats_data
     *
     * @return void
     */
    public function test_dokan_order_stats_added_to_wc_select_query_for_total( array $data ) {
        $this->set_mock_commission( $data['vendor_earning'], $data['admin_commission'] );
        $parent_id = $this->create_multi_vendor_order();

		$this->run_all_pending_queue();

        $orders_query = new \Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\Query( [], 'orders-stats' );

		$report_data = $orders_query->get_data();

        $sub_ids = dokan_get_suborder_ids_by( $parent_id );

        $this->assertEquals( 2, $report_data->totals->orders_count );

        $sub_ord_count = count( $sub_ids );
        // Assert dokan order stats totals.
        foreach ( $data as $key => $val ) {
            $expected = floatval( $val * $sub_ord_count );

            $this->assertEquals( $expected, $report_data->totals->{"total_$key"}, $key . ' Mismatch: Expected: ' . $expected . ' Got: ' . $val );
        }
    }

    /**
     * With no coupons or refunds, gross sales equal net sales because the sub-orders are counted.
     *
     * @return void
     */
    public function test_gross_sales_include_sub_orders() {
        $this->create_multi_vendor_order();
        $this->run_all_pending_queue();

        $totals = $this->get_revenue_totals();

        $this->assertGreaterThan( 0, $totals->net_revenue );
        $this->assertEquals( $totals->net_revenue, $totals->gross_sales );
    }

    /**
     * A refund on a sub-order shows in returns and does not lower gross sales.
     *
     * @return void
     */
    public function test_sub_order_refund_does_not_lower_gross_sales() {
        $order_id = $this->create_multi_vendor_order();
        $this->run_all_pending_queue();
        $gross_before_refund = $this->get_revenue_totals()->gross_sales;

        $sub_order_id = dokan_get_suborder_ids_by( $order_id )[0];
        wc_create_refund(
            [
                'order_id' => $sub_order_id,
                'amount'   => 5,
            ]
        );
        $this->run_all_pending_queue();

        $totals = $this->get_revenue_totals();

        $this->assertEquals( 5, $totals->refunds );
        $this->assertEquals( $gross_before_refund, $totals->gross_sales );
        $this->assertEquals( $totals->net_revenue, $totals->gross_sales - $totals->refunds );
    }

    /**
     * A coupon on a multi-vendor order is added back, so gross sales minus coupons equal net sales.
     *
     * @return void
     */
    public function test_coupon_is_added_back_to_gross_sales() {
        $coupon_id = $this->factory()->coupon->create(
            [
                'meta' => [
                    'discount_type' => 'percent',
                    'coupon_amount' => '10',
                ],
            ]
        );
        $order_id  = $this->create_multi_vendor_order();
        $this->factory()->order->add_discount( wc_get_order( $order_id ), new \WC_Coupon( $coupon_id ) );
        $this->run_all_pending_queue();

        $totals = $this->get_revenue_totals();

        $this->assertGreaterThan( 0, $totals->coupons );
        $this->assertEquals( $totals->net_revenue, $totals->gross_sales - $totals->coupons );
    }

    /**
     * Gross sales, net sales, returns and coupons of the orders-stats report, bypassing the report cache.
     *
     * @return object
     */
    protected function get_revenue_totals() {
        $query = new \Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\Query(
            [
                'fields'              => [ 'gross_sales', 'net_revenue', 'refunds', 'coupons' ],
                'force_cache_refresh' => true,
            ],
            'orders-stats'
        );

        return $query->get_data()->totals;
    }
}

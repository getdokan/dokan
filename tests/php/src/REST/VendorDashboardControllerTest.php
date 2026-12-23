<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group dokan-vendor-dashboard
 */
class VendorDashboardControllerTest extends DokanTestCase {

    /**
     * @dataProvider sales_ranges
     *
     * @param string   $group_by
     * @param string   $from
     * @param string   $to
     * @param string[] $expected
     *
     * @return void
     */
    public function test_sales_lists_each_interval_of_the_range_once( string $group_by, string $from, string $to, array $expected ): void {
        wp_set_current_user( $this->seller_id1 );

        $response = $this->get_request(
            'vendor-dashboard/sales',
            [
                'group_by'     => $group_by,
                'from'         => $from,
                'to'           => $to,
                'filter_range' => false,
            ]
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $expected, wp_list_pluck( $response->get_data(), 'post_date' ) );
    }

    public function sales_ranges(): array {
        return [
            'days, ending earlier in the day than it starts' => [ 'day', '2026-12-21T15:00:00', '2026-12-23T10:00:00', [ 'December 21, 2026', 'December 22, 2026', 'December 23, 2026' ] ],
            'weeks, from a Wednesday to a Monday'            => [ 'week', '2026-12-16T00:00:00', '2026-12-21T10:00:00', [ '51, 2026', '52, 2026' ] ],
            'one week over the new year'                     => [ 'week', '2026-12-30T00:00:00', '2027-01-02T10:00:00', [ '53, 2026' ] ],
            'months, from the 31st'                          => [ 'month', '2027-01-31T00:00:00', '2027-03-01T10:00:00', [ 'January, 2027', 'February, 2027', 'March, 2027' ] ],
            'years'                                          => [ 'year', '2025-06-01T00:00:00', '2026-01-01T10:00:00', [ '2025', '2026' ] ],
        ];
    }

    public function test_orders_counts_every_customer_unless_one_is_asked_for(): void {
        $customer_id = $this->factory()->customer->create();

        foreach ( [ 0, $customer_id, $customer_id ] as $order_customer ) {
            $order = wc_get_order( $this->create_single_vendor_order( $this->seller_id1 ) );
            $order->set_customer_id( $order_customer );
            $order->save();
        }

        wp_set_current_user( $this->seller_id1 );

        $this->assertSame( 3, $this->get_request( 'vendor-dashboard/orders' )->get_data()['total'] );
        $this->assertSame( 2, $this->get_request( 'vendor-dashboard/orders', [ 'customer_id' => $customer_id ] )->get_data()['total'] );
    }
}

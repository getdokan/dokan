<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Commission\Settings\GlobalSetting;
use WeDevs\Dokan\REST\AdminDashboardStatsController;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * Tests the money tiles in the admin dashboard's All-Time Marketplace Stats section.
 *
 * @group analytics
 */
class AdminDashboardAllTimeStatsTest extends DokanTestCase {

    /**
     * Sales and commission from orders older than a week are part of the all-time totals.
     *
     * @return void
     */
    public function test_totals_include_orders_older_than_seven_days() {
        global $wpdb;

        // Without a Commission rate the commission total is 0 and proves nothing.
        ( new GlobalSetting( 0 ) )->save(
            [
                'type'       => 'fixed',
                'percentage' => 10,
                'flat'       => 0,
            ]
        );

        $parent_id = $this->create_multi_vendor_order();
        $this->run_all_pending_queue();

        // Move every imported order out of WooCommerce's default 7-day window.
        $old_date = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}wc_order_stats SET date_created = %s, date_created_gmt = %s, date_paid = %s",
                $old_date,
                $old_date,
                $old_date
            )
        );

        $expected_sales      = 0;
        $expected_commission = 0;

        foreach ( dokan_get_suborder_ids_by( $parent_id ) as $sub_order_id ) {
            $expected_sales      += (float) wc_get_order( $sub_order_id )->get_total();
            $expected_commission += (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prepare(
                    "SELECT admin_commission FROM {$wpdb->prefix}dokan_order_stats WHERE order_id = %d",
                    $sub_order_id
                )
            );
        }

        $stats = ( new AdminDashboardStatsController() )->get_all_time_stats();

        $this->assertGreaterThan( 0, $expected_sales );
        $this->assertGreaterThan( 0, $expected_commission );
        $this->assertEqualsWithDelta( $expected_sales, $stats['total_sales']['count'], 0.01 );
        $this->assertEqualsWithDelta( $expected_commission, $stats['total_commissions']['count'], 0.01 );
    }
}

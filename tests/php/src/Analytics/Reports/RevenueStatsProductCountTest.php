<?php

namespace WeDevs\Dokan\Test\Analytics\Reports;

use Automattic\WooCommerce\Admin\API\Reports\Revenue\Query;

/**
 * @group analytics
 */
class RevenueStatsProductCountTest extends ReportTestCase {

    public function test_revenue_counts_only_the_products_of_the_vendor(): void {
        $this->create_single_vendor_order( $this->seller_id1 );
        $this->create_single_vendor_order( $this->seller_id2 );
        $this->run_all_pending_queue();

        $all_products = $this->get_product_count( $this->admin_id );
        $vendor_1     = $this->get_product_count( $this->seller_id1 );
        $vendor_2     = $this->get_product_count( $this->seller_id2 );

        $this->assertGreaterThan( 0, $vendor_1 );
        $this->assertSame( $all_products, $vendor_1 + $vendor_2 );
    }

    /**
     * Get the number of different products in the revenue report of a user.
     *
     * @param int $user_id
     *
     * @return int
     */
    protected function get_product_count( int $user_id ): int {
        wp_set_current_user( $user_id );

        $query = new Query(
            [
                'after'  => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
                'before' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
            ]
        );

        return $query->get_data()->totals->products;
    }
}

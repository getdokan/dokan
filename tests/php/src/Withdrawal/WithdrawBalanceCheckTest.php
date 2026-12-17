<?php

namespace WeDevs\Dokan\Test\Withdrawal;

use WeDevs\Dokan\Cache;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The withdraw balance check must reject any amount above the balance, however large.
 *
 * @group withdrawal
 */
class WithdrawBalanceCheckTest extends DokanTestCase {

    /**
     * Give the seller an available balance through a completed, past-threshold earning row.
     */
    protected function set_balance( int $seller_id, string $amount ): void {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'dokan_vendor_balance',
            [
                'vendor_id'    => $seller_id,
                'trn_id'       => 1,
                'trn_type'     => 'dokan_orders',
                'perticulars'  => 'test earning',
                'debit'        => $amount,
                'credit'       => 0,
                'status'       => 'wc-completed',
                'trn_date'     => '2020-01-01 00:00:00',
                'balance_date' => '2020-01-01 00:00:00',
            ]
        );

        Cache::invalidate_group( "withdraws_seller_{$seller_id}" );
    }

    /**
     * Whether the request is refused for an insufficient balance.
     */
    protected function is_rejected_for_balance( int $seller_id, string $amount ): bool {
        $result = dokan()->withdraw->is_valid_approval_request(
            [
                'user_id' => $seller_id,
                'amount'  => $amount,
                'method'  => 'paypal',
            ]
        );

        return is_wp_error( $result ) && 'dokan_withdraw_not_enough_balance' === $result->get_error_code();
    }

    public function test_an_amount_too_large_for_an_integer_in_cents_is_rejected(): void {
        $this->set_balance( $this->seller_id1, '617.00' );

        $this->assertSame( 617.0, (float) dokan_get_seller_balance( $this->seller_id1, false ) );

        // Above PHP_INT_MAX / 100 an (int) cast of the cents wraps negative and slipped past the check.
        $this->assertTrue( $this->is_rejected_for_balance( $this->seller_id1, '100000000000000000' ) );
        $this->assertTrue( $this->is_rejected_for_balance( $this->seller_id1, '92233720368547758' ) );
        $this->assertTrue( $this->is_rejected_for_balance( $this->seller_id1, '1000000000000000000.00' ) );
        $this->assertTrue( $this->is_rejected_for_balance( $this->seller_id1, '617.01' ) );
    }

    public function test_an_amount_within_or_equal_to_the_balance_passes_the_balance_check(): void {
        $this->set_balance( $this->seller_id1, '617.10' );

        $this->assertFalse( $this->is_rejected_for_balance( $this->seller_id1, '100' ) );
        $this->assertFalse( $this->is_rejected_for_balance( $this->seller_id1, '617.10' ) );
    }
}

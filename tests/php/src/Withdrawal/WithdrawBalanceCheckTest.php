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
     *
     * @param string|float $amount The amount as text, or as the float a request handler passes on.
     */
    protected function is_rejected_for_balance( int $seller_id, $amount ): bool {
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

    public function test_an_amount_beyond_the_float_range_is_rejected(): void {
        $this->set_balance( $this->seller_id1, '617.00' );

        // A number of 309 digits or more becomes INF once a request handler casts it to a float.
        $this->assertTrue( $this->is_rejected_for_balance( $this->seller_id1, (float) str_repeat( '9', 400 ) ) );
        $this->assertTrue( $this->is_rejected_for_balance( $this->seller_id1, INF ) );
    }

    public function test_an_amount_within_or_equal_to_the_balance_passes_the_balance_check(): void {
        $this->set_balance( $this->seller_id1, '617.10' );

        $this->assertFalse( $this->is_rejected_for_balance( $this->seller_id1, '100' ) );
        $this->assertFalse( $this->is_rejected_for_balance( $this->seller_id1, '617.10' ) );
    }

    /**
     * Let the seller request a withdraw: an active PayPal method, selling enabled and the withdraw capability.
     */
    protected function allow_withdraw_requests( int $seller_id ): void {
        $settings = (array) get_user_meta( $seller_id, 'dokan_profile_settings', true );

        $settings['payment']['paypal']['email'] = 'vendor@example.com';

        update_user_meta( $seller_id, 'dokan_profile_settings', $settings );
        update_user_meta( $seller_id, 'dokan_enable_selling', 'yes' );
        get_userdata( $seller_id )->add_cap( 'dokan_manage_withdraw' );
        wp_set_current_user( $seller_id );
    }

    /**
     * Send the request the vendor dashboard sends, with the amount written as it is in the JSON body.
     */
    protected function request_withdraw_over_rest( string $amount ): \WP_REST_Response {
        $request = new \WP_REST_Request( 'POST', '/dokan/v1/withdraw' );

        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( '{"amount":' . $amount . ',"method":"paypal"}' );

        return rest_get_server()->dispatch( $request );
    }

    protected function count_withdraw_requests( int $seller_id ): int {
        global $wpdb;

        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}dokan_withdraw WHERE user_id = %d", $seller_id ) );
    }

    /**
     * @dataProvider amounts_above_the_balance
     */
    public function test_the_rest_route_saves_no_request_above_the_balance( string $amount ): void {
        $this->set_balance( $this->seller_id1, '617.10' );
        $this->allow_withdraw_requests( $this->seller_id1 );

        $response = $this->request_withdraw_over_rest( $amount );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( "You don't have enough balance for this request", $response->get_data()['message'] );
        $this->assertSame( 0, $this->count_withdraw_requests( $this->seller_id1 ) );
    }

    public function amounts_above_the_balance(): array {
        return [
            'one cent above'              => [ '617.11' ],
            'too large for integer cents' => [ '100000000000000000' ],
            'beyond the float range'      => [ '1e999' ],
        ];
    }

    public function test_the_rest_route_saves_a_request_for_the_exact_balance(): void {
        $this->set_balance( $this->seller_id1, '617.10' );
        $this->allow_withdraw_requests( $this->seller_id1 );

        $response = $this->request_withdraw_over_rest( '617.10' );

        $this->assertSame( 201, $response->get_status() );
        $this->assertSame( 1, $this->count_withdraw_requests( $this->seller_id1 ) );
    }

    public function test_a_zero_amount_saves_no_request_when_no_minimum_is_set(): void {
        $this->set_balance( $this->seller_id1, '617.10' );
        $this->allow_withdraw_requests( $this->seller_id1 );

        $this->assertEmpty( dokan()->withdraw->get_withdraw_limit() );

        $response = $this->request_withdraw_over_rest( '0' );

        $this->assertSame( 400, $response->get_status() );
        $this->assertStringContainsString( 'Withdraw amount required', $response->get_data()['message'] );
        $this->assertSame( 0, $this->count_withdraw_requests( $this->seller_id1 ) );
    }

    public function test_an_admin_can_approve_a_request_for_the_exact_balance(): void {
        $this->set_balance( $this->seller_id1, '617.10' );
        $this->allow_withdraw_requests( $this->seller_id1 );

        $withdraw_id = $this->request_withdraw_over_rest( '617.10' )->get_data()['id'];

        wp_set_current_user( $this->admin_id );

        $request = new \WP_REST_Request( 'PUT', '/dokan/v1/withdraw/' . $withdraw_id );
        $request->set_param( 'status', 'approved' );

        $response = rest_get_server()->dispatch( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'approved', $response->get_data()['status'] );
    }
}

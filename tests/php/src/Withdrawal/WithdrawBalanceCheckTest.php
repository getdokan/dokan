<?php
namespace WeDevs\Dokan\Test\Withdrawal;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group withdrawal
 */
class WithdrawBalanceCheckTest extends DokanTestCase {

    /**
     * Amounts whose value in cents exceeds PHP_INT_MAX must still be rejected,
     * not wrap to a negative integer and slip past the balance check.
     *
     * @dataProvider huge_amounts
     *
     * @param string $amount Requested withdraw amount.
     *
     * @return void
     */
    public function test_amount_above_balance_is_rejected_even_when_cents_overflow_int( string $amount ) {
        $result = dokan()->withdraw->is_valid_approval_request(
            [
                'user_id' => $this->seller_id1,
                'amount'  => $amount,
                'method'  => 'bank',
            ]
        );

        $this->assertWPError( $result );
        $this->assertSame( 'dokan_withdraw_not_enough_balance', $result->get_error_code() );
    }

    public function huge_amounts(): array {
        return [
            'just above PHP_INT_MAX / 100' => [ '92233720368547759' ],
            'reported 1e17'                => [ '100000000000000000' ],
            'reported 1e18 control'        => [ '1000000000000000000.00' ],
        ];
    }
}

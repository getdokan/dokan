<?php

namespace WeDevs\Dokan\Test;

/**
 * @group dokan-edit-account
 */
class SaveAccountDetailsTest extends DokanTestCase {

    public function tear_down() {
        $_POST = [];
        wc_clear_notices();

        parent::tear_down();
    }

    public function test_an_invalid_email_is_refused(): void {
        wc_load_cart();
        wp_set_current_user( $this->seller_id1 );

        $email = wp_get_current_user()->user_email;
        $_POST = [
            '_wpnonce'           => wp_create_nonce( 'dokan_save_account_details' ),
            'account_first_name' => 'Jane',
            'account_last_name'  => 'Doe',
            'account_email'      => 'jane@localhost',
        ];

        dokan_save_account_details();

        $this->assertSame( [ 'Please provide a valid email address.' ], wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) );
        $this->assertSame( $email, get_userdata( $this->seller_id1 )->user_email );
        $this->assertNotSame( 'Jane', get_userdata( $this->seller_id1 )->first_name );
    }
}

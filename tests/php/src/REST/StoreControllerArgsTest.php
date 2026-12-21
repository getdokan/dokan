<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The store create, check and batch routes declare their args; the payloads the
 * admin forms and API clients already send must still be accepted.
 *
 * @group dokan-store-controller
 * @group dokan-store-rest-args
 */
class StoreControllerArgsTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( $this->admin_id );
    }

    /**
     * Payload shapes sent by the React admin form, the legacy Vue form and the Playwright API tests.
     *
     * @return array
     */
    public static function create_payload_provider(): array {
        return [
            'react admin form' => [
                [
                    'show_email'  => true,
                    'address'     => [
                        'street_1'      => '',
                        'street_2'      => '',
                        'city'          => '',
                        'zip'           => '',
                        'country'       => '',
                        'state'         => '',
                        'location_name' => '',
                    ],
                    'banner_id'   => '',
                    'gravatar_id' => '',
                ],
            ],
            'legacy vue form'  => [
                [
                    'notify_vendor' => true,
                    'banner_id'     => '',
                    'gravatar_id'   => '',
                    'social'        => [
                        'fb'      => '',
                        'twitter' => '',
                    ],
                    'payment'       => [
                        'bank'   => [ 'ac_name' => '' ],
                        'paypal' => [ 'email' => '' ],
                    ],
                ],
            ],
            'api client'       => [
                [
                    'notify_vendor' => 'yes',
                    'show_email'    => true,
                    'enable_tnc'    => true,
                    'banner_id'     => 0,
                    'gravatar_id'   => 0,
                    'social'        => [ 'fb' => 'https://www.facebook.com/' ],
                    'address'       => [
                        'street_1' => 'abc street',
                        'zip'      => 10003,
                        'country'  => 'US',
                    ],
                    'payment'       => [
                        'paypal'       => [ 'email' => 'paypal@example.com' ],
                        'skrill'       => [ 'email' => 'skrill@example.com' ],
                        'dokan_custom' => [ 'value' => '0123456789' ],
                    ],
                ],
            ],
            'integer flags, no image' => [
                [
                    'show_email'  => 1,
                    'enable_tnc'  => 0,
                    'banner_id'   => null,
                    'gravatar_id' => null,
                ],
            ],
        ];
    }

    /**
     * @dataProvider create_payload_provider
     */
    public function test_create_store_accepts_existing_payload_shapes( array $payload ) {
        $login = 'args_vendor_' . wp_generate_password( 6, false );

        $response = $this->post_request(
            'stores',
            array_merge(
                [
                    'user_login' => $login,
                    'user_pass'  => wp_generate_password(),
                    'email'      => $login . '@example.com',
                    'store_name' => 'Args Store ' . $login,
                ],
                $payload
            )
        );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertInstanceOf( \WP_User::class, get_user_by( 'login', $login ) );
    }

    public function test_create_store_keeps_yes_no_flags_as_sent() {
        $login = 'args_flags_' . wp_generate_password( 6, false );

        $response = $this->post_request(
            'stores',
            [
                'user_login' => $login,
                'user_pass'  => wp_generate_password(),
                'email'      => $login . '@example.com',
                'store_name' => 'Flags Store',
                'show_email' => 'yes',
            ]
        );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $vendor = dokan()->vendor->get( get_user_by( 'login', $login )->ID );
        $this->assertSame( 'yes', $vendor->get_shop_info()['show_email'] );
    }

    public function test_check_answers_a_partially_typed_email() {
        $response = $this->get_request( 'stores/check', [ 'email' => 'someone@' ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertFalse( $response->get_data()['available'] );
    }

    public function test_batch_accepts_numeric_string_ids() {
        $response = $this->put_request( 'stores/batch', [ 'pending' => [ (string) $this->seller_id1 ] ] );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertFalse( dokan()->vendor->get( $this->seller_id1 )->is_enabled() );
    }
}

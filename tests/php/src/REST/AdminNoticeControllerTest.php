<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The admin notices endpoint accepts only the scopes it declares.
 *
 * @group admin-notices
 */
class AdminNoticeControllerTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( $this->admin_id );
        add_filter( 'dokan_admin_notices', [ $this, 'add_scoped_notices' ], 999 );
    }

    public function tear_down() {
        remove_filter( 'dokan_admin_notices', [ $this, 'add_scoped_notices' ], 999 );
        parent::tear_down();
    }

    public function add_scoped_notices(): array {
        return [
            [ 'title' => 'unscoped' ],
            [
                'title' => 'global',
                'scope' => 'global',
            ],
            [
                'title' => 'legacy_settings',
                'scope' => 'legacy_settings',
            ],
        ];
    }

    /**
     * @dataProvider valid_scopes
     */
    public function test_valid_scope_returns_its_notices( array $params, string $expected ) {
        $response = $this->get_request( 'admin/notices/admin', $params );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [ $expected ], wp_list_pluck( $response->get_data(), 'title' ) );
    }

    public function valid_scopes(): array {
        return [
            'no scope'        => [ [], 'unscoped' ],
            'empty scope'     => [ [ 'scope' => '' ], 'unscoped' ],
            'local'           => [ [ 'scope' => 'local' ], 'unscoped' ],
            'global'          => [ [ 'scope' => 'global' ], 'global' ],
            'legacy settings' => [ [ 'scope' => 'legacy_settings' ], 'legacy_settings' ],
        ];
    }

    public function test_unknown_scope_is_rejected() {
        $response = $this->get_request( 'admin/notices/admin', [ 'scope' => 'anything' ] );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
    }

    public function test_promo_endpoint_still_accepts_the_scope_the_dashboard_sends() {
        $no_promos = static function () {
            return [
                'headers'  => [],
                'body'     => '[]',
                'response' => [
                    'code'    => 200,
                    'message' => 'OK',
                ],
                'cookies'  => [],
                'filename' => null,
            ];
        };
        add_filter( 'pre_http_request', $no_promos );
        $response = $this->get_request( 'admin/notices/promo', [ 'scope' => 'promo' ] );
        remove_filter( 'pre_http_request', $no_promos );

        $this->assertSame( 200, $response->get_status() );
    }
}

<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepository;
use WeDevs\Dokan\REST\AdminSettingsController;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Utilities\VendorUtil;
use WP_REST_Response;

/**
 * Option-list fields accept only their options; media fields store only safe URLs.
 *
 * @group admin-settings
 * @group rest-api
 * @group rest-api-admin-settings
 *
 * @covers \WeDevs\Dokan\REST\AdminSettingsController
 */
class AdminSettingsFieldSanitizeTest extends DokanTestCase {

    /**
     * Admin settings REST namespace.
     *
     * @var string
     */
    protected $namespace = 'dokan/v1/admin';

    public function set_up() {
        parent::set_up();

        get_user_by( 'id', $this->admin_id )->add_cap( 'manage_woocommerce' );
        wp_set_current_user( $this->admin_id );
        ( new SettingsRepository() )->replace( [] );
    }

    public function tear_down() {
        ( new SettingsRepository() )->replace( [] );
        parent::tear_down();
    }

    private function save( string $page_id, array $values ): WP_REST_Response {
        return $this->put_request(
            'settings/' . $page_id,
            [
                'page_id' => $page_id,
                'values'  => $values,
            ]
        );
    }

    public function test_number_field_rejects_an_infinite_value(): void {
        ( new SettingsRepository() )->update( [ 'store_products_per_page' => 12 ] );

        $response = $this->save( 'store', [ 'store_products_per_page' => '1e400' ] );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( [ 'Please enter a valid number.' ], $response->get_data()['data']['errors']['store_products_per_page'] );
        $this->assertSame( 12, ( new SettingsRepository() )->get( 'store_products_per_page' ) );
    }

    public function test_text_field_accepts_a_value_that_looks_like_a_huge_number(): void {
        $response = $this->save( 'marketplace', [ 'vendor_store_url_slug' => '1e400' ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '1e400', ( new SettingsRepository() )->get( 'vendor_store_url_slug' ) );
    }

    public function test_charge_field_rejects_an_infinite_numeric_string(): void {
        $response = $this->save(
            'commission',
            [
                'commission_type'  => 'fixed',
                'admin_commission' => [
                    'admin_percentage' => '10',
                    'additional_fee'   => '1e400',
                ],
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayHasKey( 'admin_commission', $response->get_data()['data']['errors'] );
    }

    public function test_option_field_rejects_a_value_outside_its_options(): void {
        ( new SettingsRepository() )->update( [ 'map_api_source' => 'google_maps' ] );

        $response = $this->save( 'location', [ 'map_api_source' => 'evil_value' ] );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayHasKey( 'map_api_source', $response->get_data()['data']['errors'] );
        $this->assertSame( 'google_maps', ( new SettingsRepository() )->get( 'map_api_source' ) );
    }

    public function test_option_field_accepts_a_declared_option(): void {
        $response = $this->save( 'location', [ 'map_api_source' => 'mapbox' ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'mapbox', ( new SettingsRepository() )->get( 'map_api_source' ) );
    }

    public function test_option_values_support_every_option_shape(): void {
        $controller = new class() extends AdminSettingsController {
            public function option_values( array $field ): ?array {
                return $this->get_option_values( $field );
            }
        };

        $field = static function ( string $variant, array $options ): array {
            return [
                'variant' => $variant,
                'options' => $options,
            ];
        };

        $rows = [
            [
                'value' => 'a',
                'title' => 'A',
            ],
            [
                'value' => 'b',
                'title' => 'B',
            ],
        ];
        $map  = [
            'a' => 'A',
            'b' => 'B',
        ];

        $this->assertSame( [ 'a', 'b' ], $controller->option_values( $field( 'select', $rows ) ) );
        $this->assertSame( [ 'a', 'b' ], $controller->option_values( $field( 'select', $map ) ) );
        $this->assertContains( 'a', $controller->option_values( $field( 'select', [ 'a', 'b' ] ) ) );
        $this->assertContains( 'b', $controller->option_values( $field( 'select', [ 'a', 'b' ] ) ) );
        $this->assertNull( $controller->option_values( $field( 'select', [] ) ) );
        $this->assertNull( $controller->option_values( $field( 'text', $rows ) ) );
    }

    public function test_media_field_drops_a_javascript_url(): void {
        $response = $this->save( 'store', [ 'default_store_banner' => 'javascript:alert(document.cookie)' ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '', ( new SettingsRepository() )->get( 'default_store_banner' ) );
    }

    public function test_media_field_keeps_an_image_url(): void {
        $url = 'https://example.com/wp-content/uploads/banner.jpg';

        $response = $this->save( 'store', [ 'default_store_banner' => $url ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $url, ( new SettingsRepository() )->get( 'default_store_banner' ) );
    }

    /**
     * @dataProvider invalid_withdraw_charge_provider
     */
    public function test_withdraw_charge_rejects_out_of_range_values( string $percentage, string $fixed ): void {
        $valid = [
            'admin_percentage' => '1',
            'additional_fee'   => '2',
        ];
        ( new SettingsRepository() )->update( [ 'bank_transfer_withdraw_charges' => $valid ] );

        $response = $this->save(
            'withdraw_charge',
            [
                'bank_transfer_withdraw'         => 'on',
                'bank_transfer_withdraw_charges' => [
                    'admin_percentage' => $percentage,
                    'additional_fee'   => $fixed,
                ],
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayHasKey( 'bank_transfer_withdraw_charges', $response->get_data()['data']['errors'] );
        $this->assertEquals( $valid, ( new SettingsRepository() )->get( 'bank_transfer_withdraw_charges' ), 'A rejected charge must not be stored.' );
    }

    public function invalid_withdraw_charge_provider(): array {
        return [
            'negative fixed fee'   => [ '5', '-10' ],
            'negative percentage'  => [ '-5', '10' ],
            'percentage above 100' => [ '150', '10' ],
            'non-numeric fixed'    => [ '5', 'abc' ],
        ];
    }

    public function test_withdraw_charge_accepts_values_in_range(): void {
        $charges = [
            'admin_percentage' => '100',
            'additional_fee'   => '0',
        ];

        $response = $this->save(
            'withdraw_charge',
            [
                'bank_transfer_withdraw'         => 'on',
                'bank_transfer_withdraw_charges' => $charges,
            ]
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertEquals( $charges, ( new SettingsRepository() )->get( 'bank_transfer_withdraw_charges' ) );
    }

    public function test_admin_commission_rejects_a_negative_fixed_fee(): void {
        $response = $this->save(
            'commission',
            [
                'commission_type'  => 'fixed',
                'admin_commission' => [
                    'admin_percentage' => '10',
                    'additional_fee'   => '-1',
                ],
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayHasKey( 'admin_commission', $response->get_data()['data']['errors'] );
    }

    public function test_category_commission_rejects_a_negative_nested_fee(): void {
        $response = $this->save(
            'commission',
            [
                'commission_type'                  => 'category_based',
                'commission_category_based_values' => [
                    'all' => [
                        'percentage' => '10',
                        'flat'       => '-1',
                    ],
                ],
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayHasKey( 'commission_category_based_values', $response->get_data()['data']['errors'] );
    }

    /**
     * @dataProvider empty_store_url_provider
     */
    public function test_store_url_rejects_an_empty_value( string $value ): void {
        ( new SettingsRepository() )->update( [ 'vendor_store_url_slug' => 'store' ] );

        $response = $this->save( 'marketplace', [ 'vendor_store_url_slug' => $value ] );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( [ 'Vendor Store URL cannot be empty.' ], $response->get_data()['data']['errors']['vendor_store_url_slug'] );
        $this->assertSame( 'store', ( new SettingsRepository() )->get( 'vendor_store_url_slug' ) );
    }

    public function empty_store_url_provider(): array {
        return [
            'empty'           => [ '' ],
            'only spaces'     => [ '   ' ],
            'stripped markup' => [ '<b></b>' ],
        ];
    }

    public function test_legacy_store_url_falls_back_to_the_default_when_empty(): void {
        $settings = new \WeDevs\Dokan\Admin\Settings();

        $this->assertSame( 'store', $settings->sanitize_custom_store_url( '' ) );
        $this->assertSame( 'shops', $settings->sanitize_custom_store_url( 'shops' ) );
    }

    /**
     * @dataProvider invalid_products_per_page_provider
     *
     * @param mixed $value Submitted value.
     */
    public function test_products_per_page_rejects_values_below_one( $value ): void {
        ( new SettingsRepository() )->update( [ 'store_products_per_page' => 12 ] );

        $response = $this->save( 'store', [ 'store_products_per_page' => $value ] );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( [ 'Value must be at least 1.' ], $response->get_data()['data']['errors']['store_products_per_page'] );
        $this->assertSame( 12, ( new SettingsRepository() )->get( 'store_products_per_page' ) );
    }

    public function invalid_products_per_page_provider(): array {
        return [
            'zero'     => [ 0 ],
            'negative' => [ -3 ],
            'empty'    => [ '' ],
        ];
    }

    public function test_products_per_page_accepts_the_minimum(): void {
        $response = $this->save( 'store', [ 'store_products_per_page' => 1 ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 1, ( new SettingsRepository() )->get( 'store_products_per_page' ) );
    }

    /**
     * @dataProvider data_clear_provider
     */
    public function test_data_clear_consent_stores_only_on_or_off( string $value, string $stored ): void {
        $response = $this->save( 'privacy', [ 'data_clear_on_uninstall' => $value ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $stored, ( new SettingsRepository() )->get( 'data_clear_on_uninstall' ) );
    }

    public function data_clear_provider(): array {
        return [
            'on'     => [ 'on', 'on' ],
            'off'    => [ 'off', 'off' ],
            'markup' => [ '<b>yes</b>', 'off' ],
        ];
    }

    public function test_removed_default_store_images_fall_back_to_the_plugin_images(): void {
        $this->save(
            'store',
            [
                'default_store_banner'  => '',
                'default_store_profile' => '',
            ]
        );

        $this->assertSame( DOKAN_PLUGIN_ASSEST . '/images/default-store-banner.png', VendorUtil::get_vendor_default_banner_url() );
        $this->assertSame( DOKAN_PLUGIN_ASSEST . '/images/mystery-person.jpg', VendorUtil::get_vendor_default_avatar_url() );
    }

    public function test_chosen_default_store_images_are_used(): void {
        $this->save( 'store', [ 'default_store_profile' => 'https://example.com/avatar.png' ] );

        $this->assertSame( 'https://example.com/avatar.png', VendorUtil::get_vendor_default_avatar_url() );
    }
}

<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Response;

/**
 * The admin option route reads Dokan settings sections only.
 *
 * @since DOKAN_SINCE
 *
 * @group dokan-admin-rest
 * @group dokan-authorization
 *
 * @covers \WeDevs\Dokan\REST\AdminMiscController::get_option
 */
class AdminMiscControllerTest extends DokanTestCase {

    /**
     * Act as a shop manager, the lowest role that may call the route.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        wp_set_current_user( $this->factory()->user->create( [ 'role' => 'shop_manager' ] ) );
    }

    /**
     * An option outside the settings sections is refused.
     *
     * @return void
     */
    public function test_option_outside_settings_sections_is_refused(): void {
        update_option( 'dokan_test_unrelated_option', [ 'key' => 'private' ] );

        foreach ( [ 'dokan_test_unrelated_option', wp_roles()->role_key ] as $section ) {
            $response = $this->read_option( $section, 'key' );

            $this->assertSame( 400, $response->get_status(), $section );
            $this->assertSame( 'dokan_settings_invalid_section', $response->get_data()['code'] );
        }
    }

    /**
     * A registered section is still readable.
     *
     * @return void
     */
    public function test_registered_section_is_readable(): void {
        dokan_save_legacy_settings_section( 'dokan_selling', [ 'commission_type' => 'fixed' ] );

        $response = $this->read_option( 'dokan_selling', 'commission_type' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'fixed', $response->get_data() );
    }

    /**
     * Sections added by an add-on, through any of the three registration points, are readable.
     *
     * @dataProvider provide_section_registrations
     *
     * @param string $hook    Filter that registers the section.
     * @param array  $section Entry added by the filter.
     *
     * @return void
     */
    public function test_addon_section_is_readable( string $hook, array $section ): void {
        update_option( 'dokan_test_addon', [ 'key' => 'value' ] );
        add_filter( $hook, fn( $sections ) => array_merge( $sections, $section ) );

        $response = $this->read_option( 'dokan_test_addon', 'key' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'value', $response->get_data() );
    }

    /**
     * Ways an add-on can make its section known.
     *
     * @return array<string,array{0:string,1:array}>
     */
    public function provide_section_registrations(): array {
        return [
            'classic section' => [ 'dokan_settings_sections', [ [ 'id' => 'dokan_test_addon' ] ] ],
            'settings schema' => [
                'dokan_get_admin_settings_schema',
                [
                    [
                        'id'         => 'dokan_test_addon_key',
                        'type'       => 'field',
                        'variant'    => 'text',
                        'legacy_key' => 'dokan_test_addon.key',
                        'default'    => 'value',
                    ],
                ],
            ],
            'route filter'    => [ 'dokan_rest_admin_option_allowed_sections', [ 'dokan_test_addon' ] ],
        ];
    }

    /**
     * Read one option through the route.
     *
     * @param string $section Section name.
     * @param string $option  Option key.
     *
     * @return WP_REST_Response
     */
    protected function read_option( string $section, string $option ): WP_REST_Response {
        return $this->get_request(
            'admin/option',
            [
                'section' => $section,
                'option'  => $option,
            ]
        );
    }
}

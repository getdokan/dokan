<?php

namespace WeDevs\Dokan\Test\Admin\ProPreview;

use WeDevs\Dokan\Admin\ProPreview\Catalog;
use WeDevs\Dokan\Admin\ProPreview\Hooks;
use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepository;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;

/**
 * @group admin-settings
 * @group pro-preview
 *
 * @covers \WeDevs\Dokan\Admin\ProPreview\Hooks
 * @covers \WeDevs\Dokan\Admin\ProPreview\Catalog
 */
class HooksTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();

        get_user_by( 'id', $this->admin_id )->add_cap( 'manage_woocommerce' );
        wp_set_current_user( $this->admin_id );
    }

    public function tear_down() {
        remove_filter( 'dokan_is_pro_exists', '__return_true' );
        unset( $GLOBALS['submenu']['dokan'] );

        parent::tear_down();
    }

    public function test_every_feature_is_added_to_the_settings_response(): void {
        $elements = $this->get_settings();
        $ids      = wp_list_pluck( $elements, 'id' );

        foreach ( Catalog::features() as $feature ) {
            // A feature whose anchor left the schema is dropped silently, so a schema change must fail here.
            $this->assertContains( 'pro_preview_' . $feature['id'], $ids, $feature['id'] . ' is missing from the settings response.' );
        }

        foreach ( wp_list_pluck( Catalog::shells(), 'id' ) as $shell_id ) {
            $this->assertContains( $shell_id, $ids );
        }
    }

    public function test_each_preview_follows_the_setting_it_is_placed_after(): void {
        $ids = wp_list_pluck( $this->get_settings(), 'id' );

        foreach ( wp_list_filter( Catalog::features(), [ 'kind' => 'row' ] ) as $feature ) {
            if ( ! isset( $feature['after'] ) ) {
                continue;
            }

            // The group sits right after the anchor, then the row itself.
            $this->assertSame( array_search( $feature['after'], $ids, true ) + 2, array_search( 'pro_preview_' . $feature['id'], $ids, true ) );
        }

        $this->assertSame( array_search( 'catalog_mode_hide_product_price', $ids, true ) + 1, array_search( 'pro_preview_store_category', $ids, true ) );
    }

    public function test_every_preview_points_at_a_parent_that_exists(): void {
        $elements = $this->get_settings();
        $ids      = wp_list_pluck( $elements, 'id' );

        foreach ( $elements as $element ) {
            if ( 0 !== strpos( $element['id'], 'pro_preview_' ) ) {
                continue;
            }

            foreach ( [ 'field_group_id', 'section_id', 'subpage_id' ] as $pointer ) {
                if ( isset( $element[ $pointer ] ) ) {
                    $this->assertContains( $element[ $pointer ], $ids, $element['id'] . ' points at a missing ' . $pointer . '.' );
                }
            }
        }
    }

    public function test_a_preview_never_uses_the_id_of_a_real_setting(): void {
        $preview_ids = [];

        foreach ( $this->get_settings() as $element ) {
            if ( 0 !== strpos( (string) ( $element['variant'] ?? '' ), 'pro_preview_' ) ) {
                continue;
            }

            $preview_ids[] = $element['id'];

            foreach ( $element['preview_elements'] ?? [] as $background ) {
                $preview_ids[] = $background['id'];
                $this->assertArrayNotHasKey( 'legacy_key', $background );
            }

            $this->assertArrayNotHasKey( 'legacy_key', $element );
        }

        $this->assertNotEmpty( $preview_ids );

        foreach ( $preview_ids as $id ) {
            $this->assertStringStartsWith( 'pro_preview_', $id );
        }
    }

    public function test_nothing_is_added_when_dokan_pro_is_active(): void {
        add_filter( 'dokan_is_pro_exists', '__return_true' );

        $ids = wp_list_pluck( $this->get_settings(), 'id' );

        $this->assertSame( [], preg_grep( '/^pro_preview_/', $ids ) );
        $this->assertSame( [], array_intersect( wp_list_pluck( Catalog::shells(), 'id' ), $ids ) );
    }

    public function test_a_save_stores_no_preview_value(): void {
        ( new SettingsRepository() )->replace( [ 'store_category_mode' => 'single' ] );

        $request = new WP_REST_Request( 'PUT', '/dokan/v1/admin/settings/marketplace' );
        $request->set_body_params(
            [
                'values' => [
                    'catalog_mode_hide_product_price' => 'on',
                    'pro_preview_store_category'      => 'multiple',
                    'pro_preview_live_search'         => 'on',
                ],
            ]
        );

        $response = rest_do_request( $request );
        $stored   = get_option( 'dokan_admin_settings' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [], preg_grep( '/^pro_preview_/', array_keys( $stored ) ) );
        // A store that had Dokan Pro before keeps what it set there.
        $this->assertSame( 'single', $stored['store_category_mode'] );
    }

    public function test_menu_items_follow_vendors(): void {
        $this->set_dokan_submenu();

        ( new Hooks() )->add_menu_items();

        $links = wp_list_pluck( $GLOBALS['submenu']['dokan'], 2 );

        $this->assertSame(
            [
                'admin.php?page=dokan-dashboard#/',
                'admin.php?page=dokan-dashboard#/vendors',
                'admin.php?page=dokan-dashboard&dokan_pro_preview=refunds',
                'admin.php?page=dokan-dashboard&dokan_pro_preview=reports',
                'admin.php?page=dokan-dashboard#/tools',
            ],
            $links
        );
    }

    public function test_menu_items_are_not_added_when_dokan_pro_is_active(): void {
        $this->set_dokan_submenu();
        add_filter( 'dokan_is_pro_exists', '__return_true' );

        ( new Hooks() )->add_menu_items();

        $this->assertCount( 3, $GLOBALS['submenu']['dokan'] );
    }

    public function test_menu_items_are_only_for_administrators(): void {
        $this->set_dokan_submenu();
        wp_set_current_user( $this->seller_id1 );

        ( new Hooks() )->add_menu_items();

        $this->assertCount( 3, $GLOBALS['submenu']['dokan'] );
    }

    private function get_settings(): array {
        $response = rest_do_request( new WP_REST_Request( 'GET', '/dokan/v1/admin/settings' ) );

        $this->assertSame( 200, $response->get_status() );

        return $response->get_data();
    }

    private function set_dokan_submenu(): void {
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['submenu']['dokan'] = [
            [ 'Dashboard', 'manage_woocommerce', 'admin.php?page=dokan-dashboard#/' ],
            [ 'Vendors', 'manage_woocommerce', 'admin.php?page=dokan-dashboard#/vendors' ],
            [ 'Tools', 'manage_woocommerce', 'admin.php?page=dokan-dashboard#/tools' ],
        ];
    }
}

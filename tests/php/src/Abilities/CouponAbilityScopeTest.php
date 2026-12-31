<?php

namespace WeDevs\Dokan\Test\Abilities;

use WeDevs\Dokan\Abilities\CouponAbilityScope;
use WeDevs\Dokan\Abilities\Support\RequestContext;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group abilities
 *
 * Tests that the WooCommerce coupon abilities are vendor-scoped once a plugin opens the vendor
 * coupon feature, and that WooCommerce's own answer stands until then.
 */
class CouponAbilityScopeTest extends DokanTestCase {

    /**
     * System under test.
     *
     * @var CouponAbilityScope
     */
    private $sut;

    public function set_up() {
        parent::set_up();
        $this->sut = new CouponAbilityScope();
        RequestContext::reset();
    }

    public function tear_down() {
        RequestContext::reset();
        parent::tear_down();
    }

    private function force_ability_context(): void {
        add_filter( 'dokan_is_ability_context', '__return_true' );
    }

    private function enable_vendor_coupons(): void {
        add_filter( 'dokan_ability_vendor_coupons_enabled', '__return_true' );
    }

    private function create_coupon( int $author, string $code ): int {
        $coupon = new \WC_Coupon();
        $coupon->set_code( $code );
        $coupon->set_discount_type( 'fixed_cart' );
        $coupon->set_amount( 5 );
        $id = $coupon->save();

        wp_update_post(
            [
                'ID'          => $id,
                'post_author' => $author,
            ]
        );

        return $id;
    }

    public function test_woocommerces_answer_stands_while_the_vendor_feature_is_off() {
        $own = $this->create_coupon( $this->seller_id1, 'own-off' );

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'read', $own, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'edit', $own, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( true, 'edit', $own, 'shop_coupon' ) );

        $refused = $this->sut->explain_vendor_denial( false, 'woocommerce/coupons-query' );
        $this->assertSame( 'dokan_vendor_coupons_unavailable', $refused->get_error_code() );
    }

    public function test_a_vendor_may_read_and_write_only_their_own_coupons() {
        $own     = $this->create_coupon( $this->seller_id1, 'own' );
        $foreign = $this->create_coupon( $this->seller_id2, 'foreign' );

        $this->force_ability_context();
        $this->enable_vendor_coupons();
        wp_set_current_user( $this->seller_id1 );

        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'read', $own, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'edit', $own, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'delete', $own, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'read', 0, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'create', 0, 'shop_coupon' ) );

        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'read', $foreign, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'edit', $foreign, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'delete', $foreign, 'shop_coupon' ) );
    }

    public function test_store_admins_customers_and_other_post_types_are_not_scoped() {
        $foreign = $this->create_coupon( $this->seller_id2, 'foreign-admin' );

        $this->force_ability_context();
        $this->enable_vendor_coupons();

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->scope_coupon_permissions( true, 'edit', $foreign, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'edit', $foreign, 'shop_coupon' ) );

        wp_set_current_user( $this->customer_id );
        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'read', $foreign, 'shop_coupon' ) );

        wp_set_current_user( $this->seller_id1 );
        $this->assertTrue( $this->sut->scope_coupon_permissions( true, 'edit', $foreign, 'product' ) );
    }

    public function test_nothing_changes_outside_an_ability_context() {
        $foreign = $this->create_coupon( $this->seller_id2, 'foreign-plain' );

        $this->enable_vendor_coupons();
        wp_set_current_user( $this->seller_id1 );

        $this->assertTrue( $this->sut->scope_coupon_permissions( true, 'edit', $foreign, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'read', 0, 'shop_coupon' ) );
    }

    public function test_staff_act_on_their_vendors_coupons_with_the_dokan_capabilities() {
        $own     = $this->create_coupon( $this->seller_id1, 'own-staff' );
        $foreign = $this->create_coupon( $this->seller_id2, 'foreign-staff' );

        $this->force_ability_context();
        $this->enable_vendor_coupons();

        // Without the capabilities the dashboard checks, nothing is granted.
        wp_set_current_user( $this->create_vendor_staff( $this->seller_id1 ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'read', $own, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'edit', $own, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'create', 0, 'shop_coupon' ) );

        $staff = new \WP_User( $this->create_vendor_staff( $this->seller_id1 ) );
        $staff->add_cap( 'dokan_view_coupon_menu' );
        $staff->add_cap( 'dokan_edit_coupon' );
        $staff->add_cap( 'dokan_add_coupon' );
        wp_set_current_user( $staff->ID );

        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'read', $own, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'edit', $own, 'shop_coupon' ) );
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'create', 0, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'delete', $own, 'shop_coupon' ) );
        $this->assertFalse( $this->sut->scope_coupon_permissions( true, 'edit', $foreign, 'shop_coupon' ) );
    }

    public function test_a_staff_created_coupon_belongs_to_the_vendor() {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );

        $this->force_ability_context();
        $this->enable_vendor_coupons();
        $this->sut->register_hooks();
        wp_set_current_user( $staff_id );

        $coupon_id = $this->create_coupon( $staff_id, 'by-staff' );
        // create_coupon() re-authors after saving; the hook decided at the save itself.
        $coupon = new \WC_Coupon();
        $coupon->set_code( 'by-staff-hooked' );
        $coupon->set_amount( 1 );
        $coupon->save();

        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $coupon->get_id() ) );
        $this->assertSame( $staff_id, (int) get_post_field( 'post_author', $coupon_id ) );
    }

    public function test_extend_injects_the_vendor_filter_and_the_owning_vendor() {
        $args = $this->sut->extend_coupon_abilities(
            [
                'input_schema'        => [
                    'type'       => 'object',
                    'properties' => [ 'code' => [ 'type' => 'string' ] ],
                ],
                'output_schema'       => [
                    'type'       => 'object',
                    'properties' => [
                        'coupons' => [
                            'type'  => 'array',
                            'items' => [
                                'type'       => 'object',
                                'properties' => [ 'id' => [ 'type' => 'integer' ] ],
                            ],
                        ],
                    ],
                ],
                'permission_callback' => '__return_true',
                'execute_callback'    => '__return_empty_array',
            ],
            'woocommerce/coupons-query'
        );

        $this->assertArrayHasKey( 'vendor_id', $args['input_schema']['properties'] );
        $this->assertArrayHasKey( 'vendor', $args['output_schema']['properties']['coupons']['items']['properties'] );

        $single = $this->sut->extend_coupon_abilities(
            [
                'input_schema'        => [
                    'type'       => 'object',
                    'properties' => [],
                ],
                'output_schema'       => [
                    'type'       => 'object',
                    'properties' => [
                        'coupon' => [
                            'type'       => 'object',
                            'properties' => [ 'id' => [ 'type' => 'integer' ] ],
                        ],
                    ],
                ],
                'permission_callback' => '__return_true',
            ],
            'woocommerce/coupon-create'
        );

        $this->assertArrayNotHasKey( 'vendor_id', $single['input_schema']['properties'] );
        $this->assertArrayHasKey( 'vendor', $single['output_schema']['properties']['coupon']['properties'] );
        $this->assertArrayNotHasKey( 'execute_callback', $single );

        // An unwrapped write ability is enriched on the result filter.
        $own    = $this->create_coupon( $this->seller_id1, 'enriched' );
        $result = $this->sut->enrich_unwrapped_result( [ 'coupon' => [ 'id' => $own ] ], 'woocommerce/coupon-create' );
        $this->assertSame( $this->seller_id1, $result['coupon']['vendor']['id'] );

        // Other abilities are untouched.
        $untouched = [
            'input_schema' => [
                'type'       => 'object',
                'properties' => [],
            ],
        ];
        $this->assertSame( $untouched, $this->sut->extend_coupon_abilities( $untouched, 'woocommerce/products-query' ) );
        $this->assertSame( [ 'x' => 1 ], $this->sut->enrich_unwrapped_result( [ 'x' => 1 ], 'woocommerce/products-query' ) );
    }

    public function test_the_list_is_limited_to_the_vendor_only_while_it_runs() {
        $own     = $this->create_coupon( $this->seller_id1, 'list-own' );
        $foreign = $this->create_coupon( $this->seller_id2, 'list-foreign' );

        $this->force_ability_context();
        $this->enable_vendor_coupons();
        $this->sut->register_hooks();

        // The same query WooCommerce's coupons-query runs.
        $list = static function () {
            $query = new \WP_Query(
                [
                    'post_type'      => 'shop_coupon',
                    'post_status'    => 'any',
                    'posts_per_page' => -1,
                    'fields'         => 'ids',
                ]
            );

            return [ 'coupons' => array_map( static fn( $id ) => [ 'id' => (int) $id ], $query->posts ) ];
        };

        $args = $this->sut->extend_coupon_abilities(
            [
                'input_schema'        => [
                    'type'       => 'object',
                    'properties' => [],
                ],
                'output_schema'       => [
                    'type'       => 'object',
                    'properties' => [],
                ],
                'permission_callback' => '__return_true',
                'execute_callback'    => $list,
            ],
            'woocommerce/coupons-query'
        );

        wp_set_current_user( $this->seller_id1 );
        $ids = wp_list_pluck( call_user_func( $args['execute_callback'], [ 'vendor_id' => $this->seller_id2 ] )['coupons'], 'id' );
        $this->assertContains( $own, $ids );
        $this->assertNotContains( $foreign, $ids );

        // The rows carry their vendor, and the scope is gone once the list has run.
        $this->assertSame( $this->seller_id1, call_user_func( $args['execute_callback'], [] )['coupons'][0]['vendor']['id'] );
        $this->assertContains( $foreign, wp_list_pluck( $list()['coupons'], 'id' ) );

        wp_set_current_user( $this->admin_id );
        $ids = wp_list_pluck( call_user_func( $args['execute_callback'], [] )['coupons'], 'id' );
        $this->assertContains( $own, $ids );
        $this->assertContains( $foreign, $ids );

        $ids = wp_list_pluck( call_user_func( $args['execute_callback'], [ 'vendor_id' => $this->seller_id2 ] )['coupons'], 'id' );
        $this->assertSame( [ $foreign ], $ids );
    }

    public function test_a_vendor_hears_why_a_coupon_ability_was_refused() {
        $this->force_ability_context();
        $this->enable_vendor_coupons();
        wp_set_current_user( $this->seller_id1 );

        $refused = $this->sut->explain_vendor_denial( false, 'woocommerce/coupon-update' );
        $this->assertSame( 'dokan_coupon_not_in_store', $refused->get_error_code() );

        $explained = new \WP_Error( 'elsewhere' );
        $this->assertSame( $explained, $this->sut->explain_vendor_denial( $explained, 'woocommerce/coupon-update' ) );
        $this->assertFalse( $this->sut->explain_vendor_denial( false, 'woocommerce/products-query' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertFalse( $this->sut->explain_vendor_denial( false, 'woocommerce/coupon-update' ) );
    }

    public function test_a_vendor_runs_only_the_named_coupon_abilities_and_a_list_that_can_be_scoped() {
        $this->force_ability_context();
        $this->enable_vendor_coupons();
        wp_set_current_user( $this->seller_id1 );

        // A coupon ability WooCommerce adds later stays with the Store Admin.
        $this->assertSame( 'dokan_coupon_ability_store_admin_only', $this->sut->limit_vendor_coupon_abilities( true, 'woocommerce/coupon-delete' )->get_error_code() );
        $this->assertTrue( $this->sut->limit_vendor_coupon_abilities( true, 'woocommerce/coupon-update' ) );

        // A list registered without a callback cannot be limited to the store, so its read is not granted.
        $this->assertTrue( $this->sut->scope_coupon_permissions( false, 'read', 0, 'shop_coupon' ) );
        $this->sut->extend_coupon_abilities( [ 'permission_callback' => '__return_true' ], 'woocommerce/coupons-query' );
        $this->assertFalse( $this->sut->scope_coupon_permissions( false, 'read', 0, 'shop_coupon' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->limit_vendor_coupon_abilities( true, 'woocommerce/coupon-delete' ) );
    }

    public function test_the_real_coupons_query_lists_only_the_vendors_coupons() {
        if ( ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( 'woocommerce/coupons-query' ) ) {
            $this->markTestSkipped( 'Needs the WooCommerce 11.4 coupon abilities.' );
        }

        $own     = $this->create_coupon( $this->seller_id1, 'real-own' );
        $foreign = $this->create_coupon( $this->seller_id2, 'real-foreign' );

        $this->enable_vendor_coupons();
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );
        add_filter( 'dokan_mcp_enabled', '__return_true' );
        add_filter( 'dokan_mcp_vendor_access_enabled', '__return_true' );

        RequestContext::flag_mcp_request();
        wp_set_current_user( $this->seller_id1 );

        $ability = wp_get_ability( 'woocommerce/coupons-query' );
        $this->assertTrue( $ability->check_permissions( [] ) );

        $result = $ability->execute( [ 'vendor_id' => $this->seller_id2 ] );
        $this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );

        $ids = wp_list_pluck( $result['coupons'], 'id' );
        $this->assertContains( $own, $ids );
        $this->assertNotContains( $foreign, $ids );
        $this->assertSame( $this->seller_id1, $result['coupons'][0]['vendor']['id'] );

        // Another vendor's coupon cannot be edited, and the refusal says why.
        $refused = wp_get_ability( 'woocommerce/coupon-update' )->check_permissions( [ 'id' => $foreign ] );
        $this->assertSame( 'dokan_coupon_not_in_store', $refused->get_error_code() );
        $this->assertTrue( wp_get_ability( 'woocommerce/coupon-update' )->check_permissions( [ 'id' => $own ] ) );

        wp_set_current_user( $this->admin_id );
        $ids = wp_list_pluck( wp_get_ability( 'woocommerce/coupons-query' )->execute( [] )['coupons'], 'id' );
        $this->assertContains( $own, $ids );
        $this->assertContains( $foreign, $ids );
    }
}

<?php

namespace WeDevs\Dokan\Test\Abilities;

use WeDevs\Dokan\Abilities\OrderAbilityScope;
use WeDevs\Dokan\Abilities\Support\RequestContext;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group abilities
 *
 * Tests that WooCommerce order abilities are vendor-scoped over MCP, suborder-aware in their
 * output, and fully inert otherwise.
 */
class OrderAbilityScopeTest extends DokanTestCase {

    /**
     * System under test.
     *
     * @var OrderAbilityScope
     */
    private $sut;

    public function set_up() {
        parent::set_up();
        $this->sut = new OrderAbilityScope();
        // Clear the per-request MCP state so the static flag never leaks between tests.
        RequestContext::reset();
    }

    /**
     * Force the request to be treated as an MCP request.
     *
     * @return void
     */
    private function force_ability_context(): void {
        add_filter( 'dokan_is_ability_context', '__return_true' );
    }

    public function test_order_read_restricted_to_owning_vendor() {
        $order1 = $this->create_single_vendor_order( $this->seller_id1 );
        $order2 = $this->create_single_vendor_order( $this->seller_id2 );

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $this->assertTrue( $this->sut->scope_order_permissions( true, 'read', $order1, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'read', $order2, 'shop_order' ) );
    }

    public function test_order_write_context_also_restricted_to_owning_vendor() {
        $order1 = $this->create_single_vendor_order( $this->seller_id1 );
        $order2 = $this->create_single_vendor_order( $this->seller_id2 );

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $this->assertTrue( $this->sut->scope_order_permissions( true, 'edit', $order1, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'edit', $order2, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'delete', $order2, 'shop_order' ) );
        // A vendor never deletes an order, their own included.
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'delete', $order1, 'shop_order' ) );

        // Admins are unscoped: the incoming (native) permission passes through untouched.
        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->scope_order_permissions( true, 'edit', $order2, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( false, 'edit', $order2, 'shop_order' ) );
    }

    /**
     * Reads are gated like the dashboard (ADR-0007): a single order sits behind
     * `dokan_view_order`, the list behind `dokan_view_order_menu`. Behaviourally free for a
     * default Vendor, who holds both; bites only where staff capabilities were narrowed.
     */
    public function test_staff_order_reads_require_the_dashboard_view_capabilities() {
        $order = $this->create_single_vendor_order( $this->seller_id1 );

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertFalse( $this->sut->scope_order_permissions( true, 'read', $order, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'read', 0, 'shop_order' ) );

        wp_get_current_user()->add_cap( 'dokan_view_order' );
        $this->assertTrue( $this->sut->scope_order_permissions( false, 'read', $order, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'read', 0, 'shop_order' ) );

        wp_get_current_user()->add_cap( 'dokan_view_order_menu' );
        $this->assertTrue( $this->sut->scope_order_permissions( false, 'read', 0, 'shop_order' ) );
    }

    /**
     * Orders are created by checkout, never by a Vendor — the capability map deliberately has
     * no `shop_order`/`create` entry, and the gate fails closed rather than falling back to
     * native capabilities, whose `shop_order` mapping is not a reliable boundary (ADR-0006).
     */
    public function test_order_creation_is_denied_below_store_admin() {
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $this->assertFalse( $this->sut->scope_order_permissions( true, 'create', 0, 'shop_order' ) );
    }

    public function test_batch_order_writes_require_the_manage_order_capability() {
        $order = $this->create_single_vendor_order( $this->seller_id1 );

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertFalse( $this->sut->scope_order_permissions( true, 'batch', $order, 'shop_order' ) );

        // On the live object: wp_set_current_user() short-circuits for an unchanged ID, so a
        // detached WP_User's add_cap() would leave the current user's capability set stale.
        wp_get_current_user()->add_cap( 'dokan_manage_order' );

        $this->assertTrue( $this->sut->scope_order_permissions( false, 'batch', $order, 'shop_order' ) );
    }

    public function test_scope_order_permissions_is_noop_for_unrelated_post_type() {
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        // Unrelated post types must pass the incoming permission through untouched.
        $this->assertFalse( $this->sut->scope_order_permissions( false, 'read', 123, 'product' ) );
        $this->assertTrue( $this->sut->scope_order_permissions( true, 'read', 123, 'product' ) );
    }

    /**
     * The MCP adapter pre-flights an ability's permission check (e.g. for woocommerce/orders-query)
     * *before* it opens a `wp_before_execute_ability` window, so the execution-depth signal is still
     * zero and the request URL is the adapter's own (not /woocommerce/mcp). The adapter firing
     * `mcp_adapter_execute_ability_capability` is what marks the request — without it the vendor's
     * order read was denied. Regression guard for "my orders" returning permission-denied over MCP.
     */
    public function test_flag_mcp_request_grants_order_read_during_adapter_preflight() {
        $order1 = $this->create_single_vendor_order( $this->seller_id1 );
        $order2 = $this->create_single_vendor_order( $this->seller_id2 );

        wp_set_current_user( $this->seller_id1 );

        // Pre-flight conditions: no execution window, no MCP URL. Previously denied.
        $this->assertFalse( RequestContext::is_executing_ability() );
        $this->assertFalse( $this->sut->scope_order_permissions( false, 'read', 0, 'shop_order' ) );

        // The adapter fires this filter before checking the target ability's permission.
        $capability = RequestContext::flag_mcp_request( 'read' );
        $this->assertSame( 'read', $capability, 'The filter value must pass through unchanged.' );
        $this->assertTrue( RequestContext::is_ability_context() );
        $this->assertFalse( RequestContext::is_executing_ability() );

        // Collection-level read is now granted (so the vendor can list), the owned order is
        // readable, and another vendor's order is still denied.
        $this->assertTrue( $this->sut->scope_order_permissions( false, 'read', 0, 'shop_order' ) );
        $this->assertTrue( $this->sut->scope_order_permissions( true, 'read', $order1, 'shop_order' ) );
        $this->assertFalse( $this->sut->scope_order_permissions( true, 'read', $order2, 'shop_order' ) );
    }

    public function test_register_hooks_attaches_mcp_adapter_flag_filter() {
        $this->sut->register_hooks();

        $this->assertNotFalse(
            has_filter( 'mcp_adapter_execute_ability_capability', [ RequestContext::class, 'flag_mcp_request' ] ),
            'register_hooks() must attach the MCP-adapter pre-flight flag filter.'
        );

        // Simulate the adapter firing the filter; the request must then be detected as MCP.
        $this->assertFalse( RequestContext::is_ability_context() );
        apply_filters( 'mcp_adapter_execute_ability_capability', 'read' );
        $this->assertTrue( RequestContext::is_ability_context() );
    }

    public function test_is_ability_context_true_during_ability_execution() {
        $this->assertFalse( RequestContext::is_ability_context() );

        RequestContext::mark_ability_execution_started();
        $this->assertTrue( RequestContext::is_ability_context() );

        RequestContext::mark_ability_execution_finished();
        $this->assertFalse( RequestContext::is_ability_context() );
    }

    public function test_scope_orders_query_limits_to_vendor_orders() {
        $order1 = $this->create_single_vendor_order( $this->seller_id1 );
        $order2 = $this->create_single_vendor_order( $this->seller_id2 );

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $query = $this->sut->scope_orders_query( [] );

        $this->assertArrayHasKey( 'post__in', $query );
        $this->assertContains( $order1, $query['post__in'] );
        $this->assertNotContains( $order2, $query['post__in'] );
    }

    public function test_scope_orders_query_is_noop_when_not_mcp_request() {
        wp_set_current_user( $this->seller_id1 );

        $query = $this->sut->scope_orders_query( [ 'foo' => 'bar' ] );

        $this->assertArrayNotHasKey( 'post__in', $query );
        $this->assertSame( 'bar', $query['foo'] );
    }

    public function test_extend_order_abilities_injects_relationship_schema() {
        $args = $this->sut->extend_order_abilities(
            [
                'output_schema'    => [
                    'type'       => 'object',
                    'properties' => [
                        'orders' => [
                            'type'  => 'array',
                            'items' => [
                                'type'       => 'object',
                                'properties' => [ 'id' => [ 'type' => 'integer' ] ],
                            ],
                        ],
                    ],
                ],
                'execute_callback' => static function ( $input ) {
                    return $input;
                },
            ],
            'woocommerce/orders-query'
        );

        $props = $args['output_schema']['properties']['orders']['items']['properties'];
        $this->assertArrayHasKey( 'parent_id', $props );
        $this->assertArrayHasKey( 'order_relation', $props );
        $this->assertArrayHasKey( 'vendor', $props );
        $this->assertSame( [ 'parent', 'sub_order', 'single' ], $props['order_relation']['enum'] );
    }

    public function test_extend_leaves_unrelated_ability_untouched() {
        $input = [
            'output_schema'    => [
				'type' => 'object',
				'properties' => [],
			],
            'execute_callback' => static function ( $i ) {
                return $i;
            },
        ];

        $this->assertSame( $input, $this->sut->extend_order_abilities( $input, 'woocommerce/products-query' ) );
    }

    public function test_single_vendor_order_is_classified_as_single_with_vendor() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        $enriched = $this->sut->add_relationship_to_order( [ 'id' => $order_id ] );

        // Only a Store Admin is told about parents; everyone else gets no parent_id at all.
        $this->assertArrayNotHasKey( 'parent_id', $enriched );
        $this->assertSame( 'single', $enriched['order_relation'] );
        $this->assertSame( $this->seller_id1, $enriched['vendor']['id'] );
        $this->assertSame( dokan()->vendor->get( $this->seller_id1 )->get_shop_name(), $enriched['vendor']['store_name'] );

        wp_set_current_user( $this->admin_id );
        $this->assertSame( 0, $this->sut->add_relationship_to_order( [ 'id' => $order_id ] )['parent_id'] );
    }

    public function test_multi_vendor_parent_and_sub_orders_are_classified_for_dedup() {
        // The store admin's view: a vendor never sees a parent id (see the test below).
        wp_set_current_user( $this->admin_id );

        // A multi-vendor order: parent holds the full total, each sub-order one vendor's portion.
        $parent_id  = $this->create_multi_vendor_order();
        $suborder_ids = dokan_get_suborder_ids_by( $parent_id );

        $this->assertNotEmpty( $suborder_ids, 'A multi-vendor order must produce sub-orders.' );

        // The parent: total equals the sum of its sub-orders, so it carries no single vendor.
        $parent = $this->sut->add_relationship_to_order( [ 'id' => $parent_id ] );
        $this->assertSame( 0, $parent['parent_id'] );
        $this->assertSame( 'parent', $parent['order_relation'] );
        $this->assertSame( 0, $parent['vendor']['id'] );

        // Each sub-order points at the parent and belongs to exactly one vendor.
        foreach ( $suborder_ids as $suborder_id ) {
            $sub = $this->sut->add_relationship_to_order( [ 'id' => $suborder_id ] );
            $this->assertSame( $parent_id, $sub['parent_id'] );
            $this->assertSame( 'sub_order', $sub['order_relation'] );
            $this->assertGreaterThan( 0, $sub['vendor']['id'] );
        }
    }

    public function test_order_output_is_enriched_through_wrapped_callback() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        $original = static function () use ( $order_id ) {
            return [ 'orders' => [ [ 'id' => $order_id ] ] ];
        };

        $args = $this->sut->extend_order_abilities(
            [
                'output_schema'    => [
					'type' => 'object',
					'properties' => [ 'orders' => [ 'items' => [ 'properties' => [] ] ] ],
				],
                'execute_callback' => $original,
            ],
            'woocommerce/orders-query'
        );

        $result = call_user_func( $args['execute_callback'], [] );

        $this->assertSame( 'single', $result['orders'][0]['order_relation'] );
        $this->assertSame( $this->seller_id1, $result['orders'][0]['vendor']['id'] );
    }

    /**
     * Mirrors Dokan's REST order update: a vendor may change status only while the "Order Status
     * Change" selling option is on. Store admins are never subject to it.
     */
    public function test_vendor_status_change_honours_the_selling_option() {
        $this->force_ability_context();

        wp_set_current_user( $this->seller_id1 );
        $this->assertTrue( $this->sut->honour_order_status_change_setting( true, 'woocommerce/order-update-status' ) );

        dokan_save_legacy_settings_section( 'dokan_selling', [ 'order_status_change' => 'off' ] );
        $this->flush_settings_caches();

        $refused = $this->sut->honour_order_status_change_setting( true, 'woocommerce/order-update-status' );
        $this->assertInstanceOf( \WP_Error::class, $refused );
        $this->assertSame( 'dokan_order_status_change_disabled', $refused->get_error_code() );

        // Other order tools and other actors are untouched.
        $this->assertTrue( $this->sut->honour_order_status_change_setting( true, 'woocommerce/order-add-note' ) );
        $this->assertFalse( $this->sut->honour_order_status_change_setting( false, 'woocommerce/order-update-status' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->honour_order_status_change_setting( true, 'woocommerce/order-update-status' ) );
    }

    public function test_a_vendor_runs_only_the_listed_order_abilities() {
        // The Abilities REST API checks permission before an Ability Context starts: the rule holds there too.
        wp_set_current_user( $this->seller_id1 );
        $this->assertSame( 'dokan_order_ability_store_admin_only', $this->sut->limit_vendor_order_abilities( true, 'woocommerce/order-delete' )->get_error_code() );

        $this->force_ability_context();

        // WooCommerce 11.4's order writes, the older REST-bridge ones, and one WooCommerce has not added yet.
        $refused_abilities = [
            'woocommerce/order-create',
            'woocommerce/order-update',
            'woocommerce/order-delete',
            'woocommerce/order-refund-create',
            'woocommerce/order-send-email',
            'woocommerce/orders-create',
            'woocommerce/orders-update',
            'woocommerce/order-added-later',
        ];

        foreach ( $refused_abilities as $ability ) {
            $refused = $this->sut->limit_vendor_order_abilities( true, $ability );
            $this->assertInstanceOf( \WP_Error::class, $refused, $ability );
            $this->assertSame( 'dokan_order_ability_store_admin_only', $refused->get_error_code(), $ability );

            // A bare refusal from the gate gets the same reason instead of "not your order".
            $this->assertSame( 'dokan_order_ability_store_admin_only', $this->sut->limit_vendor_order_abilities( false, $ability )->get_error_code(), $ability );
        }

        // Reading orders, a status change and a note stay with the vendor; other abilities are not touched.
        $allowed_abilities = [
            'woocommerce/orders-query',
            'woocommerce/order-notes-query',
            'woocommerce/order-refunds-query',
            'woocommerce/order-update-status',
            'woocommerce/order-add-note',
            'woocommerce/orders-list',
            'woocommerce/orders-get',
            'woocommerce/products-query',
        ];

        foreach ( $allowed_abilities as $ability ) {
            $this->assertTrue( $this->sut->limit_vendor_order_abilities( true, $ability ), $ability );
        }

        // An explained refusal and the Store Admin pass through.
        $explained = new \WP_Error( 'elsewhere' );
        $this->assertSame( $explained, $this->sut->limit_vendor_order_abilities( $explained, 'woocommerce/order-delete' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->limit_vendor_order_abilities( true, 'woocommerce/order-delete' ) );

        // A caller who is no vendor keeps WooCommerce's answer.
        wp_set_current_user( $this->customer_id );
        $this->assertFalse( $this->sut->limit_vendor_order_abilities( false, 'woocommerce/order-delete' ) );

        // The rule also runs inside the wrapped permission callback.
        $args = $this->sut->extend_order_abilities( [ 'permission_callback' => '__return_true' ], 'woocommerce/order-delete' );
        wp_set_current_user( $this->seller_id1 );
        $this->assertSame( 'dokan_order_ability_store_admin_only', call_user_func( $args['permission_callback'], [] )->get_error_code() );
    }

    public function test_a_vendor_and_their_staff_cannot_edit_delete_or_email_an_own_order_through_the_real_abilities() {
        if ( ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( 'woocommerce/order-update' ) || ! wp_get_ability( 'woocommerce/order-delete' ) ) {
            $this->markTestSkipped( 'WooCommerce 11.4 adds the order-update and order-delete abilities.' );
        }

        $own      = $this->create_single_vendor_order( $this->seller_id1 );
        $total    = wc_get_order( $own )->get_total();
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        get_userdata( $staff_id )->add_cap( 'dokan_manage_order' );
        get_userdata( $this->seller_id1 )->add_cap( 'dokan_manage_order' );

        $this->force_ability_context();

        // WordPress reports a refusal that carries a reason as incorrect usage.
        $this->setExpectedIncorrectUsage( 'WP_Ability::execute' );

        $calls = [
            'woocommerce/order-update'     => [
                'id'      => $own,
                'billing' => [ 'email' => 'changed@example.test' ],
            ],
            'woocommerce/order-send-email' => [
                'id'    => $own,
                'email' => 'invoice',
            ],
            'woocommerce/order-delete'     => [ 'id' => $own ],
        ];

        foreach ( [ $this->seller_id1, $staff_id ] as $user_id ) {
            wp_set_current_user( $user_id );

            foreach ( $calls as $ability => $input ) {
                $this->assertWPError( wp_get_ability( $ability )->execute( $input ), "$ability as user $user_id" );
            }

            // A permanent delete is refused like a move to the trash.
            $this->assertWPError(
                wp_get_ability( 'woocommerce/order-delete' )->execute(
                    [
                        'id'    => $own,
                        'force' => true,
                    ]
                )
            );
        }

        $order = wc_get_order( $own );
        $this->assertInstanceOf( \WC_Order::class, $order );
        $this->assertNotSame( 'trash', $order->get_status() );
        $this->assertSame( $total, $order->get_total() );
        $this->assertNotSame( 'changed@example.test', $order->get_billing_email() );
    }

    public function test_order_output_carries_the_earning_split_for_those_who_may_see_it() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        wp_set_current_user( $this->seller_id1 );
        $own = $this->sut->add_relationship_to_order( [ 'id' => $order_id ] );

        $this->assertArrayHasKey( 'earning', $own );
        $this->assertIsFloat( $own['earning']['vendor_earning'] );
        $this->assertIsFloat( $own['earning']['admin_commission'] );

        wp_set_current_user( $this->admin_id );
        $this->assertArrayHasKey( 'earning', $this->sut->add_relationship_to_order( [ 'id' => $order_id ] ) );

        // Another vendor never sees it; staff only with the sales-overview capability.
        wp_set_current_user( $this->seller_id2 );
        $this->assertArrayNotHasKey( 'earning', $this->sut->add_relationship_to_order( [ 'id' => $order_id ] ) );

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->assertArrayNotHasKey( 'earning', $this->sut->add_relationship_to_order( [ 'id' => $order_id ] ) );

        wp_get_current_user()->add_cap( 'dokan_view_sales_overview' );
        $this->assertArrayHasKey( 'earning', $this->sut->add_relationship_to_order( [ 'id' => $order_id ] ) );
    }

    public function test_parent_order_has_no_earning_split() {
        $parent_id = $this->create_multi_vendor_order();

        wp_set_current_user( $this->admin_id );
        $parent = $this->sut->add_relationship_to_order( [ 'id' => $parent_id ] );

        $this->assertSame( 'parent', $parent['order_relation'] );
        $this->assertArrayNotHasKey( 'earning', $parent );
    }

    public function test_a_vendor_hears_why_an_order_ability_was_refused() {
        $this->force_ability_context();
        $scope = new OrderAbilityScope();

        wp_set_current_user( $this->seller_id1 );
        $refused = $scope->explain_vendor_denial( false, 'woocommerce/orders-query' );

        $this->assertInstanceOf( \WP_Error::class, $refused );
        $this->assertSame( 'dokan_order_not_in_store', $refused->get_error_code() );

        // Granted results, other abilities and store admins pass through untouched.
        $this->assertTrue( $scope->explain_vendor_denial( true, 'woocommerce/orders-query' ) );
        $this->assertFalse( $scope->explain_vendor_denial( false, 'woocommerce/products-query' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertFalse( $scope->explain_vendor_denial( false, 'woocommerce/orders-query' ) );
    }

    public function test_a_vendor_never_learns_the_parent_order_id() {
        $parent_id    = $this->create_multi_vendor_order();
        $suborder_ids = dokan_get_suborder_ids_by( $parent_id );
        $sub_id       = (int) reset( $suborder_ids );
        $vendor_id    = (int) dokan_get_seller_id_by_order( $sub_id );

        $this->assertGreaterThan( 0, $vendor_id );

        wp_set_current_user( $vendor_id );
        $seen = $this->sut->add_relationship_to_order( [ 'id' => $sub_id ] );

        $this->assertSame( 'sub_order', $seen['order_relation'] );
        $this->assertArrayNotHasKey( 'parent_id', $seen );

        wp_set_current_user( $this->admin_id );
        $this->assertSame( $parent_id, $this->sut->add_relationship_to_order( [ 'id' => $sub_id ] )['parent_id'] );
    }

    public function test_the_rest_proxy_shapes_are_annotated_too() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        // The pre-11.3 list keeps its rows in `data`.
        $list = $this->sut->extend_order_abilities(
            [
                'execute_callback' => static function () use ( $order_id ) {
                    return [ 'data' => [ [ 'id' => $order_id ] ] ];
                },
            ],
            'woocommerce/orders-list'
        );
        $rows = call_user_func( $list['execute_callback'], [] );
        $this->assertSame( 'single', $rows['data'][0]['order_relation'] );
        $this->assertSame( $this->seller_id1, $rows['data'][0]['vendor']['id'] );

        // Its single order is the result itself.
        $single = $this->sut->extend_order_abilities(
            [
                'execute_callback' => static function () use ( $order_id ) {
                    return [ 'id' => $order_id ];
                },
            ],
            'woocommerce/orders-get'
        );
        $order = call_user_func( $single['execute_callback'], [] );
        $this->assertSame( 'single', $order['order_relation'] );
        $this->assertSame( $this->seller_id1, $order['vendor']['id'] );

        // A result that holds no order is returned as it is.
        $other = $this->sut->extend_order_abilities(
            [
                'execute_callback' => static function () {
                    return [ 'deleted' => true ];
                },
            ],
            'woocommerce/orders-get'
        );
        $this->assertSame( [ 'deleted' => true ], call_user_func( $other['execute_callback'], [] ) );
    }

    public function test_a_single_order_entity_is_annotated_like_a_row() {
        $order_id = $this->create_single_vendor_order( $this->seller_id1 );

        $args = $this->sut->extend_order_abilities(
            [
                'output_schema'    => [
                    'type'       => 'object',
                    'properties' => [
						'order' => [
							'type' => 'object',
							'properties' => [ 'id' => [ 'type' => 'integer' ] ],
						],
					],
                ],
                'execute_callback' => static function () use ( $order_id ) {
                    return [ 'order' => [ 'id' => $order_id ] ];
                },
            ],
            'woocommerce/order-add-note'
        );

        $this->assertArrayHasKey( 'order_relation', $args['output_schema']['properties']['order']['properties'] );

        $result = call_user_func( $args['execute_callback'], [] );

        $this->assertSame( 'single', $result['order']['order_relation'] );
        $this->assertSame( $this->seller_id1, $result['order']['vendor']['id'] );
    }

    /**
     * The selling option and the explanation live in the permission callback itself, so they
     * hold on every WordPress with the Abilities API.
     */
    public function test_the_permission_callback_is_wrapped_for_vendors() {
        $this->force_ability_context();

        $args = $this->sut->extend_order_abilities(
            [
                'permission_callback' => '__return_false',
                'execute_callback'    => '__return_empty_array',
            ],
            'woocommerce/order-notes-query'
        );

        wp_set_current_user( $this->seller_id1 );
        $refused = call_user_func( $args['permission_callback'], [] );

        $this->assertInstanceOf( \WP_Error::class, $refused );
        $this->assertSame( 'dokan_order_not_in_store', $refused->get_error_code() );

        wp_set_current_user( $this->admin_id );
        $this->assertFalse( call_user_func( $args['permission_callback'], [] ) );

        dokan_save_legacy_settings_section( 'dokan_selling', [ 'order_status_change' => 'off' ] );
        $this->flush_settings_caches();

        $args = $this->sut->extend_order_abilities(
            [
                'permission_callback' => '__return_true',
                'execute_callback'    => '__return_empty_array',
            ],
            'woocommerce/order-update-status'
        );

        wp_set_current_user( $this->seller_id1 );
        $this->assertSame( 'dokan_order_status_change_disabled', call_user_func( $args['permission_callback'], [] )->get_error_code() );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( call_user_func( $args['permission_callback'], [] ) );
    }
}

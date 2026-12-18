<?php

namespace WeDevs\Dokan\Test\Abilities;

use WeDevs\Dokan\Abilities\ProductAbilityScope;
use WeDevs\Dokan\Abilities\Support\RequestContext;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group abilities
 *
 * Tests that WooCommerce product abilities are vendor-scoped over MCP, and fully inert otherwise.
 */
class ProductAbilityScopeTest extends DokanTestCase {

    /**
     * System under test.
     *
     * @var ProductAbilityScope
     */
    private $sut;

    public function set_up() {
        parent::set_up();
        $this->sut = new ProductAbilityScope();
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

    public function test_scope_products_query_is_noop_without_active_filter() {
        // The product query scope is only set while a products-query ability runs.
        wp_set_current_user( $this->seller_id1 );

        $query = $this->sut->scope_products_query( [ 'post_type' => 'product' ] );

        $this->assertArrayNotHasKey( 'author', $query );
        $this->assertArrayNotHasKey( 'post_status', $query );
    }

    public function test_published_product_is_publicly_readable() {
        $other_published = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        // A published product is public, even another vendor's.
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', $other_published, 'product' ) );

        // A store admin and a customer see it too, as on the storefront.
        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', $other_published, 'product' ) );

        wp_set_current_user( $this->customer_id );
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', $other_published, 'product' ) );
    }

    public function test_published_product_is_not_granted_to_anonymous_callers() {
        $published = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $this->force_ability_context();
        wp_set_current_user( 0 );

        // MCP transports authenticate first, so the grant never applies; WooCommerce's answer passes through.
        $this->assertFalse( $this->sut->scope_product_permissions( false, 'read', $published, 'product' ) );
        $this->assertTrue( $this->sut->scope_product_permissions( true, 'read', $published, 'product' ) );
    }

    public function test_unpublished_product_readable_only_by_owner_or_admin() {
        $other_draft = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();
        $own_draft   = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();
        wp_update_post(
            [
				'ID' => $other_draft,
				'post_status' => 'draft',
			]
        );
        wp_update_post(
            [
				'ID' => $own_draft,
				'post_status' => 'draft',
			]
        );

        $this->force_ability_context();

        wp_set_current_user( $this->seller_id1 );
        $this->assertFalse( $this->sut->scope_product_permissions( true, 'read', $other_draft, 'product' ) );
        $this->assertTrue( $this->sut->scope_product_permissions( true, 'read', $own_draft, 'product' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', $other_draft, 'product' ) );
    }

    public function test_scope_product_permissions_is_noop_for_unrelated_post_type() {
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        // Unrelated post types must pass the incoming permission through untouched.
        $this->assertFalse( $this->sut->scope_product_permissions( false, 'read', 123, 'shop_order' ) );
        $this->assertTrue( $this->sut->scope_product_permissions( true, 'read', 123, 'shop_order' ) );
    }

    public function test_scope_product_permissions_is_noop_when_not_mcp_request() {
        $other_draft = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();
        wp_update_post(
            [
				'ID' => $other_draft,
				'post_status' => 'draft',
			]
        );

        wp_set_current_user( $this->seller_id1 );

        // Without MCP context the incoming permission is returned unchanged (no enforcement).
        $this->assertTrue( $this->sut->scope_product_permissions( true, 'read', $other_draft, 'product' ) );
    }

    public function test_staff_created_product_is_authored_to_parent_vendor() {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );

        $this->force_ability_context();
        wp_set_current_user( $staff_id );
        $this->sut->register_hooks();

        $product = new \WC_Product_Simple();
        $product->set_name( 'Staff product' );
        $product->save();

        // WooCommerce authors to the staff user; our hook reassigns to the parent vendor.
        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $product->get_id() ) );
    }

    public function test_vendor_created_product_keeps_vendor_author() {
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );
        $this->sut->register_hooks();

        $product = new \WC_Product_Simple();
        $product->set_name( 'Vendor product' );
        $product->save();

        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $product->get_id() ) );
    }

    public function test_a_vendor_without_direct_publishing_is_held_for_review() {
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );
        $this->sut->register_hooks();

        // A create that names no status, which WooCommerce would publish.
        $product = new \WC_Product_Simple();
        $product->set_name( 'Unreviewed product' );
        $product->save();
        $this->assertSame( 'pending', get_post_status( $product->get_id() ) );

        // Asking for publish afterwards changes nothing.
        $product->set_status( 'publish' );
        $product->save();
        $this->assertSame( 'pending', get_post_status( $product->get_id() ) );

        // Once the Store Admin has approved it, an edit that leaves the status alone keeps it live.
        wp_update_post(
            [
                'ID'          => $product->get_id(),
                'post_status' => 'publish',
            ]
        );
        $approved = wc_get_product( $product->get_id() );
        $approved->set_regular_price( '12' );
        $approved->save();
        $this->assertSame( 'publish', get_post_status( $product->get_id() ) );

        // So does one that names the status it already has, as a REST edit without a status does.
        $approved->set_status( 'publish' );
        $approved->set_name( 'Reviewed product' );
        $approved->save();
        $this->assertSame( 'publish', get_post_status( $product->get_id() ) );
    }

    public function test_scheduled_products_staff_and_disabled_vendors_are_held_too() {
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );

        $this->force_ability_context();
        $this->sut->register_hooks();

        // Scheduling is a way to go live later, so it is held like publish.
        wp_set_current_user( $this->seller_id1 );
        $scheduled = new \WC_Product_Simple();
        $scheduled->set_name( 'Scheduled product' );
        $scheduled->set_status( 'future' );
        $scheduled->save();
        $this->assertSame( 'pending', get_post_status( $scheduled->get_id() ) );

        // Vendor Staff answer to their Vendor's publishing right, not their own.
        wp_set_current_user( $this->create_vendor_staff( $this->seller_id1 ) );
        $by_staff = new \WC_Product_Simple();
        $by_staff->set_name( 'Staff product' );
        $by_staff->save();
        $this->assertSame( 'pending', get_post_status( $by_staff->get_id() ) );

        // A vendor who publishes directly loses that with their selling.
        update_user_meta( $this->seller_id1, 'dokan_publishing', 'yes' );
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'no' );
        wp_set_current_user( $this->seller_id1 );
        $disabled = new \WC_Product_Simple();
        $disabled->set_name( 'Disabled vendor product' );
        $disabled->save();
        $this->assertSame( 'pending', get_post_status( $disabled->get_id() ) );
    }

    public function test_the_store_admin_is_told_once_about_a_held_product() {
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );
        $this->sut->register_hooks();

        reset_phpmailer_instance();

        $product = new \WC_Product_Simple();
        $product->set_name( 'Unreviewed product' );
        $product->save();

        // The pending-review email went out, and marked the product as announced.
        $mailer = tests_retrieve_phpmailer_instance();
        $this->assertCount( 1, $mailer->mock_sent );
        $this->assertStringContainsString( 'Unreviewed product', $mailer->get_sent()->subject );
        $this->assertSame( 'yes', get_post_meta( $product->get_id(), '_dokan_new_product_email_sent', true ) );

        // Held again later, the same product is not announced a second time.
        $held = wc_get_product( $product->get_id() );
        $held->set_status( 'draft' );
        $held->save();
        $held->set_status( 'publish' );
        $held->save();

        $this->assertSame( 'pending', get_post_status( $product->get_id() ) );
        $this->assertCount( 1, $mailer->mock_sent );
    }

    public function test_direct_publishing_vendors_and_store_admins_publish() {
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );
        update_user_meta( $this->seller_id1, 'dokan_publishing', 'yes' );

        $this->force_ability_context();
        $this->sut->register_hooks();

        foreach ( [ $this->seller_id1, $this->admin_id ] as $user_id ) {
            wp_set_current_user( $user_id );

            $product = new \WC_Product_Simple();
            $product->set_name( 'Trusted product' );
            $product->save();

            $this->assertSame( 'publish', get_post_status( $product->get_id() ) );
        }
    }

    public function test_products_saved_outside_an_ability_context_are_not_held() {
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );

        wp_set_current_user( $this->seller_id1 );
        $this->sut->register_hooks();

        $product = new \WC_Product_Simple();
        $product->set_name( 'Dashboard product' );
        $product->save();

        // The dashboard and REST API apply their own rule; this one only follows the Ability.
        $this->assertSame( 'publish', get_post_status( $product->get_id() ) );
    }

    public function test_product_author_untouched_when_not_mcp_request() {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );

        wp_set_current_user( $staff_id );
        $this->sut->register_hooks();

        $product = new \WC_Product_Simple();
        $product->set_name( 'Dashboard product' );
        $product->save();

        // Outside MCP we must not interfere; WooCommerce's default author stands.
        $this->assertSame( $staff_id, (int) get_post_field( 'post_author', $product->get_id() ) );
    }

    public function test_extend_injects_vendor_id_into_flat_schema() {
        $args = $this->sut->extend_product_abilities(
            [
                'input_schema'     => [
					'type' => 'object',
					'properties' => [ 'name' => [ 'type' => 'string' ] ],
				],
                'execute_callback' => static function ( $input ) {
                    return $input;
                },
            ],
            'woocommerce/products-create'
        );

        $this->assertArrayHasKey( 'vendor_id', $args['input_schema']['properties'] );
    }

    public function test_extend_injects_vendor_id_into_each_oneof_branch() {
        $args = $this->sut->extend_product_abilities(
            [
                'input_schema'     => [
                    'type'  => 'object',
                    'oneOf' => [
                        [ 'properties' => [ 'name' => [ 'type' => 'string' ] ] ],
                        [ 'properties' => [ 'id' => [ 'type' => 'integer' ] ] ],
                    ],
                ],
                'execute_callback' => static function ( $input ) {
                    return $input;
                },
            ],
            'woocommerce/product-create'
        );

        $this->assertArrayHasKey( 'vendor_id', $args['input_schema']['oneOf'][0]['properties'] );
        $this->assertArrayHasKey( 'vendor_id', $args['input_schema']['oneOf'][1]['properties'] );
    }

    public function test_extend_leaves_unrelated_ability_untouched() {
        $input = [
            'input_schema'     => [
				'type' => 'object',
				'properties' => [],
			],
            'execute_callback' => static function ( $i ) {
                return $i;
            },
        ];

        $this->assertSame( $input, $this->sut->extend_product_abilities( $input, 'something/else' ) );
    }

    /**
     * Build the wrapped product-create callback whose "original" creates a real product.
     *
     * @return callable
     */
    private function wrapped_create_callback(): callable {
        $original = static function () {
            $product = new \WC_Product_Simple();
            $product->set_name( 'Created via ability' );
            $product->save();

            return [ 'id' => $product->get_id() ];
        };

        $args = $this->sut->extend_product_abilities(
            [
                'input_schema'     => [
					'type' => 'object',
					'properties' => [],
				],
                'execute_callback' => $original,
            ],
            'woocommerce/products-create'
        );

        return $args['execute_callback'];
    }

    public function test_admin_must_select_vendor_when_creating_over_mcp() {
        $this->force_ability_context();
        $this->sut->register_hooks();
        wp_set_current_user( $this->admin_id );

        $result = call_user_func( $this->wrapped_create_callback(), [ 'name' => 'X' ] );

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'dokan_ability_vendor_required', $result->get_error_code() );
    }

    public function test_admin_rejects_invalid_vendor_when_creating() {
        $this->force_ability_context();
        $this->sut->register_hooks();
        wp_set_current_user( $this->admin_id );

        $result = call_user_func(
            $this->wrapped_create_callback(), [
				'name' => 'X',
				'vendor_id' => $this->customer_id,
			]
        );

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'dokan_ability_invalid_vendor', $result->get_error_code() );
    }

    public function test_admin_create_authors_product_to_selected_vendor() {
        $this->force_ability_context();
        $this->sut->register_hooks();
        wp_set_current_user( $this->admin_id );

        $result = call_user_func(
            $this->wrapped_create_callback(), [
				'name' => 'X',
				'vendor_id' => $this->seller_id1,
			]
        );

        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $result['id'] ) );
    }

    public function test_vendor_create_is_forced_to_own_store() {
        $this->force_ability_context();
        $this->sut->register_hooks();
        wp_set_current_user( $this->seller_id1 );

        // Supplies another vendor's id; must be ignored in favor of their own store.
        $result = call_user_func(
            $this->wrapped_create_callback(), [
				'name' => 'X',
				'vendor_id' => $this->seller_id2,
			]
        );

        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $result['id'] ) );
    }

    public function test_vendor_id_never_reaches_woocommerce() {
        $this->force_ability_context();
        $this->sut->register_hooks();
        wp_set_current_user( $this->admin_id );

        $received = null;
        $args     = $this->sut->extend_product_abilities(
            [
                'input_schema'     => [
                    'type'       => 'object',
                    'properties' => [],
                ],
                'execute_callback' => static function ( $input ) use ( &$received ) {
                    $received = $input;

                    return [ 'id' => 0 ];
                },
            ],
            'woocommerce/product-create'
        );

        call_user_func(
            $args['execute_callback'], [
				'name' => 'X',
				'vendor_id' => $this->seller_id1,
			]
        );

        $this->assertSame( [ 'name' => 'X' ], $received );
    }

    /**
     * WooCommerce 11.3 registers product-create without an execute callback, so the vendor is
     * resolved on the input filter and the output annotated on the result filter.
     */
    public function test_an_unwrappable_create_ability_is_handled_on_the_input_and_result_filters() {
        $this->force_ability_context();
        $this->sut->register_hooks();

        $args = $this->sut->extend_product_abilities(
            [
                'input_schema'  => [
                    'type'       => 'object',
                    'properties' => [],
                ],
                'output_schema' => [
                    'type'       => 'object',
                    'properties' => [
						'product' => [
							'type' => 'object',
							'properties' => [ 'id' => [ 'type' => 'integer' ] ],
						],
					],
                ],
            ],
            'woocommerce/product-create'
        );

        $this->assertArrayNotHasKey( 'execute_callback', $args );
        $this->assertArrayHasKey( 'vendor_id', $args['input_schema']['properties'] );

        wp_set_current_user( $this->admin_id );
        $this->assertSame( 'dokan_ability_vendor_required', $this->sut->normalize_unwrapped_input( [ 'name' => 'X' ], 'woocommerce/product-create' )->get_error_code() );

        $input = $this->sut->normalize_unwrapped_input(
            [
				'name' => 'X',
				'vendor_id' => $this->seller_id1,
			], 'woocommerce/product-create'
        );
        $this->assertSame( [ 'name' => 'X' ], $input );

        // The product WooCommerce now saves is authored to the selected vendor.
        $product = new \WC_Product_Simple();
        $product->set_name( 'Created on the filters' );
        $product->save();
        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $product->get_id() ) );

        $result = $this->sut->enrich_unwrapped_result( [ 'product' => [ 'id' => $product->get_id() ] ], 'woocommerce/product-create' );
        $this->assertSame( $this->seller_id1, $result['product']['vendor']['id'] );

        // Other abilities and other input pass through untouched.
        $this->assertSame( [ 'id' => 1 ], $this->sut->normalize_unwrapped_input( [ 'id' => 1 ], 'woocommerce/products-query' ) );
        $this->assertSame( [ 'x' => 1 ], $this->sut->enrich_unwrapped_result( [ 'x' => 1 ], 'woocommerce/products-query' ) );
    }

    public function test_extend_injects_vendor_into_products_query_output_schema() {
        $args = $this->sut->extend_product_abilities(
            [
                'output_schema'    => [
                    'type'       => 'object',
                    'properties' => [
                        'products' => [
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
            'woocommerce/products-query'
        );

        $this->assertArrayHasKey( 'vendor', $args['output_schema']['properties']['products']['items']['properties'] );
    }

    public function test_products_query_output_is_enriched_with_owning_vendor() {
        $product_id = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $original = static function () use ( $product_id ) {
            return [ 'products' => [ [ 'id' => $product_id ] ] ];
        };

        $args = $this->sut->extend_product_abilities(
            [
                'output_schema'    => [
					'type' => 'object',
					'properties' => [ 'products' => [ 'items' => [ 'properties' => [] ] ] ],
				],
                'execute_callback' => $original,
            ],
            'woocommerce/products-query'
        );

        $result = call_user_func( $args['execute_callback'], [] );

        $vendor = $result['products'][0]['vendor'];
        $this->assertSame( $this->seller_id1, $vendor['id'] );
        $this->assertSame( dokan()->vendor->get( $this->seller_id1 )->get_shop_name(), $vendor['store_name'] );
    }

    /**
     * Run a products-query whose "original" returns the scoped product data-store query.
     *
     * @param array $input Ability input.
     *
     * @return array The query args after the product query scope has been applied.
     */
    private function products_query_scope_for( array $input ): array {
        $original = static function () {
            return apply_filters(
                'woocommerce_product_data_store_cpt_get_products_query',
                [ 'post_type' => 'product' ],
                [],
                null
            );
        };

        $args = $this->sut->extend_product_abilities(
            [
                'input_schema'     => [
					'type' => 'object',
					'properties' => [],
				],
                'output_schema'    => [
					'type' => 'object',
					'properties' => [ 'products' => [ 'items' => [ 'properties' => [] ] ] ],
				],
                'execute_callback' => $original,
            ],
            'woocommerce/products-query'
        );

        return call_user_func( $args['execute_callback'], $input );
    }

    public function test_products_query_injects_vendor_filter_into_input_schema() {
        $args = $this->sut->extend_product_abilities(
            [
                'input_schema'     => [
					'type' => 'object',
					'properties' => [],
				],
                'execute_callback' => static function ( $i ) {
                    return $i;
                },
            ],
            'woocommerce/products-query'
        );

        $this->assertArrayHasKey( 'vendor_id', $args['input_schema']['properties'] );
    }

    public function test_products_query_with_no_filter_is_published_only_for_vendor() {
        $this->sut->register_hooks();
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $query = $this->products_query_scope_for( [] );

        // Every store's published products, like the storefront: no author pin.
        $this->assertArrayNotHasKey( 'author', $query );
        $this->assertSame( 'publish', $query['post_status'] );
    }

    public function test_products_query_with_no_filter_is_published_only_for_a_customer() {
        $this->sut->register_hooks();
        $this->force_ability_context();
        wp_set_current_user( $this->customer_id );

        $query = $this->products_query_scope_for( [] );

        $this->assertArrayNotHasKey( 'author', $query );
        $this->assertSame( 'publish', $query['post_status'] );
    }

    public function test_products_query_filtering_own_store_shows_all_statuses() {
        $this->sut->register_hooks();
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $query = $this->products_query_scope_for( [ 'vendor_id' => $this->seller_id1 ] );

        $this->assertSame( $this->seller_id1, $query['author'] );
        $this->assertArrayNotHasKey( 'post_status', $query );
    }

    public function test_products_query_filtering_other_vendor_is_published_only() {
        $this->sut->register_hooks();
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $query = $this->products_query_scope_for( [ 'vendor_id' => $this->seller_id2 ] );

        $this->assertSame( $this->seller_id2, $query['author'] );
        $this->assertSame( 'publish', $query['post_status'] );
    }

    public function test_products_query_admin_sees_all_statuses_for_target_vendor() {
        $this->sut->register_hooks();
        $this->force_ability_context();
        wp_set_current_user( $this->admin_id );

        $query = $this->products_query_scope_for( [ 'vendor_id' => $this->seller_id2 ] );

        $this->assertSame( $this->seller_id2, $query['author'] );
        $this->assertArrayNotHasKey( 'post_status', $query );
    }

    /**
     * The gate denies cross-vendor writes itself rather than relying on native capabilities.
     *
     * The incoming permission is deliberately `true` here: native capabilities happen to deny
     * cross-vendor product writes, but the equivalent order check does not, so the layer must not
     * depend on them. See ADR-0006.
     */
    public function test_cross_vendor_writes_are_denied_by_the_ownership_gate() {
        $other_product = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();

        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );

        $this->assertFalse( $this->sut->scope_product_permissions( true, 'edit', $other_product, 'product' ) );
        $this->assertFalse( $this->sut->scope_product_permissions( true, 'delete', $other_product, 'product' ) );

        // Native capabilities agree for products; the gate does not depend on that.
        $this->assertFalse( current_user_can( 'edit_post', $other_product ) );
        $this->assertFalse( current_user_can( 'delete_post', $other_product ) );
    }

    /**
     * Vendor staff act on records authored by their parent vendor, which native capabilities
     * cannot express — they hold `edit_product` but not `edit_others_products`. Without this the
     * MCP surface grants staff *less* than Dokan's own REST API. See ADR-0007.
     */
    public function test_staff_may_write_their_vendors_product_despite_native_caps() {
        $own_product = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        ( new \WP_User( $staff_id ) )->add_cap( 'dokan_edit_product' );

        $this->force_ability_context();
        wp_set_current_user( $staff_id );

        // Native capabilities refuse this write.
        $this->assertFalse( current_user_can( 'edit_post', $own_product ) );

        // The gate grants it, matching the vendor dashboard.
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'edit', $own_product, 'product' ) );
    }

    public function test_staff_without_the_capability_may_not_write() {
        $own_product = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );

        $this->force_ability_context();

        $this->assertFalse( current_user_can( 'dokan_edit_product' ) );
        $this->assertFalse( $this->sut->scope_product_permissions( true, 'edit', $own_product, 'product' ) );
    }

    /**
     * Unpublished-product reads are gated like the dashboard's product list — ownership alone
     * is not enough below Store Admin (ADR-0007 applies to reads too). Published products stay
     * public regardless of capabilities.
     */
    public function test_staff_unpublished_product_reads_require_the_view_capability() {
        $draft = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();
        wp_update_post(
            [
                'ID'          => $draft,
                'post_status' => 'draft',
            ]
        );

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertFalse( $this->sut->scope_product_permissions( true, 'read', $draft, 'product' ) );

        wp_get_current_user()->add_cap( 'dokan_view_product_menu' );
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', $draft, 'product' ) );
    }

    public function test_published_product_reads_stay_public_without_any_capability() {
        $product = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', $product, 'product' ) );
    }

    public function test_staff_products_query_is_published_only_without_the_view_capability() {
        $this->sut->register_hooks();
        $this->force_ability_context();

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );

        $query = $this->products_query_scope_for( [ 'vendor_id' => $this->seller_id1 ] );
        $this->assertSame( 'publish', $query['post_status'] );

        wp_get_current_user()->add_cap( 'dokan_view_product_menu' );

        $query = $this->products_query_scope_for( [ 'vendor_id' => $this->seller_id1 ] );
        $this->assertArrayNotHasKey( 'post_status', $query );
    }

    /**
     * Staff hold the dashboard's product-list capability but not WooCommerce's
     * `read_private_products`, so the list is opened by the former, as the order list is (ADR-0007).
     */
    public function test_staff_product_list_reads_require_the_dashboard_view_capability() {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertFalse( $this->sut->scope_product_permissions( false, 'read', 0, 'product' ) );

        wp_get_current_user()->add_cap( 'dokan_view_product_menu' );
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'read', 0, 'product' ) );

        // The capability alone does not open the list to an account outside a store.
        wp_set_current_user( $this->customer_id );
        wp_get_current_user()->add_cap( 'dokan_view_product_menu' );
        $this->assertFalse( $this->sut->scope_product_permissions( false, 'read', 0, 'product' ) );
    }

    public function test_staff_list_their_vendors_products_through_the_real_ability() {
        if ( ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( 'woocommerce/products-query' ) ) {
            $this->markTestSkipped( 'WooCommerce has no products-query ability here.' );
        }

        $published   = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();
        $draft       = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();
        $other_draft = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();
        foreach ( [ $draft, $other_draft ] as $product_id ) {
            wp_update_post(
                [
                    'ID'          => $product_id,
                    'post_status' => 'draft',
                ]
            );
        }

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        ( new \WP_User( $staff_id ) )->add_cap( 'dokan_view_product_menu' );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $ability = wp_get_ability( 'woocommerce/products-query' );
        $own     = $ability->execute(
            [
                'vendor_id' => $this->seller_id1,
                'per_page'  => 100,
            ]
        );
        $listed  = $ability->execute( [ 'per_page' => 100 ] );

        $this->assertIsArray( $own );
        $this->assertIsArray( $listed );

        $own_ids    = wp_list_pluck( $own['products'], 'id' );
        $listed_ids = wp_list_pluck( $listed['products'], 'id' );

        // Their own store with its drafts; everyone else's products only once published.
        $this->assertContains( $published, $own_ids );
        $this->assertContains( $draft, $own_ids );
        $this->assertContains( $published, $listed_ids );
        $this->assertNotContains( $draft, $listed_ids );
        $this->assertNotContains( $other_draft, $listed_ids );
    }

    /**
     * A create names no record, so the gate decides it on the Dokan capability alone. Left to
     * native capabilities the parity break of ADR-0007 recurs on creation: staff lack
     * `publish_products`, so WC abilities would refuse a create Dokan's own REST API permits.
     */
    public function test_staff_may_create_with_the_capability_despite_native_caps() {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        ( new \WP_User( $staff_id ) )->add_cap( 'dokan_add_product' );

        $this->force_ability_context();
        wp_set_current_user( $staff_id );

        // Native capabilities refuse product creation for staff.
        $this->assertFalse( current_user_can( 'publish_products' ) );

        // The gate grants it, matching the vendor dashboard.
        $this->assertTrue( $this->sut->scope_product_permissions( false, 'create', 0, 'product' ) );
    }

    public function test_staff_without_the_capability_may_not_create() {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );

        $this->force_ability_context();

        $this->assertFalse( current_user_can( 'dokan_add_product' ) );
        $this->assertFalse( $this->sut->scope_product_permissions( true, 'create', 0, 'product' ) );
    }

    /**
     * An ID-carrying batch write must not slip past the capability requirement — `batch` maps
     * to the edit capability rather than falling through to an empty (always-granted) one.
     */
    public function test_batch_writes_require_the_edit_capability() {
        $own_product = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertFalse( $this->sut->scope_product_permissions( true, 'batch', $own_product, 'product' ) );

        // On the live object: wp_set_current_user() short-circuits for an unchanged ID, so a
        // detached WP_User's add_cap() would leave the current user's capability set stale.
        wp_get_current_user()->add_cap( 'dokan_edit_product' );

        $this->assertTrue( $this->sut->scope_product_permissions( false, 'batch', $own_product, 'product' ) );
    }

    public function test_store_admin_writes_are_left_unscoped() {
        $other_product = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();

        $this->force_ability_context();
        wp_set_current_user( $this->admin_id );

        $this->assertTrue( $this->sut->scope_product_permissions( true, 'edit', $other_product, 'product' ) );
    }

    public function test_write_capability_requirement_is_filterable() {
        $own_product = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        wp_set_current_user( $staff_id );
        $this->force_ability_context();

        $this->assertFalse( $this->sut->scope_product_permissions( true, 'edit', $own_product, 'product' ) );

        $drop = static function ( $capability, $object_type ) {
            return 'product' === $object_type ? '' : $capability;
        };

        add_filter( 'dokan_ability_write_capability', $drop, 10, 2 );
        $permitted = $this->sut->scope_product_permissions( true, 'edit', $own_product, 'product' );
        remove_filter( 'dokan_ability_write_capability', $drop, 10 );

        $this->assertTrue( $permitted );
    }

    public function test_write_context_native_caps_allow_own_product() {
        $own_product = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();

        wp_set_current_user( $this->seller_id1 );

        $this->assertTrue( current_user_can( 'edit_post', $own_product ) );
        $this->assertTrue( current_user_can( 'delete_post', $own_product ) );
    }

    public function test_admin_who_is_vendor_creates_for_own_store_without_vendor_id() {
        update_user_meta( $this->admin_id, 'dokan_enable_selling', 'yes' );

        $this->force_ability_context();
        $this->sut->register_hooks();
        wp_set_current_user( $this->admin_id );

        $result = call_user_func( $this->wrapped_create_callback(), [ 'name' => 'X' ] );

        $this->assertSame( $this->admin_id, (int) get_post_field( 'post_author', $result['id'] ) );
    }

    /**
     * Wrap a product-delete callback that records the input it received.
     *
     * @param array|null $seen Filled with the input the callback received.
     *
     * @return callable
     */
    private function wrapped_delete_callback( ?array &$seen ): callable {
        $args = $this->sut->extend_product_abilities(
            [
                'execute_callback' => static function ( $input ) use ( &$seen ) {
                    $seen = (array) $input;

                    return [ 'deleted' => true ];
                },
            ],
            'woocommerce/product-delete'
        );

        return $args['execute_callback'];
    }

    public function test_a_vendor_hears_why_a_product_ability_was_refused() {
        $this->force_ability_context();
        $scope = new ProductAbilityScope();

        wp_set_current_user( $this->seller_id1 );
        $refused = $scope->explain_vendor_denial( false, 'woocommerce/product-update' );

        $this->assertInstanceOf( \WP_Error::class, $refused );
        $this->assertSame( 'dokan_product_not_in_store', $refused->get_error_code() );

        // Granted results, other abilities and store admins pass through untouched.
        $this->assertTrue( $scope->explain_vendor_denial( true, 'woocommerce/product-update' ) );
        $this->assertFalse( $scope->explain_vendor_denial( false, 'woocommerce/customers-query' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertFalse( $scope->explain_vendor_denial( false, 'woocommerce/product-update' ) );
    }

    public function test_vendors_delete_to_the_trash_only() {
        $this->force_ability_context();
        $seen  = null;
        $input = [
            'id'    => 1,
            'force' => true,
        ];

        wp_set_current_user( $this->seller_id1 );
        call_user_func( $this->wrapped_delete_callback( $seen ), $input );
        $this->assertFalse( $seen['force'] );

        wp_set_current_user( $this->admin_id );
        call_user_func( $this->wrapped_delete_callback( $seen ), $input );
        $this->assertTrue( $seen['force'] );
    }

    public function test_a_vendor_delete_goes_to_the_trash_through_the_real_ability() {
        if ( ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( 'woocommerce/product-delete' ) ) {
            $this->markTestSkipped( 'WooCommerce has no product-delete ability here.' );
        }

        $own   = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();
        $other = $this->factory()->product->set_seller_id( $this->seller_id1 )->create();
        $input = [
            'id'    => $own,
            'force' => true,
        ];

        ( new \WP_User( $this->seller_id1 ) )->add_cap( 'dokan_delete_product' );
        $this->force_ability_context();
        wp_set_current_user( $this->seller_id1 );
        wp_get_ability( 'woocommerce/product-delete' )->execute( $input );

        // In the trash, where it can be restored.
        $this->assertSame( 'trash', get_post_status( $own ) );

        // A Store Admin keeps the permanent delete.
        wp_set_current_user( $this->admin_id );
        $input['id'] = $other;
        wp_get_ability( 'woocommerce/product-delete' )->execute( $input );
        $this->assertNull( get_post( $other ) );
    }

    public function test_a_delete_that_cannot_be_wrapped_is_reset_or_refused_below_store_admin() {
        $input = [
            'id'    => 1,
            'force' => true,
        ];

        // WooCommerce 11.4 registers the ability without an execute callback. WordPress before 7.1 has no input filter.
        $without_input_filter = new class() extends ProductAbilityScope {
            protected function resets_delete_input(): bool {
                return false;
            }
        };
        $args                 = $without_input_filter->extend_product_abilities( [ 'permission_callback' => '__return_true' ], 'woocommerce/product-delete' );

        wp_set_current_user( $this->seller_id1 );

        // WordPress 7.1 resets `force` on the input filter, whatever shape the input has.
        $this->assertFalse( $this->sut->send_vendor_delete_to_trash( $input, 'woocommerce/product-delete' )['force'] );
        $this->assertFalse( $this->sut->send_vendor_delete_to_trash( (object) $input, 'woocommerce/product-delete' )['force'] );
        $this->assertTrue( $this->sut->send_vendor_delete_to_trash( $input, 'woocommerce/product-update' )['force'] );

        // Without that filter a permanent delete is refused, and a move to the trash is not.
        $this->assertSame( 'dokan_product_delete_trash_only', call_user_func( $args['permission_callback'], $input )->get_error_code() );
        $this->assertTrue( call_user_func( $args['permission_callback'], [ 'id' => 1 ] ) );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->send_vendor_delete_to_trash( $input, 'woocommerce/product-delete' )['force'] );
        $this->assertTrue( call_user_func( $args['permission_callback'], $input ) );
    }

    public function test_a_product_list_that_cannot_be_wrapped_stays_with_the_store_admin() {
        $unwrapped = $this->sut->extend_product_abilities( [ 'permission_callback' => '__return_true' ], 'woocommerce/products-query' );
        $wrapped   = $this->sut->extend_product_abilities(
            [
                'permission_callback' => '__return_true',
                'execute_callback'    => '__return_empty_array',
            ],
            'woocommerce/products-query'
        );

        // Without an execute callback the vendor filter and the published-only guard cannot be applied.
        foreach ( [ $this->seller_id1, $this->create_vendor_staff( $this->seller_id1 ) ] as $user_id ) {
            wp_set_current_user( $user_id );

            $refused = call_user_func( $unwrapped['permission_callback'], [] );
            $this->assertInstanceOf( \WP_Error::class, $refused );
            $this->assertSame( 'dokan_product_list_store_admin_only', $refused->get_error_code() );
        }

        // The wrapped list scopes its rows, so a vendor keeps it.
        wp_set_current_user( $this->seller_id1 );
        $this->assertTrue( call_user_func( $wrapped['permission_callback'], [] ) );

        // A Store Admin, and a caller who is no vendor, keeps WooCommerce's answer.
        foreach ( [ $this->admin_id, $this->customer_id ] as $user_id ) {
            wp_set_current_user( $user_id );
            $this->assertTrue( call_user_func( $unwrapped['permission_callback'], [] ) );
        }
    }

    public function test_product_review_abilities_stay_with_the_store_admin() {
        // The Abilities REST API checks permission before an Ability Context starts: the rule holds there too.
        wp_set_current_user( $this->seller_id1 );
        $this->assertSame( 'dokan_product_review_store_admin_only', $this->sut->keep_product_reviews_to_store_admin( true, 'woocommerce/product-review-update' )->get_error_code() );

        $this->force_ability_context();

        // WooCommerce 11.4's three, and one it has not added yet.
        foreach ( [ 'woocommerce/product-reviews-query', 'woocommerce/product-review-update', 'woocommerce/product-review-reply', 'woocommerce/product-review-added-later' ] as $ability ) {
            $refused = $this->sut->keep_product_reviews_to_store_admin( true, $ability );
            $this->assertInstanceOf( \WP_Error::class, $refused, $ability );
            $this->assertSame( 'dokan_product_review_store_admin_only', $refused->get_error_code(), $ability );
        }

        // The product abilities, an explained refusal and the Store Admin pass through.
        $this->assertTrue( $this->sut->keep_product_reviews_to_store_admin( true, 'woocommerce/products-query' ) );
        $this->assertTrue( $this->sut->keep_product_reviews_to_store_admin( true, 'woocommerce/product-update' ) );

        $explained = new \WP_Error( 'elsewhere' );
        $this->assertSame( $explained, $this->sut->keep_product_reviews_to_store_admin( $explained, 'woocommerce/product-review-update' ) );

        wp_set_current_user( $this->admin_id );
        $this->assertTrue( $this->sut->keep_product_reviews_to_store_admin( true, 'woocommerce/product-review-update' ) );

        // A caller who is no vendor keeps WooCommerce's answer.
        wp_set_current_user( $this->customer_id );
        $this->assertFalse( $this->sut->keep_product_reviews_to_store_admin( false, 'woocommerce/product-review-update' ) );

        // The rule also runs inside the wrapped permission callback.
        $args = $this->sut->extend_product_abilities( [ 'permission_callback' => '__return_true' ], 'woocommerce/product-review-update' );
        wp_set_current_user( $this->seller_id1 );
        $this->assertSame( 'dokan_product_review_store_admin_only', call_user_func( $args['permission_callback'], [] )->get_error_code() );
    }

    public function test_a_vendor_cannot_moderate_or_read_reviews_through_the_real_abilities() {
        if ( ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( 'woocommerce/product-review-update' ) || ! wp_get_ability( 'woocommerce/product-reviews-query' ) ) {
            $this->markTestSkipped( 'WooCommerce 11.4 adds the product review abilities.' );
        }

        $other_product = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();
        $review_id     = wp_insert_comment(
            [
                'comment_post_ID'      => $other_product,
                'comment_type'         => 'review',
                'comment_content'      => 'Works well.',
                'comment_author'       => 'Buyer',
                'comment_author_email' => 'buyer@example.test',
                'comment_approved'     => 1,
            ]
        );

        wp_set_current_user( $this->seller_id1 );

        // WordPress reports a refusal that carries a reason as incorrect usage.
        $this->setExpectedIncorrectUsage( 'WP_Ability::execute' );

        // First as the Abilities REST API runs it, before an Ability Context starts; then inside one, as over MCP.
        foreach ( [ false, true ] as $in_ability_context ) {
            if ( $in_ability_context ) {
                $this->force_ability_context();
            }

            $held = wp_get_ability( 'woocommerce/product-review-update' )->execute(
                [
                    'id'     => $review_id,
                    'status' => 'hold',
                ]
            );

            $this->assertWPError( $held );
            $this->assertSame( '1', get_comment( $review_id )->comment_approved );
            $this->assertWPError( wp_get_ability( 'woocommerce/product-reviews-query' )->execute( [] ) );
        }
    }
}

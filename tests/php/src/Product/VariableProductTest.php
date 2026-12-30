<?php

namespace WeDevs\Dokan\Test\Product;

use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WeDevs\Dokan\Product\VariableProduct\Ajax;
use WeDevs\Dokan\Product\VariableProduct\Hooks;
use WeDevs\Dokan\Product\VariableProduct\VariationSaver;
use WeDevs\Dokan\ProductEditor\Elements;
use WeDevs\Dokan\ProductEditor\VariationPayloadResolver;
use WeDevs\Dokan\Test\DokanTestCase;
use WPDieException;
use WeDevs\Dokan\Utilities\ProductUtil;

/**
 * Variable products on the Vendor Dashboard, moved from Dokan Pro (getdokan/dokan-pro#6497).
 *
 * @since DOKAN_SINCE
 *
 * @group dokan-variable-product
 */
class VariableProductTest extends DokanTestCase {

    /**
     * REST namespace of the variation routes the React editor calls.
     *
     * @var string
     */
    protected $namespace = 'dokan/v2';

    /**
     * Variable product of seller 1.
     *
     * @var int
     */
    protected int $product_id;

    /**
     * Variation of that product.
     *
     * @var int
     */
    protected int $variation_id;

    public function set_up() {
        parent::set_up();

        $this->product_id   = $this->create_variable_product( $this->seller_id1 );
        $this->variation_id = $this->create_variation( $this->product_id, '10' );
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];

        parent::tear_down();
    }

    public function test_lite_handles_variable_products_unless_an_older_pro_does() {
        $this->assertTrue( ProductUtil::is_variable_product_handled_by_free() );
        $this->assertArrayHasKey( 'variable', apply_filters( 'dokan_product_types', [ 'simple' => 'Simple' ] ) );

        // A Dokan Pro that still ships the feature is active and says nothing: Lite stands down and registers nothing.
        add_filter( 'dokan_is_pro_exists', '__return_true' );

        $this->assertFalse( ProductUtil::is_variable_product_handled_by_free() );

        $hooks = new Hooks();
        $hooks->register_feature_hooks();
        $this->assertFalse( has_filter( 'dokan_product_types', [ $hooks, 'add_variable_product_type' ] ) );

        // A Dokan Pro that relies on Lite's copy hands the feature over.
        add_filter( 'dokan_is_variable_product_handled_by_free', '__return_true' );

        $this->assertTrue( ProductUtil::is_variable_product_handled_by_free() );

        remove_filter( 'dokan_is_variable_product_handled_by_free', '__return_true' );
        remove_filter( 'dokan_is_pro_exists', '__return_true' );
    }

    public function test_a_product_switched_to_variable_is_loaded_as_a_variable_product() {
        $product_id = ( new \WC_Product_Simple() )->save();

        // WooCommerce remembers the type it loaded the product as.
        $this->assertSame( 'simple', wc_get_product( $product_id )->get_type() );

        Hooks::set_product_type( $product_id, 'variable' );

        $this->assertInstanceOf( WC_Product_Variable::class, wc_get_product( $product_id ) );
    }

    public function test_a_vendor_manages_the_variations_of_their_own_product_only() {
        wp_set_current_user( $this->seller_id1 );

        $this->assertSame( 200, $this->get_request( "/products/{$this->product_id}/variations" )->get_status() );

        $response = $this->put_request( "/products/{$this->product_id}/variations/{$this->variation_id}", [ 'regular_price' => '12' ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '12', wc_get_product( $this->variation_id )->get_regular_price() );

        wp_set_current_user( $this->seller_id2 );

        $own_product_id = $this->create_variable_product( $this->seller_id2 );

        $this->assertSame( 403, $this->get_request( "/products/{$this->product_id}/variations" )->get_status() );
        $this->assertSame( 403, $this->put_request( "/products/{$this->product_id}/variations/{$this->variation_id}", [ 'regular_price' => '0.01' ] )->get_status() );

        // Another vendor's variation is not reachable through a product of one's own either.
        $this->assertSame( 404, $this->put_request( "/products/{$own_product_id}/variations/{$this->variation_id}", [ 'regular_price' => '0.01' ] )->get_status() );
        $this->assertSame(
            404,
            $this->post_request(
                "/products/{$own_product_id}/variations/batch",
                [
                    'update' => [
                        [
                            'id'            => $this->variation_id,
                            'regular_price' => '0.01',
                        ],
                    ],
                ]
            )->get_status()
        );

        $variation = wc_get_product( $this->variation_id );

        $this->assertSame( '12', $variation->get_regular_price() );
        $this->assertSame( $this->product_id, $variation->get_parent_id() );
    }

    public function test_create_variations_from_all_attributes_accepts_the_delete_flag() {
        wp_set_current_user( $this->seller_id1 );

        // The React editor sends the flag with every "Create variations from all attributes".
        $response = $this->post_request( "/products/{$this->product_id}/variations/generate", [ 'delete' => true ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertCount( 2, wc_get_product( $this->product_id )->get_children() );
    }

    public function test_variations_created_from_all_attributes_take_no_values_from_the_request() {
        wp_set_current_user( $this->seller_id1 );

        $this->post_request(
            "/products/{$this->product_id}/variations/generate",
            [
                'default_values' => [ 'regular_price' => '5' ],
                'meta_data'      => [
                    [
                        'key'   => 'note',
                        'value' => 'x',
                    ],
                ],
            ]
        );

        $created = wc_get_product( max( wc_get_product( $this->product_id )->get_children() ) );

        $this->assertSame( '', $created->get_regular_price() );
        $this->assertSame( '', $created->get_meta( 'note' ) );
    }

    public function test_a_vendor_reaches_only_their_own_products_through_woocommerce_routes() {
        wp_set_current_user( $this->seller_id2 );

        $own_product_id = $this->create_variable_product( $this->seller_id2 );
        $requests       = [
            [ 'POST', "/wc/v3/products/{$this->product_id}/variations", [ 'regular_price' => '1' ] ],
            [ 'POST', "/wc/v3/products/{$own_product_id}/variations", [ 'product_id' => $this->product_id ] ],
            [ 'PUT', "/wc/v3/products/{$this->product_id}/variations/{$this->variation_id}", [ 'regular_price' => '1' ] ],
            [ 'PUT', "/wc/v3/products/{$own_product_id}/variations/{$this->variation_id}", [ 'regular_price' => '1' ] ],
            [ 'DELETE', "/wc/v3/products/{$this->product_id}/variations/{$this->variation_id}", [] ],
            [ 'POST', "/wc/v3/products/{$this->product_id}/variations/generate", [] ],
            [ 'POST', "/wc/v3/products/{$this->product_id}/duplicate", [] ],
            // WordPress matches a route in any letter case.
            [ 'POST', "/WC/V3/products/{$this->product_id}/variations", [ 'regular_price' => '1' ] ],
            [ 'POST', "/wc/v3/products/{$this->product_id}/DUPLICATE", [] ],
        ];

        foreach ( $requests as [ $method, $route, $body ] ) {
            $request = new \WP_REST_Request( $method, $route );
            $request->set_header( 'content-type', 'application/json' );
            $request->set_body( wp_json_encode( $body ) );

            $this->assertSame( 403, $this->server->dispatch( $request )->get_status(), "$method $route" );
        }

        $this->assertSame( [ $this->variation_id ], wc_get_product( $this->product_id )->get_children() );
        $this->assertSame( '10', wc_get_product( $this->variation_id )->get_regular_price() );

        // Their own product stays open to them, and its new variations take no values from the request.
        $request = new \WP_REST_Request( 'POST', "/wc/v3/products/{$own_product_id}/variations/GENERATE" );
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( [ 'default_values' => [ 'regular_price' => '5' ] ] ) );

        $this->assertSame( 200, $this->server->dispatch( $request )->get_status() );
        $this->assertSame( '', wc_get_product( max( wc_get_product( $own_product_id )->get_children() ) )->get_regular_price() );
    }

    public function test_a_batch_item_stays_inside_the_product_of_the_route() {
        wp_set_current_user( $this->seller_id2 );

        $own_product_id   = $this->create_variable_product( $this->seller_id2 );
        $own_variation_id = $this->create_variation( $own_product_id, '5' );

        $response = $this->post_request(
            "/products/{$own_product_id}/variations/batch",
            [
                'create' => [
                    [
                        'product_id'    => $this->product_id,
                        'regular_price' => '0.01',
                    ],
                ],
                'update' => [
                    [
                        'id'         => $own_variation_id,
                        'product_id' => $this->product_id,
                    ],
                ],
            ]
        );

        $this->assertSame( 404, $response->get_status() );

        // Naming the own product in the body does not open another product's route either.
        $response = $this->post_request(
            "/products/{$this->product_id}/variations",
            [
                'product_id'    => $own_product_id,
                'regular_price' => '0.01',
            ]
        );

        $this->assertSame( 404, $response->get_status() );
        $this->assertSame( [ $this->variation_id ], wc_get_product( $this->product_id )->get_children() );
        $this->assertSame( $own_product_id, wc_get_product( $own_variation_id )->get_parent_id() );
    }

    public function test_the_public_api_keeps_a_variation_in_its_product_and_its_meta_plain() {
        $this->namespace = 'dokan/v1';

        // The route's schema types a meta value as "mixed", which WordPress reports; unrelated to this test.
        $this->setExpectedIncorrectUsage( 'rest_validate_value_from_schema' );
        $this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

        $other_product_id = $this->create_variable_product( $this->seller_id2 );

        // A Store Admin manages any product, and still reaches a variation through its own product only.
        wp_set_current_user( $this->admin_id );

        $this->assertSame( 404, $this->put_request( "/products/{$other_product_id}/variations/{$this->variation_id}", [ 'regular_price' => '12' ] )->get_status() );
        $this->assertSame( $this->product_id, wc_get_product( $this->variation_id )->get_parent_id() );

        $response = $this->put_request(
            "/products/{$this->product_id}/variations/{$this->variation_id}",
            [
                'meta_data' => [
                    [
                        'key'   => '_plain_note',
                        'value' => 'kept',
                    ],
                    [
                        'key'   => '_object_note',
                        'value' => 'O:8:"stdClass":0:{}',
                    ],
                ],
            ]
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'kept', get_post_meta( $this->variation_id, '_plain_note', true ) );
        $this->assertSame( '', get_post_meta( $this->variation_id, '_object_note', true ) );

        // Batch edits need the same capability as single ones.
        wp_set_current_user( $this->seller_id1 );
        add_filter( 'user_has_cap', fn( $caps ) => array_merge( $caps, [ 'dokan_edit_product' => false ] ) );

        $response = $this->post_request(
            "/products/{$this->product_id}/variations/batch",
            [
                'update' => [
                    [
                        'id'            => $this->variation_id,
                        'regular_price' => '99',
                    ],
                ],
            ]
        );

        $this->assertSame( 403, $response->get_status() );
        $this->assertNotSame( '99', wc_get_product( $this->variation_id )->get_regular_price() );
    }

    public function test_the_product_form_saves_its_own_variation_rows_and_keeps_the_fields_it_does_not_show() {
        $variation = wc_get_product( $this->variation_id );
        $variation->set_weight( '7.5' );
        $variation->set_tax_class( 'reduced-rate' );
        $variation->save();

        $foreign_variation_id = $this->create_variation( $this->create_variable_product( $this->seller_id2 ), '40' );

        $_POST = [
            'variable_post_id'       => [ $this->variation_id, $foreign_variation_id ],
            'variable_enabled'       => [ 'on', 'on' ],
            'variation_menu_order'   => [ 0, 1 ],
            'variable_regular_price' => [ '15', '0.01' ],
            'attribute_size'         => [ 'Small', 'Small' ],
        ];

        wp_set_current_user( $this->seller_id1 );
        VariationSaver::save_from_product_form( $this->product_id );

        $variation = wc_get_product( $this->variation_id );

        $this->assertSame( '15', $variation->get_regular_price() );
        $this->assertSame( '7.5', $variation->get_weight( 'edit' ) );
        $this->assertSame( 'reduced-rate', $variation->get_tax_class( 'edit' ) );
        $this->assertSame( '40', wc_get_product( $foreign_variation_id )->get_regular_price() );
    }

    public function test_a_v1_request_names_only_the_product_of_its_route() {
        $this->namespace = 'dokan/v1';

        // The create route's schema types manage_stock as "mixed", which WordPress reports; unrelated to this test.
        $this->setExpectedIncorrectUsage( 'rest_validate_value_from_schema' );
        $this->setExpectedIncorrectUsage( 'rest_sanitize_value_from_schema' );

        wp_set_current_user( $this->seller_id2 );

        $own_product_id = $this->create_variable_product( $this->seller_id2 );

        // The own product in the body does not open another vendor's route, whose product the batch writes to.
        $response = $this->post_request(
            "/products/{$this->product_id}/variations/batch",
            [
                'product_id'        => $own_product_id,
                'defaultAttributes' => [ 'size' => 'Large' ],
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertEmpty( get_post_meta( $this->product_id, '_default_attributes', true ) );

        // Nor does another vendor's product in the body ride on a route of one's own.
        $response = $this->post_request(
            "/products/{$own_product_id}/variations",
            [
                'product_id'    => $this->product_id,
                'regular_price' => '0.01',
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( [ $this->variation_id ], wc_get_product( $this->product_id )->get_children() );
    }

    /**
     * AJAX actions of the product form, with the nonce and product field each reads.
     *
     * @return array
     */
    public function ajax_action_provider(): array {
        return [
            'save attributes' => [ 'save_attributes', 'dokan_reviews', '_wpnonce', 'post_id' ],
            'load variations' => [ 'load_variations', 'load-variations', 'security', 'product_id' ],
            'add variation'   => [ 'add_variation', 'add-variation', 'security', 'post_id' ],
            'link variations' => [ 'link_all_variations', 'link-variations', 'security', 'post_id' ],
            'save variations' => [ 'save_variations', 'save-variations', 'security', 'product_id' ],
            'bulk edit'       => [ 'bulk_edit_variations', 'bulk-edit-variations', 'security', 'product_id' ],
            'remove'          => [ 'remove_variations', 'delete-variations', 'security', 'variation_ids' ],
        ];
    }

    /**
     * @dataProvider ajax_action_provider
     */
    public function test_a_vendor_cannot_change_another_vendors_product_through_the_product_form( string $method, string $nonce_action, string $nonce_key, string $id_key ) {
        wp_set_current_user( $this->seller_id2 );

        $result = $this->call_ajax(
            $method,
            [
                $nonce_key            => wp_create_nonce( $nonce_action ),
                $id_key               => 'variation_ids' === $id_key ? [ $this->variation_id ] : $this->product_id,
                'variable_post_id'    => [ $this->variation_id ],
                'bulk_action'         => 'variable_regular_price',
                'data'                => 'save_attributes' === $method ? 'attribute_names[0]=Colour&attribute_values[0][]=Red' : [ 'value' => '0.01' ],
                'variable_regular_price' => [ '0.01' ],
            ]
        );

        // Removing skips a variation that is not the vendor's; every other action is refused.
        $this->assertSame( 'remove_variations' === $method ? '' : '-1', $result );

        $product = wc_get_product( $this->product_id );

        $this->assertSame( [ $this->variation_id ], $product->get_children() );
        $this->assertArrayHasKey( 'size', $product->get_attributes() );
        $this->assertSame( '10', wc_get_product( $this->variation_id )->get_regular_price() );
    }

    public function test_saving_attributes_takes_attribute_taxonomies_only() {
        wc_create_attribute( [ 'name' => 'Colour' ] );
        register_taxonomy( 'pa_colour', 'product' );
        wp_insert_term( 'Red', 'pa_colour' );

        // A non-Latin value has a percent-encoded slug.
        $blue = get_term( wp_insert_term( 'Синий', 'pa_colour' )['term_id'] );

        wp_set_current_user( $this->seller_id1 );

        $this->call_ajax(
            'save_attributes',
            [
                '_wpnonce' => wp_create_nonce( 'dokan_reviews' ),
                'post_id'  => $this->product_id,
                'data'     => http_build_query(
                    [
                        'attribute_names'       => [ 'pa_colour', 'product_cat' ],
                        'attribute_is_taxonomy' => [ 1, 1 ],
                        'attribute_values'      => [ [ 'red', $blue->slug, 'vendor-made-value' ], [ 'vendor-made-category' ] ],
                    ]
                ),
            ]
        );

        $this->assertSame( [ 'pa_colour' ], array_keys( get_post_meta( $this->product_id, '_product_attributes', true ) ) );
        $this->assertEqualsCanonicalizing( [ 'Red', 'Синий' ], wp_get_post_terms( $this->product_id, 'pa_colour', [ 'fields' => 'names' ] ) );
        $this->assertEmpty( term_exists( 'vendor-made-category', 'product_cat' ) );

        // Without "Add New Attribute Values" a vendor picks from the values the attribute has.
        $this->assertEmpty( term_exists( 'vendor-made-value', 'pa_colour' ) );

        // An attribute the vendor removes gives its values back.
        $this->call_ajax(
            'save_attributes',
            [
                '_wpnonce' => wp_create_nonce( 'dokan_reviews' ),
                'post_id'  => $this->product_id,
                'data'     => '',
            ]
        );

        $this->assertSame( [], wp_get_post_terms( $this->product_id, 'pa_colour', [ 'fields' => 'slugs' ] ) );

        unregister_taxonomy( 'pa_colour' );
    }

    /**
     * Saving one row after "create variations from all attributes" must not move it to the top.
     */
    public function test_variations_created_from_all_attributes_are_numbered() {
        wp_set_current_user( $this->seller_id1 );

        $this->call_ajax(
            'link_all_variations',
            [
                'security' => wp_create_nonce( 'link-variations' ),
                'post_id'  => $this->product_id,
            ]
        );

        $order = array_map(
            static fn( $variation_id ) => (int) get_post_field( 'menu_order', $variation_id ),
            wc_get_product( $this->product_id )->get_children()
        );

        $this->assertSame( [ 1, 2 ], $order );
    }

    public function test_a_bulk_price_change_leaves_a_variation_without_that_price_alone() {
        $bulk_set_price = new \ReflectionMethod( Ajax::class, 'bulk_set_price' );
        $bulk_set_price->setAccessible( true );

        $bulk_set_price->invoke( new Ajax(), 'variable_sale_price_increase', $this->variation_id, [ 'value' => '10%' ] );
        $bulk_set_price->invoke( new Ajax(), 'variable_regular_price_increase', $this->variation_id, [ 'value' => '10%' ] );

        $variation = wc_get_product( $this->variation_id );

        $this->assertSame( '', $variation->get_sale_price( 'edit' ) );
        $this->assertSame( '11', $variation->get_regular_price( 'edit' ) );
    }

    public function test_a_cancelled_bulk_prompt_keeps_the_download_limit() {
        update_post_meta( $this->variation_id, '_download_limit', '3' );

        $run_bulk_action = new \ReflectionMethod( Ajax::class, 'run_bulk_action' );
        $run_bulk_action->setAccessible( true );
        $run_bulk_action->invoke( new Ajax(), 'variable_download_limit', [ $this->variation_id ], [] );

        $this->assertSame( '3', get_post_meta( $this->variation_id, '_download_limit', true ) );
    }

    public function test_a_variation_save_keeps_the_cost_the_form_does_not_show() {
        update_option( 'woocommerce_feature_cost_of_goods_sold_enabled', 'yes' );

        $variation = wc_get_product( $this->variation_id );
        $variation->set_cogs_value( 4.5 );
        $variation->save();

        $_POST = [ 'variable_post_id' => [ $this->variation_id ] ];
        VariationSaver::keep_fields_missing_from_request();
        $posted = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test fills it.

        $this->assertSame( '4.5', $posted['variable_cost_value'][0] );

        // Without the feature WooCommerce leaves the cost alone, and its getter warns.
        update_option( 'woocommerce_feature_cost_of_goods_sold_enabled', 'no' );

        $_POST = [ 'variable_post_id' => [ $this->variation_id ] ];
        VariationSaver::keep_fields_missing_from_request();
        $posted = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test fills it.

        $this->assertArrayNotHasKey( 'variable_cost_value', $posted );
    }

    public function test_a_batch_list_is_taken_from_the_body_only() {
        wp_set_current_user( $this->seller_id2 );

        $own_product_id = $this->create_variable_product( $this->seller_id2 );

        // WooCommerce reads a list in the query string after the body's, so it must not carry one past the check.
        $request = new \WP_REST_Request( 'POST', "/dokan/v2/products/{$own_product_id}/variations/batch" );
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body(
            wp_json_encode(
                [
                    'create' => [],
                    'update' => [],
                ]
            )
        );
        $request->set_query_params(
            [
                'create' => [
                    [
                        'product_id'    => $this->product_id,
                        'regular_price' => '0.01',
                    ],
                ],
                'update' => [
                    [
                        'id'            => $this->variation_id,
                        'product_id'    => $this->product_id,
                        'regular_price' => '0.01',
                    ],
                ],
            ]
        );

        $this->assertSame( 404, $this->server->dispatch( $request )->get_status() );
        $this->assertSame( [ $this->variation_id ], wc_get_product( $this->product_id )->get_children() );
        $this->assertSame( '10', wc_get_product( $this->variation_id )->get_regular_price() );
    }

    public function test_reordering_a_page_of_variations_keeps_the_rest_in_place() {
        $second_id = $this->create_variation( $this->product_id, '20' );
        $third_id  = $this->create_variation( $this->product_id, '30' );

        wp_set_current_user( $this->seller_id1 );

        // The editor sends the cards of one page, numbered from the page's first position.
        $response = $this->post_request(
            "/products/{$this->product_id}/variations/batch",
            [
                'update' => [
                    [
                        'id'         => $second_id,
                        'menu_order' => 1,
                    ],
                    [
                        'id'         => $this->variation_id,
                        'menu_order' => 2,
                    ],
                ],
            ]
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [ $second_id, $this->variation_id, $third_id ], wp_list_pluck( $this->get_request( "/products/{$this->product_id}/variations" )->get_data(), 'id' ) );
    }

    public function test_vendor_staff_list_and_delete_the_variations_they_may_edit() {
        $staff = new \WP_User( $this->factory()->user->create() );
        $staff->add_cap( 'dokandar' );
        $staff->add_cap( 'dokan_edit_product' );
        $staff->add_cap( 'vendor_staff' );
        update_user_meta( $staff->ID, '_vendor_id', $this->seller_id1 );

        wp_set_current_user( $staff->ID );

        $response = $this->get_request( "/products/{$this->product_id}/variations" );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [ $this->variation_id ], wp_list_pluck( $response->get_data(), 'id' ) );
        $this->assertSame( 200, $this->delete_request( "/products/{$this->product_id}/variations/{$this->variation_id}", [ 'force' => true ] )->get_status() );
        $this->assertNull( get_post( $this->variation_id ) );

        // Another vendor's product stays closed to them.
        $other_product_id = $this->create_variable_product( $this->seller_id2 );

        $this->assertSame( 403, $this->get_request( "/products/{$other_product_id}/variations" )->get_status() );
    }

    public function test_the_public_api_lists_for_a_store_admin_and_keeps_the_vendor_as_author() {
        $this->namespace = 'dokan/v1';

        wp_update_post(
            [
                'ID'          => $this->variation_id,
                'post_author' => $this->seller_id1,
            ]
        );

        wp_set_current_user( $this->admin_id );

        // On the list route `id` names the vendor to list for.
        $response = $this->get_request( "/products/{$this->product_id}/variations", [ 'id' => $this->seller_id1 ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( [ $this->variation_id ], wp_list_pluck( $response->get_data(), 'id' ) );

        $this->assertSame( 200, $this->put_request( "/products/{$this->product_id}/variations/{$this->variation_id}", [ 'regular_price' => '12' ] )->get_status() );
        $this->assertSame( $this->seller_id1, (int) get_post_field( 'post_author', $this->variation_id ) );

        // A single variation is read through its own product only.
        $other_product_id = $this->create_variable_product( $this->seller_id2 );

        $this->assertSame( 404, $this->get_request( "/products/{$other_product_id}/variations/{$this->variation_id}" )->get_status() );
    }

    public function test_a_variation_takes_an_image_of_its_own_store_only() {
        $foreign_image_id = $this->factory()->attachment->create_object(
            [
                'file'           => 'foreign.jpg',
                'post_mime_type' => 'image/jpeg',
                'post_author'    => $this->seller_id2,
            ]
        );

        wp_set_current_user( $this->seller_id1 );

        $response = $this->put_request( "/products/{$this->product_id}/variations/{$this->variation_id}", [ 'image' => [ 'id' => $foreign_image_id ] ] );

        $this->assertSame( 403, $response->get_status() );

        // The product form keeps the image the variation has.
        $_POST = [
            'variable_post_id' => [ $this->variation_id ],
            'upload_image_id'  => [ $foreign_image_id ],
        ];
        VariationSaver::keep_fields_missing_from_request();
        $posted = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test fills it.

        $this->assertSame( 0, $posted['upload_image_id'][0] );
        $this->assertSame( 0, (int) wc_get_product( $this->variation_id )->get_image_id() );
    }

    public function test_a_variation_save_keeps_the_stock_status_the_row_left_unchanged() {
        $variation = wc_get_product( $this->variation_id );
        $variation->set_stock_status( 'outofstock' );
        $variation->save();

        // The row posts an empty value for the status it shows as selected.
        $_POST = [
            'variable_post_id'      => [ $this->variation_id ],
            'variable_stock_status' => [ '' ],
        ];
        VariationSaver::keep_fields_missing_from_request();
        $posted = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test fills it.

        $this->assertSame( 'outofstock', $posted['variable_stock_status'][0] );
    }

    public function test_a_bulk_price_change_keeps_the_sale_dates_in_the_site_timezone() {
        update_option( 'timezone_string', 'Asia/Dhaka' );

        $variation = wc_get_product( $this->variation_id );
        $variation->set_sale_price( '8' );
        $variation->set_date_on_sale_from( '2027-01-10' );
        $variation->set_date_on_sale_to( '2027-01-20' );
        $variation->save();

        $bulk_set_price = new \ReflectionMethod( Ajax::class, 'bulk_set_price' );
        $bulk_set_price->setAccessible( true );
        $bulk_set_price->invoke( new Ajax(), 'variable_regular_price_increase', $this->variation_id, [ 'value' => '1' ] );

        $variation = wc_get_product( $this->variation_id );

        $this->assertSame( '11', $variation->get_regular_price( 'edit' ) );
        $this->assertSame( '2027-01-10', $variation->get_date_on_sale_from( 'edit' )->date( 'Y-m-d' ) );
        $this->assertSame( '2027-01-20', $variation->get_date_on_sale_to( 'edit' )->date( 'Y-m-d' ) );
    }

    public function test_the_editor_disables_a_variation_as_private_and_removes_its_image() {
        $this->assertSame( 'private', VariationPayloadResolver::resolve( [ Elements::ENABLED => false ] )['status'] );
        $this->assertSame( 'publish', VariationPayloadResolver::resolve( [ Elements::ENABLED => true ] )['status'] );

        // A request that does not say keeps the status the variation has.
        $this->assertArrayNotHasKey( 'status', VariationPayloadResolver::resolve( [ Elements::REGULAR_PRICE => '5' ] ) );

        // An emptied image reaches WooCommerce as an image without an ID, which removes it.
        $this->assertSame( [], VariationPayloadResolver::resolve( [ Elements::FEATURED_IMAGE_ID => 0 ] )['image'] );
    }

    public function test_the_editor_shows_a_variation_its_own_sku_not_its_products() {
        $product = wc_get_product( $this->product_id );
        $product->set_sku( 'PARENT-SKU' );
        $product->save();

        $field = [
            'id'   => Elements::SKU,
            'type' => 'field',
        ];

        $this->assertSame( '', dokan()->product_editor->get_field_values( [ $field ], wc_get_product( $this->variation_id ) )[ Elements::SKU ] );
    }

    public function test_a_refused_variation_sku_is_reported_to_the_vendor() {
        $taken = new \WC_Product_Simple();
        $taken->set_sku( 'TAKEN-SKU' );
        $taken->save();

        wp_set_current_user( $this->seller_id1 );

        ob_start();
        $this->call_ajax(
            'save_variations',
            [
                'security'               => wp_create_nonce( 'save-variations' ),
                'product_id'             => $this->product_id,
                'product_type'           => 'variable',
                'variable_post_id'       => [ $this->variation_id ],
                'variable_enabled'       => [ 'on' ],
                'variable_regular_price' => [ '10' ],
                'variable_sku'           => [ 'TAKEN-SKU' ],
            ]
        );
        $output = ob_get_clean();

        $this->assertStringContainsString( 'id="dokan_errors"', $output );
        $this->assertSame( '', wc_get_product( $this->variation_id )->get_sku( 'edit' ) );
    }

    public function test_the_product_form_takes_attribute_taxonomies_only() {
        wp_set_current_user( $this->seller_id1 );

        dokan_process_product_meta(
            $this->product_id,
            [
                'attribute_names'       => [ 'product_cat' ],
                'attribute_is_taxonomy' => [ 1 ],
                'attribute_position'    => [ 0 ],
                'attribute_values'      => [ 'Vendor made category' ],
                '_enable_reviews'       => 'yes',
                '_stock_status'         => 'instock',
            ]
        );

        $this->assertEmpty( term_exists( 'Vendor made category', 'product_cat' ) );
    }

    /**
     * Run an AJAX handler of the product form; each one ends in wp_die().
     *
     * @param string $method Handler method.
     * @param array  $data   Posted fields.
     *
     * @return string Message the handler died with.
     */
    private function call_ajax( string $method, array $data ): string {
        $_POST    = $data;
        $_REQUEST = $data;

        try {
            ( new Ajax() )->{$method}();
        } catch ( WPDieException $e ) {
            return $e->getMessage();
        }

        return '';
    }

    /**
     * Create a variable product with a "Size" variation attribute.
     *
     * @param int $seller_id Vendor ID.
     *
     * @return int
     */
    private function create_variable_product( int $seller_id ): int {
        $attribute = new WC_Product_Attribute();
        $attribute->set_name( 'Size' );
        $attribute->set_options( [ 'Small', 'Large' ] );
        $attribute->set_visible( true );
        $attribute->set_variation( true );

        $product = new WC_Product_Variable();
        $product->set_name( 'Variable product' );
        $product->set_attributes( [ $attribute ] );

        $product_id = $product->save();

        wp_update_post(
            [
                'ID'          => $product_id,
                'post_author' => $seller_id,
            ]
        );

        return $product_id;
    }

    /**
     * Create a variation of a variable product.
     *
     * @param int    $product_id Product ID.
     * @param string $price      Regular price.
     *
     * @return int
     */
    private function create_variation( int $product_id, string $price ): int {
        $variation = new WC_Product_Variation();
        $variation->set_parent_id( $product_id );
        $variation->set_attributes( [ 'size' => 'Small' ] );
        $variation->set_regular_price( $price );

        return $variation->save();
    }
}

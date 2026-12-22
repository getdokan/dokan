<?php

namespace WeDevs\Dokan\Test\Product;

use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WeDevs\Dokan\Product\VariableProduct\Hooks;
use WeDevs\Dokan\Product\VariableProduct\VariationSaver;
use WeDevs\Dokan\Test\DokanTestCase;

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
        $_POST = [];

        parent::tear_down();
    }

    public function test_lite_handles_variable_products_unless_an_older_pro_does() {
        $this->assertTrue( dokan_is_variable_product_handled_by_lite() );
        $this->assertArrayHasKey( 'variable', apply_filters( 'dokan_product_types', [ 'simple' => 'Simple' ] ) );

        // A Dokan Pro that still ships the feature is active and says nothing: Lite stands down and registers nothing.
        add_filter( 'dokan_is_pro_exists', '__return_true' );

        $this->assertFalse( dokan_is_variable_product_handled_by_lite() );

        $hooks = new Hooks();
        $hooks->register_feature_hooks();
        $this->assertFalse( has_filter( 'dokan_product_types', [ $hooks, 'add_variable_product_type' ] ) );

        // A Dokan Pro that relies on Lite's copy hands the feature over.
        add_filter( 'dokan_is_variable_product_handled_by_lite', '__return_true' );

        $this->assertTrue( dokan_is_variable_product_handled_by_lite() );

        remove_filter( 'dokan_is_variable_product_handled_by_lite', '__return_true' );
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

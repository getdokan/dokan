<?php

namespace WeDevs\Dokan\Test\CatalogMode;

use WC_Product_Simple;
use WeDevs\Dokan\ProductEditor\Elements;
use WeDevs\Dokan\REST\ProductControllerV3;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;

/**
 * The React product editor offers and saves the same per-product catalog mode options as the legacy editor.
 *
 * @group dokan-product-editor
 * @group dokan-catalog-mode
 */
class CatalogModeProductEditorTest extends DokanTestCase {

    /**
     * REST namespace of the product editor routes.
     *
     * @var string
     */
    protected $namespace = 'dokan/v3';

    /**
     * Product owned by the acting vendor.
     *
     * @var int
     */
    protected int $product_id;

    public function set_up() {
        parent::set_up();

        // The controller hooks this once per process, so it is gone after the first test of a run.
        add_filter( 'rest_pre_dispatch', [ new ProductControllerV3(), 'resolve_product_payload_before_validation' ], 10, 3 );

        $this->set_admin_options( 'on', 'on' );
        $this->product_id = $this->factory()->product->set_seller_id( $this->seller_id1 )->create( [ 'regular_price' => '10' ] );

        wp_set_current_user( $this->seller_id1 );
    }

    /**
     * @dataProvider admin_options
     *
     * @param string   $hide_cart
     * @param string   $hide_price
     * @param string[] $expected
     *
     * @return void
     */
    public function test_editor_offers_only_what_the_admin_allows( string $hide_cart, string $hide_price, array $expected ): void {
        $this->set_admin_options( $hide_cart, $hide_price );

        $this->assertSame( $expected, array_keys( $this->get_catalog_mode_items() ) );
    }

    public function admin_options(): array {
        $section = Elements::SECTION_CATALOG_MODE;
        $cart    = Elements::CATALOG_MODE_HIDE_ADD_TO_CART;
        $price   = Elements::CATALOG_MODE_HIDE_PRICE;

        return [
            'both allowed'      => [ 'on', 'on', [ $section, $cart, $price ] ],
            'price not allowed' => [ 'on', 'off', [ $section, $cart ] ],
            'catalog mode off'  => [ 'off', 'on', [] ],
        ];
    }

    public function test_fields_are_hidden_for_auctions_and_price_follows_the_cart_option(): void {
        $items       = $this->get_catalog_mode_items();
        $not_auction = [
            'comparison' => '!=',
            'key'        => Elements::TYPE,
            'value'      => 'auction',
        ];

        $this->assertSame( [ $not_auction ], $items[ Elements::CATALOG_MODE_HIDE_ADD_TO_CART ]['dependencies'] );
        $this->assertSame(
            [
                $not_auction,
                [
                    'comparison' => '==',
                    'key'        => Elements::CATALOG_MODE_HIDE_ADD_TO_CART,
                    'value'      => true,
                ],
            ],
            $items[ Elements::CATALOG_MODE_HIDE_PRICE ]['dependencies']
        );
    }

    public function test_editor_shows_the_stored_values(): void {
        $this->store( 'on', 'off' );

        $items = $this->get_catalog_mode_items();

        $this->assertTrue( $items[ Elements::CATALOG_MODE_HIDE_ADD_TO_CART ]['value'] );
        $this->assertFalse( $items[ Elements::CATALOG_MODE_HIDE_PRICE ]['value'] );
    }

    /**
     * @dataProvider submitted_values
     *
     * @param array    $payload
     * @param string[] $expected
     *
     * @return void
     */
    public function test_update_saves_the_legacy_shape( array $payload, array $expected ): void {
        $this->save( $payload );

        $this->assertSame( $expected, $this->stored() );
    }

    public function submitted_values(): array {
        return [
            'both on'                   => [ $this->payload( true, true ), $this->data( 'on', 'on' ) ],
            'cart only'                 => [ $this->payload( true, false ), $this->data( 'on', 'off' ) ],
            'price without cart'        => [ $this->payload( false, true ), $this->data( 'off', 'off' ) ],
            'on and off as strings'     => [ $this->payload( 'on', 'off' ), $this->data( 'on', 'off' ) ],
            'only the price was sent'   => [ [ Elements::CATALOG_MODE_HIDE_PRICE => true ], $this->data( 'off', 'off' ) ],
        ];
    }

    public function test_create_saves_catalog_mode(): void {
        $image_id = $this->factory()->attachment->create(
            [
                'post_author'    => $this->seller_id1,
                'post_mime_type' => 'image/jpeg',
                'file'           => 'featured.jpg',
            ]
        );
        $response = $this->dispatch(
            'POST',
            'products',
            [
                'name'          => 'Showroom chair',
                'status'        => 'draft',
                'regular_price' => '10',
                'image_id'      => $image_id,
            ] + $this->payload( true, true )
        );

        $this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( $this->data( 'on', 'on' ), $this->stored( $response->get_data()['id'] ) );
    }

    public function test_batch_saves_each_product_on_its_own(): void {
        $other_id = $this->factory()->product->set_seller_id( $this->seller_id1 )->create( [ 'regular_price' => '10' ] );
        $this->store( 'on', 'on', $other_id );

        $response = $this->dispatch(
            'POST',
            'products/batch',
            [
                'update' => [
                    [ 'id' => $this->product_id ] + $this->payload( true, false ),
                    [
                        'id'     => $other_id,
                        'status' => 'draft',
                    ],
                ],
            ]
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $this->data( 'on', 'off' ), $this->stored() );
        $this->assertSame( $this->data( 'on', 'on' ), $this->stored( $other_id ) );
    }

    public function test_a_save_without_the_fields_keeps_the_stored_values(): void {
        $this->save( [ 'regular_price' => '12' ] );
        $this->assertSame( '', $this->stored() );

        $this->store( 'on', 'on' );
        $this->save( [ 'regular_price' => '13' ] );
        $this->assertSame( $this->data( 'on', 'on' ), $this->stored() );

        $this->save( [ Elements::CATALOG_MODE_HIDE_ADD_TO_CART => true ] );
        $this->assertSame( $this->data( 'on', 'on' ), $this->stored() );
    }

    public function test_price_option_the_admin_does_not_allow_is_ignored(): void {
        $this->set_admin_options( 'on', 'off' );

        $this->save( $this->payload( true, true ) );
        $this->assertSame( $this->data( 'on', 'off' ), $this->stored() );

        // A choice made while it was allowed comes back when the admin allows it again.
        $this->store( 'on', 'on' );
        $this->save( $this->payload( true, false ) );
        $this->assertSame( $this->data( 'on', 'on' ), $this->stored() );

        $this->save( $this->payload( false, false ) );
        $this->assertSame( $this->data( 'off', 'off' ), $this->stored() );
    }

    public function test_nothing_is_saved_while_catalog_mode_is_off(): void {
        $this->store( 'on', 'on' );
        $this->set_admin_options( 'off', 'on' );

        $this->save( $this->payload( false, false ) );

        $this->assertSame( $this->data( 'on', 'on' ), $this->stored() );
    }

    public function test_vendor_staff_neither_see_nor_change_it(): void {
        $staff = get_user_by( 'id', $this->create_vendor_staff( $this->seller_id1 ) );

        // Staff can hold the same capabilities as their vendor.
        foreach ( [ 'dokandar', 'dokan_edit_product' ] as $cap ) {
            $staff->add_cap( $cap );
        }

        $this->store( 'on', 'on' );
        wp_set_current_user( $staff->ID );

        $this->assertSame( [], $this->get_catalog_mode_items() );

        $this->save( $this->payload( false, false ) );
        $this->assertSame( $this->data( 'on', 'on' ), $this->stored() );
    }

    public function test_auction_products_are_left_alone(): void {
        $auction = new class() extends WC_Product_Simple {
            public function get_type() {
                return 'auction';
            }
        };
        $class   = get_class( $auction );

        add_filter(
            'woocommerce_product_class',
            static function () use ( $class ) {
                return $class;
            }
        );

        $this->save( $this->payload( true, true ) );

        $this->assertSame( '', $this->stored() );
    }

    /**
     * Set the Store Admin's two catalog mode options.
     *
     * @param string $hide_cart
     * @param string $hide_price
     *
     * @return void
     */
    protected function set_admin_options( string $hide_cart, string $hide_price ): void {
        $options = (array) get_option( 'dokan_selling', [] );

        $options['catalog_mode_hide_add_to_cart_button'] = $hide_cart;
        $options['catalog_mode_hide_product_price']      = $hide_price;

        update_option( 'dokan_selling', $options );
    }

    /**
     * Get the catalog mode section and fields of the editor's schema, keyed by id.
     *
     * @return array
     */
    protected function get_catalog_mode_items(): array {
        $items = array_column( dokan()->product_editor->get_schema( $this->product_id ), null, 'id' );

        return array_filter(
            $items,
            static function ( $id ) {
                return 0 === strpos( $id, Elements::SECTION_CATALOG_MODE );
            },
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * The two fields as the editor sends them.
     *
     * @param bool|string $hide_cart
     * @param bool|string $hide_price
     *
     * @return array
     */
    protected function payload( $hide_cart, $hide_price ): array {
        return [
            Elements::CATALOG_MODE_HIDE_ADD_TO_CART => $hide_cart,
            Elements::CATALOG_MODE_HIDE_PRICE       => $hide_price,
        ];
    }

    /**
     * The value every catalog mode writer stores.
     *
     * @param string $hide_cart
     * @param string $hide_price
     *
     * @return string[]
     */
    protected function data( string $hide_cart, string $hide_price ): array {
        return [
            'hide_add_to_cart_button' => $hide_cart,
            'hide_product_price'      => $hide_price,
        ];
    }

    protected function store( string $hide_cart, string $hide_price, int $product_id = 0 ): void {
        update_post_meta( $product_id ? $product_id : $this->product_id, '_dokan_catalog_mode', $this->data( $hide_cart, $hide_price ) );
    }

    /**
     * Get the stored catalog mode of a product.
     *
     * @param int $product_id
     *
     * @return array|string
     */
    protected function stored( int $product_id = 0 ) {
        return get_post_meta( $product_id ? $product_id : $this->product_id, '_dokan_catalog_mode', true );
    }

    protected function save( array $data ): void {
        $response = $this->dispatch( 'PUT', "products/{$this->product_id}", $data );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
    }

    /**
     * Send a request the way the editor does: only a JSON body goes through the payload resolver.
     *
     * @param string $method
     * @param string $route
     * @param array  $data
     *
     * @return \WP_REST_Response
     */
    protected function dispatch( string $method, string $route, array $data ) {
        $request = new WP_REST_Request( $method, $this->get_route( $route ) );
        $request->add_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( $data ) );

        return $this->server->dispatch( $request );
    }
}

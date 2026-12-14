<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\REST\ProductControllerV3;
use ReflectionMethod;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Test\REST\Fixtures\StoredThumbnailProduct;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Server-side enforcement of the required "Feature Image" form field (getdokan/dokan-pro#6528).
 *
 * @group dokan-product-controller-v3
 * @group dokan-product-editor
 *
 * @covers \WeDevs\Dokan\REST\ProductControllerV3::validate_required_featured_image
 * @covers \WeDevs\Dokan\REST\ProductControllerV3::prepare_object_for_database
 */
class ProductControllerV3RequiredFeaturedImageTest extends DokanTestCase {

    const ERROR_CODE = 'dokan_rest_product_image_required';

    /**
     * REST namespace for this controller.
     *
     * @var string
     */
    protected $namespace = 'dokan/v3';

    /**
     * Imageless product owned by the acting vendor.
     *
     * @var int
     */
    protected int $product_id;

    /**
     * Setup test environment.
     *
     * @return void
     */
    public function set_up() {
        parent::set_up();

        $controller = new ProductControllerV3();
        $controller->register_routes();

        // register_routes() arms the payload resolver only once per process, so re-add it since WordPress restores hooks between tests.
        add_filter( 'rest_pre_dispatch', [ $controller, 'resolve_product_payload_before_validation' ], 1, 3 );

        $this->product_id = $this->factory()->product
            ->set_seller_id( $this->seller_id1 )
            ->create(
                [
					'name'          => 'Imageless Product',
					'regular_price' => '10',
				]
            );

        wp_set_current_user( $this->seller_id1 );
    }

    /**
     * Override the "Feature Image" schema field, the way the Product Form Manager does.
     *
     * @param array $overrides Schema keys to merge onto the field.
     *
     * @return void
     */
    protected function override_image_field( array $overrides ): void {
        add_filter(
            'dokan_product_editor_prepared_schema',
            function ( $items ) use ( $overrides ) {
                foreach ( $items as &$item ) {
                    if ( 'image_id' === ( $item['id'] ?? '' ) ) {
                        $item = array_merge( $item, $overrides );
                    }
                }
                unset( $item );

                return $items;
            },
            99
        );
    }

    /**
     * Create an image attachment owned by the vendor.
     *
     * @return int
     */
    protected function create_image(): int {
        return $this->factory()->attachment->create(
            [
                'post_author'    => $this->seller_id1,
                'post_mime_type' => 'image/jpeg',
                'file'           => 'featured.jpg',
            ]
        );
    }

    /**
     * Dispatch a JSON request, the way the product form does.
     *
     * @param string $method HTTP method.
     * @param string $route  Route below the namespace.
     * @param array  $body   Request payload.
     *
     * @return WP_REST_Response
     */
    protected function json_request( string $method, string $route, array $body ): WP_REST_Response {
        $request = new WP_REST_Request( $method, $this->get_route( $route ) );
        $request->add_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( $body ) );

        return $this->server->dispatch( $request );
    }

    /**
     * A new product payload.
     *
     * @param array $extra Keys to add.
     *
     * @return array
     */
    protected function create_payload( array $extra = [] ): array {
        return array_merge(
            [
                'name'          => 'New Product',
                'type'          => 'simple',
                'regular_price' => '25',
            ],
            $extra
        );
    }

    /**
     * Assert a response was rejected by the featured image rule.
     *
     * @param WP_REST_Response $response Response under test.
     * @param string           $message  Failure message.
     *
     * @return void
     */
    protected function assertRejectedForMissingImage( WP_REST_Response $response, string $message ): void {
        $this->assertSame( 400, $response->get_status(), $message );
        $this->assertSame( self::ERROR_CODE, $response->as_error()->get_error_code(), $message );
    }

    /**
     * A new product without a featured image is rejected, whatever its status.
     *
     * @dataProvider create_payloads_without_image
     *
     * @param array $extra Payload keys on top of the base product.
     *
     * @return void
     */
    public function test_create_without_featured_image_is_rejected( array $extra ): void {
        $this->override_image_field( [ 'required' => true ] );

        $this->assertRejectedForMissingImage(
            $this->json_request( 'POST', '/products', $this->create_payload( $extra ) ),
            'A required featured image must block the create.'
        );
    }

    /**
     * Create payloads that carry no featured image.
     *
     * @return array<string, array{array}>
     */
    public function create_payloads_without_image(): array {
        return [
            'publish, empty image' => [
                [
					'status'   => 'publish',
					'image_id' => 0,
				],
			],
            'draft, empty image'   => [
                [
					'status'   => 'draft',
					'image_id' => 0,
				],
			],
            'no image keys'        => [ [ 'status' => 'draft' ] ],
        ];
    }

    /**
     * Gallery images do not stand in for the featured image.
     *
     * @return void
     */
    public function test_gallery_image_alone_does_not_satisfy_the_requirement(): void {
        $this->override_image_field( [ 'required' => true ] );

        $this->assertRejectedForMissingImage(
            $this->json_request(
                'POST',
                '/products',
                $this->create_payload(
                    [
						'image_id'          => 0,
						'gallery_image_ids' => [ [ 'id' => $this->create_image() ] ],
					]
                )
            ),
            'A gallery image must not satisfy the featured image rule.'
        );
    }

    /**
     * A new product with a featured image is saved.
     *
     * @return void
     */
    public function test_create_with_featured_image_is_accepted(): void {
        $this->override_image_field( [ 'required' => true ] );
        $image_id = $this->create_image();

        $response = $this->json_request( 'POST', '/products', $this->create_payload( [ 'image_id' => [ 'id' => $image_id ] ] ) );

        $this->assertSame( 201, $response->get_status() );
        $this->assertSame( $image_id, (int) wc_get_product( $response->get_data()['id'] )->get_image_id() );
    }

    /**
     * The image is read from the save, not from a getter that reads the stored thumbnail (Simple Auctions does this).
     *
     * @return void
     */
    public function test_image_is_read_from_the_save_not_the_getter(): void {
        $this->override_image_field( [ 'required' => true ] );
        $image_id = $this->create_image();
        $validate = new ReflectionMethod( ProductControllerV3::class, 'validate_required_featured_image' );
        $validate->setAccessible( true );
        $request = new WP_REST_Request( 'POST', $this->get_route( '/products' ) );
        $request->set_param( 'images', [] );

        $new_product = new StoredThumbnailProduct();
        $new_product->set_image_id( $image_id );

        $this->assertNull( $validate->invoke( new ProductControllerV3(), $request, $new_product, true ), 'A new product with an image must pass although its getter reads no stored thumbnail yet.' );

        // WooCommerce saves the thumbnail through the overridden getter, so store it directly.
        $saved = new StoredThumbnailProduct();
        $saved->set_name( 'Stored' );
        $saved->save();
        set_post_thumbnail( $saved->get_id(), $image_id );
        $saved = new StoredThumbnailProduct( $saved->get_id() );
        $saved->set_image_id( '' );

        $this->assertSame( $image_id, (int) $saved->get_image_id(), 'The fixture getter must keep reading the stored thumbnail.' );
        $this->assertWPError( $validate->invoke( new ProductControllerV3(), $request, $saved, false ), 'Clearing the image must be rejected although the getter still reads the stored thumbnail.' );
    }

    /**
     * Updates that leave the images alone keep working on an imageless product.
     *
     * @return void
     */
    public function test_update_without_image_fields_is_not_checked(): void {
        $this->override_image_field( [ 'required' => true ] );

        $response = $this->json_request( 'PUT', '/products/' . $this->product_id, [ 'name' => 'Renamed' ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'Renamed', wc_get_product( $this->product_id )->get_name() );
    }

    /**
     * A status-only batch update, like bulk publish, is not checked.
     *
     * @return void
     */
    public function test_status_only_batch_update_is_not_checked(): void {
        $this->override_image_field( [ 'required' => true ] );

        $response = $this->json_request(
            'POST',
            '/products/batch',
            [
				'update' => [
					[
						'id'     => $this->product_id,
						'status' => 'draft',
					],
				],
			]
        );

        $this->assertArrayNotHasKey( 'error', $response->get_data()['update'][0] );
    }

    /**
     * Removing the featured image from an existing product is rejected.
     *
     * @return void
     */
    public function test_update_removing_featured_image_is_rejected(): void {
        $this->override_image_field( [ 'required' => true ] );
        $image_id = $this->create_image();
        $product  = wc_get_product( $this->product_id );
        $product->set_image_id( $image_id );
        $product->save();

        $this->assertRejectedForMissingImage(
            $this->json_request( 'PUT', '/products/' . $this->product_id, [ 'image_id' => null ] ),
            'Clearing a required featured image must block the save.'
        );

        $this->assertSame( $image_id, (int) wc_get_product( $this->product_id )->get_image_id(), 'The stored image must be kept.' );
    }

    /**
     * Without the rule, or with the field hidden, a product saves without an image.
     *
     * @dataProvider field_states_without_the_rule
     *
     * @param array $overrides Schema keys for the field.
     *
     * @return void
     */
    public function test_create_without_image_is_accepted_when_rule_does_not_apply( array $overrides ): void {
        $this->override_image_field( $overrides );

        $response = $this->json_request( 'POST', '/products', $this->create_payload( [ 'image_id' => 0 ] ) );

        $this->assertSame( 201, $response->get_status() );
    }

    /**
     * Field states in which the rule does not apply.
     *
     * @return array<string, array{array}>
     */
    public function field_states_without_the_rule(): array {
        return [
            'not required'     => [ [ 'required' => false ] ],
            'required, hidden' => [
                [
					'required'   => true,
					'visibility' => false,
				],
			],
        ];
    }
}

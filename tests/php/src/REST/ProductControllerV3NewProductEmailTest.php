<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\REST\ProductControllerV3;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * A product created in the React editor sends the admin's new-product e-mail once (getdokan/dokan-pro#6554).
 *
 * @group dokan-product-controller-v3
 *
 * @covers \WeDevs\Dokan\REST\ProductControllerV3::init_form_fields
 */
class ProductControllerV3NewProductEmailTest extends DokanTestCase {

    /**
     * IDs of the WooCommerce e-mails sent during the test.
     *
     * @var string[]
     */
    protected $sent = [];

    /**
     * Setup test environment.
     *
     * @return void
     */
    public function set_up() {
        parent::set_up();

        ( new ProductControllerV3() )->register_routes();
        WC()->mailer();

        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'yes' );
        wp_set_current_user( $this->seller_id1 );

        $this->sent = [];
        add_action( 'woocommerce_email_sent', [ $this, 'record_sent_email' ], 10, 2 );
    }

    /**
     * Tear down test environment.
     *
     * @return void
     */
    public function tear_down() {
        remove_action( 'woocommerce_email_sent', [ $this, 'record_sent_email' ], 10 );
        parent::tear_down();
    }

    /**
     * Record a sent WooCommerce e-mail by its ID.
     *
     * @param bool   $result   Whether the mail was sent.
     * @param string $email_id E-mail ID.
     *
     * @return void
     */
    public function record_sent_email( $result, $email_id ): void {
        $this->sent[] = $email_id;
    }

    /**
     * Dispatch a JSON request, mirroring the React editor.
     *
     * @param string $method HTTP method.
     * @param string $route  Route below the namespace.
     * @param array  $body   Request body.
     *
     * @return WP_REST_Response
     */
    protected function json_request( string $method, string $route, array $body = [] ): WP_REST_Response {
        $request = new WP_REST_Request( $method, "/dokan/v3/$route" );
        $request->add_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( $body ) );

        return $this->server->dispatch( $request );
    }

    /**
     * Open the React editor for a new product and return the auto-draft ID.
     *
     * @return int
     */
    protected function open_new_product(): int {
        $response = $this->json_request( 'GET', 'products/init/fields' );
        $this->assertSame( 200, $response->get_status() );

        return (int) $response->get_data()['product_id'];
    }

    /**
     * Save the product as the React editor does.
     *
     * @param int    $product_id Product ID.
     * @param string $status     Requested status.
     *
     * @return void
     */
    protected function save( int $product_id, string $status ): void {
        $response = $this->json_request(
            'PUT',
            "products/$product_id",
            [
                'name'          => 'React product',
                'regular_price' => '10',
                'status'        => $status,
            ]
        );
        $this->assertSame( 200, $response->get_status() );
    }

    /**
     * The marker on the product.
     *
     * @param int $product_id Product ID.
     *
     * @return string
     */
    protected function marker( int $product_id ): string {
        clean_post_cache( $product_id );

        return (string) get_post_meta( $product_id, '_dokan_new_product_email_sent', true );
    }

    public function test_new_auto_draft_is_marked_not_sent(): void {
        $this->assertSame( 'no', $this->marker( $this->open_new_product() ) );
    }

    public function test_published_product_sends_new_product_email_once(): void {
        update_user_meta( $this->seller_id1, 'dokan_publishing', 'yes' );
        $product_id = $this->open_new_product();

        $this->save( $product_id, 'publish' );
        $this->assertSame( 'publish', get_post_status( $product_id ) );
        $this->assertSame( [ 'new_product' ], $this->sent );
        $this->assertSame( 'yes', $this->marker( $product_id ) );

        $this->save( $product_id, 'publish' );
        $this->assertSame( [ 'new_product' ], $this->sent );
    }

    public function test_pending_product_sends_new_pending_email_once(): void {
        update_user_meta( $this->seller_id1, 'dokan_publishing', 'no' );
        $product_id = $this->open_new_product();

        $this->save( $product_id, 'publish' );
        $this->assertSame( 'pending', get_post_status( $product_id ) );
        $this->assertSame( [ 'new_product_pending' ], $this->sent );

        $this->save( $product_id, 'pending' );
        $this->assertSame( [ 'new_product_pending' ], $this->sent );
    }

    public function test_draft_sends_nothing_until_it_is_published(): void {
        update_user_meta( $this->seller_id1, 'dokan_publishing', 'yes' );
        $product_id = $this->open_new_product();

        $this->save( $product_id, 'draft' );
        $this->assertSame( [], $this->sent );
        $this->assertSame( 'no', $this->marker( $product_id ) );

        $this->save( $product_id, 'publish' );
        $this->assertSame( [ 'new_product' ], $this->sent );
    }

    public function test_opening_an_existing_product_leaves_the_marker_alone(): void {
        $product_id = $this->factory()->product->set_seller_id( $this->seller_id1 )->create( [ 'regular_price' => '10' ] );

        $request = new WP_REST_Request( 'GET', '/dokan/v3/products/init/fields' );
        $request->set_param( 'id', $product_id );
        $response = $this->server->dispatch( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '', $this->marker( $product_id ) );
    }
}

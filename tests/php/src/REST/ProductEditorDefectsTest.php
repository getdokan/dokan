<?php

namespace WeDevs\Dokan\Test\REST;

use WC_Product_Attribute;
use WC_Product_Variable;
use WeDevs\Dokan\ProductEditor\Elements;
use WeDevs\Dokan\REST\ProductControllerV3;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;

/**
 * @group dokan-product-editor
 */
class ProductEditorDefectsTest extends DokanTestCase {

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

        update_option( 'wc_downloads_approved_directories_mode', 'disabled' );

        $this->product_id = $this->factory()->product->set_seller_id( $this->seller_id1 )->create( [ 'regular_price' => '10' ] );

        wp_set_current_user( $this->seller_id1 );
    }

    public function test_filter_by_data_returns_the_product_months(): void {
        $this->namespace = 'dokan/v2';
        wp_get_current_user()->add_cap( 'dokan_view_product_menu' );

        $data = $this->get_request( 'products/filter-by-data' )->get_data();

        $this->assertSame( [ 'allDates' ], array_keys( $data ) );
        $this->assertCount( 1, $data['allDates'] );
        $this->assertSame( wp_date( 'F Y' ), $data['allDates'][0]->title );
    }

    /**
     * @dataProvider default_attribute_values
     *
     * @param array $value
     * @param array $expected
     *
     * @return void
     */
    public function test_set_default_attribute( array $value, array $expected ): void {
        $this->namespace = 'dokan/v1';

        $attribute = new WC_Product_Attribute();
        $attribute->set_name( 'Size' );
        $attribute->set_options( [ 'Small', 'Large' ] );
        $attribute->set_variation( true );

        $product = new WC_Product_Variable();
        $product->set_attributes( [ $attribute ] );
        $product->set_default_attributes( [ 'size' => 'Small' ] );
        $product->save();
        wp_update_post(
            [
                'ID'          => $product->get_id(),
                'post_author' => $this->seller_id1,
            ]
        );

        $response = $this->put_request( 'products/attributes/set-default/' . $product->get_id(), [ 'attributes' => [ [ 'name' => 'Size' ] + $value ] ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $expected, wc_get_product( $product->get_id() )->get_default_attributes() );
    }

    public function default_attribute_values(): array {
        return [
            'option'             => [ [ 'option' => 'Large' ], [ 'size' => 'Large' ] ],
            'options'            => [ [ 'options' => [ 'Large' ] ], [ 'size' => 'Large' ] ],
            'option and options' => [
                [
                    'option'  => 'Large',
                    'options' => [],
                ],
                [ 'size' => 'Large' ],
            ],
            'empty option'       => [ [ 'option' => '' ], [] ],
        ];
    }

    public function test_vendor_with_selling_off_gets_the_real_reason(): void {
        update_user_meta( $this->seller_id1, 'dokan_enable_selling', 'no' );

        $response = $this->get_request( 'products/init/fields', [ 'id' => $this->product_id ] );

        $this->assertSame( 401, $response->get_status() );
        $this->assertStringContainsString( 'not enabled for selling', $response->get_data()['message'] );
    }

    /**
     * @dataProvider titles
     *
     * @param string $stored
     * @param string $shown
     *
     * @return void
     */
    public function test_title_is_readable_and_unchanged_by_a_save( string $stored, string $shown ): void {
        global $wpdb;

        $wpdb->update( $wpdb->posts, [ 'post_title' => $stored ], [ 'ID' => $this->product_id ] );
        clean_post_cache( $this->product_id );

        $this->assertSame( $shown, $this->get_field_value( Elements::NAME ) );

        $this->save_product( [ Elements::NAME => $shown ] );
        $this->assertSame( $stored, get_post_field( 'post_title', $this->product_id, 'raw' ) );
    }

    public function titles(): array {
        return [
            'ampersand'         => [ 'Salt &amp; Pepper', 'Salt & Pepper' ],
            'less than'         => [ 'Kids &lt;10 years', 'Kids &lt;10 years' ],
            'text in brackets'  => [ 'Shirt &lt;Large&gt; red', 'Shirt &lt;Large&gt; red' ],
            'typed entity code' => [ 'Use &amp;lt; here', 'Use &amp;lt; here' ],
        ];
    }

    public function test_unlimited_downloads_are_blank_and_a_cleared_limit_is_unlimited(): void {
        $this->assertSame( '', $this->get_field_value( Elements::DOWNLOAD_LIMIT ) );
        $this->assertSame( '', $this->get_field_value( Elements::DOWNLOAD_EXPIRY ) );

        $this->save_download_limits( 5, 0 );
        $this->assertSame( 5.0, $this->get_field_value( Elements::DOWNLOAD_LIMIT ) );
        $this->assertSame( 0.0, $this->get_field_value( Elements::DOWNLOAD_EXPIRY ) );

        $this->save_download_limits( '', '' );
        $this->assertSame( -1, wc_get_product( $this->product_id )->get_download_limit() );
        $this->assertSame( -1, wc_get_product( $this->product_id )->get_download_expiry() );
    }

    /**
     * Save the download limit and expiry of a downloadable product.
     *
     * @param int|string $limit
     * @param int|string $expiry
     *
     * @return void
     */
    protected function save_download_limits( $limit, $expiry ): void {
        $this->save_product(
            [
                'downloadable'            => true,
                'downloads'               => [
                    [
                        'id'   => '',
                        'name' => 'File',
                        'file' => content_url( 'uploads/file.pdf' ),
                    ],
                ],
                Elements::DOWNLOAD_LIMIT  => $limit,
                Elements::DOWNLOAD_EXPIRY => $expiry,
            ]
        );
    }

    /**
     * Save the product the way the editor does: only a JSON body goes through the payload resolver.
     *
     * @param array $data
     *
     * @return void
     */
    protected function save_product( array $data ): void {
        $request = new WP_REST_Request( 'PUT', $this->get_route( "products/{$this->product_id}" ) );
        $request->add_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( $data ) );

        $this->assertSame( 200, $this->server->dispatch( $request )->get_status() );
    }

    /**
     * Get a field's value in the product editor.
     *
     * @param string $field_id
     *
     * @return mixed
     */
    protected function get_field_value( string $field_id ) {
        $fields = dokan()->product_editor->get_schema( $this->product_id );

        return array_column( $fields, 'value', 'id' )[ $field_id ] ?? null;
    }
}

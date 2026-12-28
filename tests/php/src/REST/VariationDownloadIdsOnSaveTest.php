<?php

namespace WeDevs\Dokan\Test\REST;

use WC_Customer_Download;
use WC_Product_Attribute;
use WC_Product_Download;
use WC_Product_Variable;
use WC_Product_Variation;
use WeDevs\Dokan\Product\VariableProduct\VariationSaver;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * Saving a variation keeps an unchanged file on its stored download id, so buyers keep it (getdokan/dokan-pro#6681).
 *
 * @since DOKAN_SINCE
 *
 * @group dokan-product-download-ids
 */
class VariationDownloadIdsOnSaveTest extends DokanTestCase {

    /**
     * File URL the variation is created with.
     */
    const FILE_URL = 'https://example.com/ebook.pdf';

    /**
     * REST namespace of the variation routes.
     *
     * @var string
     */
    protected $namespace = 'dokan/v2';

    protected int $product_id;

    protected int $variation_id;

    protected string $download_id;

    protected int $permission_id;

    public function set_up() {
        parent::set_up();

        // Keep WooCommerce's approved download directories out of the way so the example.com file validates.
        update_option( 'wc_downloads_approved_directories_mode', 'disabled' );

        $attribute = new WC_Product_Attribute();
        $attribute->set_name( 'Format' );
        $attribute->set_options( [ 'PDF' ] );
        $attribute->set_variation( true );

        $product = new WC_Product_Variable();
        $product->set_name( 'Ebook' );
        $product->set_attributes( [ $attribute ] );
        $this->product_id = $product->save();

        wp_update_post(
            [
                'ID'          => $this->product_id,
                'post_author' => $this->seller_id1,
            ]
        );

        $this->download_id = wp_generate_uuid4();

        $download = new WC_Product_Download();
        $download->set_id( $this->download_id );
        $download->set_name( 'Ebook' );
        $download->set_file( self::FILE_URL );

        $variation = new WC_Product_Variation();
        $variation->set_parent_id( $this->product_id );
        $variation->set_attributes( [ 'format' => 'PDF' ] );
        $variation->set_regular_price( '20' );
        $variation->set_downloadable( true );
        $variation->set_downloads( [ $download ] );
        $this->variation_id = $variation->save();

        $order               = wc_get_order( $this->create_single_vendor_order( $this->seller_id1 ) );
        $this->permission_id = wc_downloadable_file_permission( $this->download_id, $this->variation_id, $order );

        $permission = new WC_Customer_Download( $this->permission_id );
        $permission->set_downloads_remaining( 2 );
        $permission->save();

        wp_set_current_user( $this->seller_id1 );
    }

    public function test_rest_save_keeps_the_stored_id_and_the_buyers_permission() {
        $this->assertSame( 200, $this->save_file( self::FILE_URL )->get_status() );

        $this->assertSame( '25', wc_get_product( $this->variation_id )->get_regular_price() );
        $this->assertSame( [ $this->download_id ], $this->get_download_ids() );
        $this->assertSame( 2, ( new WC_Customer_Download( $this->permission_id ) )->get_downloads_remaining() );
    }

    public function test_rest_save_gives_buyers_a_replaced_file() {
        global $wpdb;

        $this->assertSame( 200, $this->save_file( 'https://example.com/ebook-v2.pdf' )->get_status() );

        $download_ids = $this->get_download_ids();

        $this->assertNotContains( $this->download_id, $download_ids );
        $this->assertSame(
            $download_ids,
            $wpdb->get_col( $wpdb->prepare( "SELECT download_id FROM {$wpdb->prefix}woocommerce_downloadable_product_permissions WHERE product_id = %d", $this->variation_id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        );
    }

    public function test_legacy_save_keeps_the_stored_id_and_the_buyers_permission() {
        $_POST = [
            'variable_post_id'         => [ $this->variation_id ],
            'variable_enabled'         => [ 'on' ],
            'variable_is_downloadable' => [ 'on' ],
            'variable_regular_price'   => [ '25' ],
            'attribute_format'         => [ 'PDF' ],
            '_wc_variation_file_names' => [ $this->variation_id => [ 'Ebook' ] ],
            '_wc_variation_file_urls'  => [ $this->variation_id => [ self::FILE_URL ] ],
        ];

        VariationSaver::save_from_product_form( $this->product_id );

        $this->assertSame( [ $this->download_id ], $this->get_download_ids() );
        $this->assertSame( 2, ( new WC_Customer_Download( $this->permission_id ) )->get_downloads_remaining() );
    }

    /**
     * Save the variation with one file, shaped like the React editor's request.
     *
     * @param string $file_url File URL.
     */
    protected function save_file( string $file_url ) {
        return $this->put_request(
            "products/{$this->product_id}/variations/{$this->variation_id}",
            [
                'regular_price' => '25',
                'downloads'     => [
                    [
                        'id'   => '0',
                        'name' => 'Ebook',
                        'file' => $file_url,
                    ],
                ],
            ]
        );
    }

    /**
     * Get the ids of the variation's stored files.
     *
     * @return string[]
     */
    protected function get_download_ids(): array {
        return array_keys( wc_get_product( $this->variation_id )->get_downloads() );
    }
}

<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Test\Helpers\WC_Helper_Queue;

/**
 * Dummy data import and clear: only what the importer created may be touched.
 *
 * @group dummy-data
 */
class DummyDataControllerTest extends DokanTestCase {

    /**
     * Run as an admin.
     *
     * @return void
     */
    public function set_up() {
        parent::set_up();

        wp_set_current_user( $this->admin_id );
    }

    /**
     * Import one vendor with one product.
     *
     * @param array $vendor_data Overrides for the vendor row.
     * @param array $params      Overrides for the request.
     *
     * @return \WP_REST_Response
     */
    private function import( array $vendor_data = [], array $params = [] ) {
        return $this->post_request(
            'dummy-data/import',
            array_merge(
                [
                    'vendor_data'     => array_merge(
                        [
                            'email'      => 'sample-store@example.com',
                            'store_name' => 'sample_store',
                            'phone'      => '0123456789',
                            'user_pass'  => wp_generate_password(),
                            'enabled'    => 'yes',
                        ],
                        $vendor_data
                    ),
                    'vendor_products' => [
                        [
                            'name'                  => 'Sample product',
                            'type'                  => 'simple',
                            'status'                => 'publish',
                            'sku'                   => 'sample-product',
                            'regular_price'         => '10',
                            'category_ids'          => '',
                            'tag_ids'               => '',
                            'raw_gallery_image_ids' => '',
                        ],
                    ],
                    'vendor_index'    => 0,
                    'total_vendors'   => 1,
                ],
                $params
            )
        );
    }

    /**
     * Create an account the way the importer leaves it.
     *
     * @param array $user_data Overrides for the user.
     * @param bool  $created   Whether to add the marker of an importer-created account.
     *
     * @return int
     */
    private function create_tagged_user( array $user_data = [], bool $created = true ): int {
        $user_id = self::factory()->user->create( array_merge( [ 'role' => 'seller' ], $user_data ) );

        add_user_meta( $user_id, 'dokan_dummy_data', true, true );
        if ( $created ) {
            add_user_meta( $user_id, 'dokan_dummy_data_created', true, true );
        }

        return $user_id;
    }

    /**
     * Create an order that belongs to a vendor.
     *
     * @param int    $vendor_id Vendor ID.
     * @param string $status    Order status.
     *
     * @return int
     */
    private function create_vendor_order( int $vendor_id, string $status = 'processing' ): int {
        $order = wc_create_order( [ 'status' => $status ] );
        $order->update_meta_data( '_dokan_vendor_id', $vendor_id );
        $order->save();

        return $order->get_id();
    }

    /**
     * IDs of the products marked as dummy data, in any status.
     *
     * @return int[]
     */
    private function get_dummy_products(): array {
        return get_posts(
            [
                'post_type'   => 'product',
                'post_status' => array_values( get_post_stati() ),
                'numberposts' => -1,
                'fields'      => 'ids',
                'meta_key'    => 'dokan_dummy_data', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            ]
        );
    }

    /**
     * An existing account with the store's login is never taken over, whatever it is.
     *
     * @dataProvider existing_account_roles
     *
     * @param string $role Role of the existing account.
     *
     * @return void
     */
    public function test_import_does_not_adopt_an_existing_account( string $role ) {
        $user_id = self::factory()->user->create(
            [
                'role'       => $role,
                'user_login' => 'sample_store',
            ]
        );
        $product_id = self::factory()->product->set_seller_id( $user_id )->create();

        $response = $this->import();

        $this->assertSame( 400, $response->get_status() );
        $this->assertStringContainsString( 'sample_store', $response->get_data()['message'] );
        $this->assertEmpty( get_user_meta( $user_id, 'dokan_dummy_data', true ) );
        $this->assertSame( [], $this->get_dummy_products() );
        $this->assertSame( 'no', get_option( 'dokan_dummy_data_import_success', 'no' ) );

        $this->assertSame( 200, $this->delete_request( 'dummy-data/clear' )->get_status() );
        $this->assertNotFalse( get_userdata( $user_id ) );
        $this->assertNotNull( get_post( $product_id ) );
    }

    /**
     * Roles an existing account may have.
     *
     * @return array
     */
    public function existing_account_roles(): array {
        return [
            'vendor'        => [ 'seller' ],
            'customer'      => [ 'customer' ],
            'administrator' => [ 'administrator' ],
        ];
    }

    /**
     * Importing the same dummy vendor again reuses the account made the first time.
     *
     * @return void
     */
    public function test_import_again_reuses_the_dummy_vendor() {
        $this->assertSame( 200, $this->import()->get_status() );
        $vendor = get_user_by( 'login', 'sample_store' );

        $response = $this->import();

        $this->assertSame( 200, $response->get_status() );
        $this->assertCount( 1, $response->get_data()['result']['skipped'], 'The product already exists on this vendor.' );
        $this->assertCount( 1, $this->get_dummy_products() );
        $this->assertSame( $vendor->ID, (int) get_post_field( 'post_author', $this->get_dummy_products()[0] ) );
    }

    /**
     * A bundled sample store left by an older import is still reused.
     *
     * @return void
     */
    public function test_import_reuses_a_bundled_vendor_of_an_older_import() {
        $user_id = $this->create_tagged_user(
            [
                'user_login' => 'sample_store',
                'user_email' => 'dummy_store1@dokan.com',
            ],
            false
        );

        $this->assertSame( 200, $this->import()->get_status() );
        $this->assertSame( $user_id, (int) get_post_field( 'post_author', $this->get_dummy_products()[0] ) );
    }

    /**
     * A real vendor whose shop URL equals the store name keeps its account, untouched by import and Clear.
     *
     * @return void
     */
    public function test_import_does_not_adopt_an_account_by_its_shop_url() {
        $user_id = self::factory()->user->create(
            [
                'role'          => 'seller',
                'user_login'    => 'someone_else',
                'user_nicename' => 'sample_store',
            ]
        );
        update_user_meta( $user_id, 'dokan_enable_selling', 'yes' );

        $this->assertSame( 200, $this->import()->get_status() );

        $vendor = get_user_by( 'login', 'sample_store' );
        $this->assertNotFalse( $vendor );
        $this->assertNotSame( $user_id, $vendor->ID );
        $this->assertSame( $vendor->ID, (int) get_post_field( 'post_author', $this->get_dummy_products()[0] ) );
        $this->assertEmpty( get_user_meta( $user_id, 'dokan_dummy_data', true ) );

        $this->delete_request( 'dummy-data/clear' );
        $this->assertNotFalse( get_userdata( $user_id ) );
        $this->assertFalse( get_userdata( $vendor->ID ) );
    }

    /**
     * A vendor that cannot be created is reported, and its products are not imported.
     *
     * @dataProvider uncreatable_vendors
     *
     * @param array $vendor_data Vendor row overrides.
     *
     * @return void
     */
    public function test_failed_vendor_creation_imports_no_products( array $vendor_data ) {
        self::factory()->user->create( [ 'user_email' => 'taken@example.com' ] );

        $response = $this->import( $vendor_data );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'dokan_dummy_vendor_not_created', $response->get_data()['code'] );
        $this->assertNotEmpty( $response->get_data()['message'] );
        $this->assertSame( [], $this->get_dummy_products() );
        $this->assertSame( 'no', get_option( 'dokan_dummy_data_import_success', 'no' ) );
    }

    /**
     * Vendor rows wp_insert_user() rejects.
     *
     * @return array
     */
    public function uncreatable_vendors(): array {
        return [
            'email in use'                 => [ [ 'email' => 'taken@example.com' ] ],
            'name with no usable username' => [ [ 'store_name' => 'দোকান' ] ],
        ];
    }

    /**
     * Clear removes an imported vendor and its products, trashed ones included, and nothing else.
     *
     * @return void
     */
    public function test_clear_removes_trashed_dummy_products_only() {
        $this->import();
        $vendor     = get_user_by( 'login', 'sample_store' );
        $dummy_id   = $this->get_dummy_products()[0];
        $dummy_two  = self::factory()->product->set_seller_id( $this->seller_id1 )->create();
        $real_id    = self::factory()->product->set_seller_id( $this->seller_id1 )->create();
        $real_trash = self::factory()->product->set_seller_id( $this->seller_id1 )->create();

        // Owned by someone else, so removing the dummy vendor does not remove it as a side effect.
        add_post_meta( $dummy_two, 'dokan_dummy_data', true, true );
        wp_trash_post( $dummy_two );
        wp_trash_post( $real_trash );

        $this->assertSame( 200, $this->delete_request( 'dummy-data/clear' )->get_status() );

        $this->assertNull( get_post( $dummy_id ) );
        $this->assertNull( get_post( $dummy_two ) );
        $this->assertFalse( get_userdata( $vendor->ID ) );
        $this->assertNotNull( get_post( $real_id ) );
        $this->assertNotNull( get_post( $real_trash ) );
        $this->assertNotFalse( get_userdata( $this->seller_id1 ) );
    }

    /**
     * Clear reaches dummy vendors with selling off and those beyond the first page and batch.
     *
     * @return void
     */
    public function test_clear_removes_every_dummy_vendor() {
        $vendor_ids = [];
        for ( $i = 0; $i < 53; $i++ ) {
            $vendor_ids[] = $this->create_tagged_user();
        }
        foreach ( array_slice( $vendor_ids, 0, 12 ) as $vendor_id ) {
            update_user_meta( $vendor_id, 'dokan_enable_selling', 'yes' );
        }

        $this->delete_request( 'dummy-data/clear' );

        $this->assertSame( [], array_filter( $vendor_ids, 'get_userdata' ) );
    }

    /**
     * Accounts tagged by an older import are removed only when they are the bundled sample stores.
     *
     * @return void
     */
    public function test_clear_keeps_real_vendors_tagged_by_an_older_import() {
        $real_id    = $this->create_tagged_user( [ 'user_email' => 'owner@example.com' ], false );
        $bundled_id = $this->create_tagged_user( [ 'user_email' => 'dummy_store1@dokan.com' ], false );
        $product_id = self::factory()->product->set_seller_id( $real_id )->create();
        $order_id   = $this->create_vendor_order( $real_id );
        update_user_meta( $real_id, 'dokan_enable_selling', 'yes' );
        update_user_meta( $bundled_id, 'dokan_enable_selling', 'yes' );

        $response = $this->delete_request( 'dummy-data/clear' );
        WC_Helper_Queue::run_all_pending();

        $this->assertStringContainsString( '1 account', $response->get_data()['message'] );
        $this->assertFalse( get_userdata( $bundled_id ) );
        $this->assertNotFalse( get_userdata( $real_id ) );
        $this->assertNotNull( get_post( $product_id ) );
        $this->assertNotFalse( wc_get_order( $order_id ), 'No order job may be queued for a kept account.' );
    }

    /**
     * Staff accounts and the current user survive Clear even with both marks.
     *
     * @return void
     */
    public function test_clear_never_deletes_staff_or_the_current_user() {
        $kept = [];
        foreach ( [ 'administrator', 'shop_manager' ] as $role ) {
            $user_id = $this->create_tagged_user();
            get_userdata( $user_id )->add_role( $role );
            update_user_meta( $user_id, 'dokan_enable_selling', 'yes' );
            $kept[] = $user_id;
        }

        $this->delete_request( 'dummy-data/clear' );

        // A caller of the service, outside REST, may run without a staff capability.
        $current = $this->create_tagged_user();
        update_user_meta( $current, 'dokan_enable_selling', 'yes' );
        wp_set_current_user( $current );
        dokan()->dummy_data_importer->clear_all_dummy_data();
        $kept[] = $current;

        $this->assertSame( $kept, array_values( array_filter( $kept, 'get_userdata' ) ) );
    }

    /**
     * The queued job removes all of a dummy vendor's orders and leaves other vendors' orders alone.
     *
     * @return void
     */
    public function test_order_job_removes_every_order_of_the_dummy_vendor_only() {
        $vendor_id = $this->create_tagged_user();
        update_user_meta( $vendor_id, 'dokan_enable_selling', 'yes' );

        $order_ids = [];
        for ( $i = 0; $i < 52; $i++ ) {
            $order_ids[] = $this->create_vendor_order( $vendor_id );
        }
        $trashed_id = $this->create_vendor_order( $vendor_id );
        wc_get_order( $trashed_id )->delete( false );
        $order_ids[] = $trashed_id;

        $real_order_id = $this->create_vendor_order( $this->seller_id1 );

        $this->delete_request( 'dummy-data/clear' );
        WC_Helper_Queue::run_all_pending();

        $this->assertSame( [], array_filter( $order_ids, 'wc_get_order' ) );
        $this->assertNotFalse( wc_get_order( $real_order_id ) );
    }

    /**
     * In an order shared with a real vendor, only the dummy vendor's sub-order goes.
     *
     * @return void
     */
    public function test_order_job_keeps_the_parent_and_the_other_vendors_suborder() {
        $parent_id  = $this->create_multi_vendor_order();
        $sub_orders = [];
        foreach ( dokan()->order->get_child_orders( $parent_id ) as $sub_order ) {
            $sub_orders[ (int) $sub_order->get_meta( '_dokan_vendor_id' ) ] = $sub_order->get_id();
        }

        dokan()->dummy_data_importer->delete_dummy_vendor_orders(
            [
                'task'      => 'clear_dummy_vendors_orders',
                'vendor_id' => $this->seller_id2,
            ]
        );

        $this->assertFalse( wc_get_order( $sub_orders[ $this->seller_id2 ] ) );
        $this->assertNotFalse( wc_get_order( $sub_orders[ $this->seller_id1 ] ) );
        $this->assertNotFalse( wc_get_order( $parent_id ) );
    }
}

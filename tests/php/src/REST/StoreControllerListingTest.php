<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group dokan-store-controller
 */
class StoreControllerListingTest extends DokanTestCase {

    /**
     * Vendor who is not approved for selling.
     *
     * @var int
     */
    protected int $pending_id;

    public function set_up() {
        parent::set_up();

        $this->pending_id = $this->factory()->seller->create();
        update_user_meta( $this->pending_id, 'dokan_enable_selling', 'no' );
    }

    /**
     * @dataProvider statuses
     *
     * @param array $params
     *
     * @return void
     */
    public function test_only_a_store_admin_can_list_a_vendor_who_is_not_approved( array $params ): void {
        foreach ( [ 0, $this->seller_id1 ] as $user_id ) {
            wp_set_current_user( $user_id );

            $ids = $this->get_store_ids( $params );

            $this->assertContains( $this->seller_id1, $ids );
            $this->assertNotContains( $this->pending_id, $ids );
        }

        wp_set_current_user( $this->admin_id );
        $this->assertContains( $this->pending_id, $this->get_store_ids( $params ) );
    }

    public function statuses(): array {
        return [
            'no status' => [ [] ],
            'all'       => [ [ 'status' => 'all' ] ],
            'pending'   => [ [ 'status' => 'pending' ] ],
        ];
    }

    public function test_search_finds_user_field_and_store_name_matches_together(): void {
        wp_update_user(
            [
                'ID'           => $this->seller_id1,
                'display_name' => 'Lamp House',
            ]
        );
        update_user_meta( $this->seller_id2, 'dokan_store_name', 'The Lamp Corner' );

        $response = $this->get_request( 'stores', [ 'search' => 'lamp' ] );

        $this->assertEqualsCanonicalizing( [ $this->seller_id1, $this->seller_id2 ], wp_list_pluck( $response->get_data(), 'id' ) );
        $this->assertSame( 2, (int) $response->get_headers()['X-WP-Total'] );

        $first_page = $this->get_request(
            'stores',
            [
                'search'   => 'lamp',
                'per_page' => 1,
            ]
        );
        $this->assertCount( 1, $first_page->get_data() );
        $this->assertSame( 2, (int) $first_page->get_headers()['X-WP-Total'] );

        $this->assertSame( [], $this->get_store_ids( [ 'search' => 'no such store' ] ) );
    }

    /**
     * Get the IDs the stores route lists.
     *
     * @param array $params
     *
     * @return int[]
     */
    protected function get_store_ids( array $params ): array {
        return wp_list_pluck( $this->get_request( 'stores', $params + [ 'per_page' => 50 ] )->get_data(), 'id' );
    }
}

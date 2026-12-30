<?php

namespace WeDevs\Dokan\Test\Shortcodes;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group shortcodes
 */
class ShortcodeAttributesTest extends DokanTestCase {

    /**
     * Arguments the store listing template receives.
     *
     * @var array
     */
    protected array $listing = [];

    public function set_up() {
        parent::set_up();

        add_filter( 'dokan_store_list_args', [ $this, 'capture_listing' ] );
    }

    public function tear_down() {
        unset( $_GET['stores_orderby'], $_GET['_store_filter_nonce'] );

        parent::tear_down();
    }

    public function capture_listing( array $args ): array {
        $this->listing = $args;

        return $args;
    }

    /**
     * @dataProvider page_sizes
     *
     * @param string $per_page
     * @param int    $expected
     *
     * @return void
     */
    public function test_stores_page_size( string $per_page, int $expected ): void {
        $content = do_shortcode( "[dokan-stores per_page=\"$per_page\"]" );

        $this->assertSame( $expected, $this->listing['limit'] );
        $this->assertStringContainsString( 'dokan-single-seller', $content );
    }

    public function page_sizes(): array {
        return [
            'text'     => [ 'abc', 10 ],
            'empty'    => [ '', 10 ],
            'zero'     => [ '0', 10 ],
            'number'   => [ '1', 1 ],
            'no limit' => [ '-1', -1 ],
        ];
    }

    public function test_stores_order_applies_to_the_default_sort(): void {
        $newest_first = $this->get_listed_stores( '[dokan-stores]' );

        $this->assertGreaterThan( 1, count( $newest_first ) );
        $this->assertSame( $newest_first, $this->get_listed_stores( '[dokan-stores order="DESC"]' ) );
        $this->assertSame( array_reverse( $newest_first ), $this->get_listed_stores( '[dokan-stores order="ASC"]' ) );
        $this->assertSame( array_reverse( $newest_first ), $this->get_listed_stores( '[dokan-stores order="asc"]' ) );
        $this->assertSame( $newest_first, $this->get_listed_stores( '[dokan-stores]' ), 'The order of one listing must not reach the next one.' );
    }

    public function test_stores_order_applies_to_most_popular(): void {
        $queries = [];
        $capture = function ( $query ) use ( &$queries ) {
            $queries[] = $query->query_orderby;
        };

        add_action( 'pre_user_query', $capture, 20 );
        do_shortcode( '[dokan-stores orderby="total_orders"]' );
        do_shortcode( '[dokan-stores orderby="total_orders" order="ASC"]' );
        do_shortcode( '[dokan-stores orderby="total_orders" order="ASC, SLEEP(1)"]' );
        remove_action( 'pre_user_query', $capture, 20 );

        // Any other value falls back to DESC and never reaches the SQL.
        $this->assertSame( [ 'ORDER BY orders_count DESC, ID DESC', 'ORDER BY orders_count ASC, ID DESC', 'ORDER BY orders_count DESC, ID DESC' ], $queries );
    }

    public function test_sort_picked_by_the_visitor_ignores_the_stores_order(): void {
        $newest_first = $this->get_listed_stores( '[dokan-stores]' );

        $_GET['_store_filter_nonce'] = wp_create_nonce( 'dokan_store_lists_filter_nonce' );
        $_GET['stores_orderby']      = 'most_recent';

        $this->assertSame( $newest_first, $this->get_listed_stores( '[dokan-stores order="ASC"]' ) );
    }

    public function test_top_rated_products_uses_no_of_product(): void {
        $page_sizes = [];
        $capture    = function ( $args ) use ( &$page_sizes ) {
            $page_sizes[] = (int) $args['posts_per_page'];

            return $args;
        };

        add_filter( 'dokan_top_rated_query', $capture );
        do_shortcode( '[dokan-top-rated-product]' );
        do_shortcode( '[dokan-top-rated-product no_of_product="3"]' );

        $this->assertSame( [ 8, 3 ], $page_sizes );
    }

    /**
     * Render a store listing and get its vendor IDs in order.
     *
     * @param string $shortcode
     *
     * @return int[]
     */
    protected function get_listed_stores( string $shortcode ): array {
        do_shortcode( $shortcode );

        return array_map( 'intval', wp_list_pluck( $this->listing['sellers']['users'], 'ID' ) );
    }
}

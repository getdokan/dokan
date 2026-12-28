<?php

namespace WeDevs\Dokan\Test\Shortcodes;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group shortcodes
 */
class StoreListTest extends DokanTestCase {

    public function tear_down() {
        unset( $_GET['stores_orderby'] );

        parent::tear_down();
    }

    public function test_sort_link_without_a_nonce_sorts_in_a_fixed_order(): void {
        $orderby = '';
        $capture = function ( $query ) use ( &$orderby ) {
            $orderby = $query->query_orderby;
        };

        $_GET['stores_orderby'] = 'total_orders';

        add_action( 'pre_user_query', $capture, 20 );
        do_shortcode( '[dokan-stores]' );

        $this->assertSame( 'ORDER BY orders_count DESC, ID DESC', $orderby );
    }

    public function test_card_shows_the_decimals_of_a_rating(): void {
        add_filter(
            'dokan_seller_rating_value',
            fn() => [
                'rating' => '3.50',
                'count'  => 2,
            ]
        );

        $content = do_shortcode( '[dokan-stores]' );

        $this->assertStringContainsString( '3.50 out of 5', $content );
        $this->assertStringContainsString( 'Rated 3.50 out of 5', $content );
    }

    public function test_view_icons_are_labelled_buttons(): void {
        $content = do_shortcode( '[dokan-stores]' );

        $this->assertMatchesRegularExpression( '/data-view="grid-view" role="button" tabindex="0" aria-pressed="true" aria-label="Grid view"/', $content );
        $this->assertMatchesRegularExpression( '/data-view="list-view" role="button" tabindex="0" aria-pressed="false" aria-label="List view"/', $content );
    }
}

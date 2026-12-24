<?php

namespace WeDevs\Dokan\Test\Blocks;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The store list prints page links that repeat the query string of the request.
 *
 * @group blocks
 */
class StoreListPaginationTest extends DokanTestCase {

    /**
     * Render a page holding the store list, as the front end does.
     *
     * @param string $query   Raw query string of the request.
     * @param string $content Page content. Defaults to the Store List block.
     *
     * @return string
     */
    protected function render_page( string $query, string $content = '<!-- wp:dokan/store-list {"perPage":1} /-->' ): string {
        $this->factory()->seller->create_many( 2, [ 'enabled' => true ] );

        $page_id = $this->factory()->post->create(
            [
                'post_type'    => 'page',
                'post_content' => $content,
            ]
        );

        $this->go_to( home_url( '/?page_id=' . $page_id . '&' . $query ) );
        the_post();

        return apply_filters( 'the_content', get_the_content() );
    }

    /**
     * @test
     */
    public function page_links_hold_no_square_brackets() {
        $runs = 0;
        add_shortcode(
            'dokan_probe', function () use ( &$runs ) {
                ++$runs;

                return '';
            }
        );

        $html = $this->render_page( 'q[' . home_url( '/' ) . '[dokan_probe/x]=1&z]=9' );

        remove_shortcode( 'dokan_probe' );

        $this->assertStringContainsString( 'page-numbers', $html );
        $this->assertStringContainsString( 'dokan_probe/x', $html );
        $this->assertStringNotContainsString( '[dokan_probe', $html );
        $this->assertSame( 0, $runs );
    }

    /**
     * @test
     */
    public function the_shortcode_page_links_hold_no_square_brackets() {
        $html = $this->render_page( 'q[' . home_url( '/' ) . '[dokan_probe/x]=1&z]=9', '[dokan-stores per_page="1"]' );

        $this->assertStringContainsString( 'dokan_probe/x', $html );
        $this->assertStringNotContainsString( '[dokan_probe', $html );
    }

    /**
     * @test
     */
    public function page_links_hold_no_square_brackets_written_as_entities() {
        $query = 'a=1&%23a%26%2391%3Bdokan_probe/x%26%2393%3B';

        foreach ( [ '<!-- wp:dokan/store-list {"perPage":1} /-->', '[dokan-stores per_page="1"]' ] as $content ) {
            $html = $this->render_page( $query, $content );

            $this->assertStringContainsString( 'dokan_probe/x', $html );
            $this->assertStringNotContainsString( '[dokan_probe', $html );
            $this->assertStringNotContainsString( '&#91;dokan_probe', $html );
        }
    }

    /**
     * @test
     */
    public function page_links_keep_the_visitors_filters() {
        $html = $this->render_page( 'stores_orderby=random' );

        $this->assertMatchesRegularExpression( '#class="page-numbers" href="[^"]*/page/2/[^"]*stores_orderby=random#', $html );
    }
}

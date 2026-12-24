<?php

namespace WeDevs\Dokan\Test\Blocks;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The Store List block prints page links that repeat the visitor's query string.
 *
 * @group blocks
 */
class StoreListPaginationTest extends DokanTestCase {

    /**
     * Render a page holding the Store List block, as the front end does.
     *
     * @param string $query Raw query string of the request.
     *
     * @return string
     */
    protected function render_page( string $query ): string {
        $this->factory()->seller->create_many( 2, [ 'enabled' => true ] );

        $page_id = $this->factory()->post->create(
            [
                'post_type'    => 'page',
                'post_content' => '<!-- wp:dokan/store-list {"perPage":1} /-->',
            ]
        );

        $this->go_to( home_url( '/?page_id=' . $page_id . '&' . $query ) );
        the_post();

        return apply_filters( 'the_content', get_the_content() );
    }

    /**
     * @test
     */
    public function page_links_do_not_run_a_shortcode_from_the_request() {
        $runs = 0;
        add_shortcode(
            'dokan_probe', function () use ( &$runs ) {
                ++$runs;

                return '';
            }
        );

        // Repeating the site URL in a key is what stops esc_url() from encoding the brackets.
        $html = $this->render_page( 'q[' . home_url( '/' ) . '[dokan_probe/x]=1&z]=9' );

        remove_shortcode( 'dokan_probe' );

        $this->assertStringContainsString( 'page-numbers', $html );
        $this->assertStringContainsString( 'dokan_probe', $html );
        $this->assertSame( 0, $runs );
    }

    /**
     * @test
     */
    public function page_links_keep_the_visitors_filters() {
        $html = $this->render_page( 'stores_orderby=random' );

        $this->assertMatchesRegularExpression( '#class="page-numbers" href="[^"]*/page/2/[^"]*stores_orderby=random#', $html );
    }
}

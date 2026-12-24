<?php

namespace WeDevs\Dokan\Test\Blocks;

use WeDevs\Dokan\Blocks\Manager;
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
        $this->assertStringContainsString( '%5Bdokan_probe/x%5D', $html );
        $this->assertSame( 0, $runs );
    }

    /**
     * @test
     */
    public function the_shortcode_page_links_hold_no_square_brackets() {
        $html = $this->render_page( 'q[' . home_url( '/' ) . '[dokan_probe/x]=1&z]=9', '[dokan-stores per_page="1"]' );

        $this->assertStringContainsString( '%5Bdokan_probe/x%5D', $html );
        $this->assertStringNotContainsString( '[dokan_probe/x]', $html );
    }

    /**
     * @test
     */
    public function page_links_keep_the_visitors_filters() {
        $html = $this->render_page( 'stores_orderby=random' );

        $this->assertMatchesRegularExpression( '#class="page-numbers" href="[^"]*/page/2/[^"]*stores_orderby=random#', $html );
    }

    /**
     * @test
     */
    public function the_encoding_applies_only_while_the_store_list_renders() {
        $this->render_page( 'stores_orderby=random' );

        $this->assertFalse( has_filter( 'paginate_links', [ Manager::class, 'encode_page_link_brackets' ] ) );
    }

    /**
     * @test
     */
    public function square_brackets_are_encoded_after_the_host_only() {
        $this->assertSame(
            'https://example.org/stores/a%5Bb%5D/?filter%5Bcategory%5D=1',
            Manager::encode_page_link_brackets( 'https://example.org/stores/a[b]/?filter[category]=1' )
        );
        $this->assertSame( '?filter%5Bcategory%5D=1', Manager::encode_page_link_brackets( '?filter[category]=1' ) );
        $this->assertSame( 'http://[::1]:8080/stores/?filter%5Bcategory%5D=1', Manager::encode_page_link_brackets( 'http://[::1]:8080/stores/?filter[category]=1' ) );
    }
}

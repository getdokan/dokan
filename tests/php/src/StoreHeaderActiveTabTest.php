<?php

namespace WeDevs\Dokan\Test;

/**
 * The classic store header marks the tab being viewed.
 *
 * @group store
 */
class StoreHeaderActiveTabTest extends DokanTestCase {

    /**
     * @var string
     */
    private $store_var;

    public function set_up() {
        parent::set_up();

        $this->store_var = dokan_get_option( 'custom_store_url', 'dokan_general', 'store' );
    }

    public function tear_down() {
        set_query_var( $this->store_var, '' );
        set_query_var( 'author', '' );
        set_query_var( 'toc', '' );

        parent::tear_down();
    }

    /**
     * Render the classic store header for a vendor's store page.
     *
     * @param bool $toc    Whether the Terms and Conditions tab is open.
     * @param bool $viewed Whether this vendor's own store page is the one being viewed.
     *
     * @return string
     */
    private function render_header( bool $toc = false, bool $viewed = true ): string {
        $seller_id = $this->factory()->seller->create();

        // The Terms tab only shows when the vendor has terms and the setting allows it.
        update_option( 'dokan_general', array_merge( (array) get_option( 'dokan_general', [] ), [ 'seller_enable_terms_and_conditions' => 'on' ] ) );
        update_user_meta(
            $seller_id,
            'dokan_profile_settings',
            array_merge(
                (array) get_user_meta( $seller_id, 'dokan_profile_settings', true ),
                [
                    'enable_tnc' => 'on',
                    'store_tnc'  => 'Be nice.',
                ]
            )
        );

        set_query_var( 'author', $seller_id );
        set_query_var( $this->store_var, $viewed ? get_user_by( 'id', $seller_id )->user_nicename : '' );
        set_query_var( 'toc', $toc ? 'true' : '' );

        ob_start();
        dokan_get_template_part( 'store-header' );

        return (string) ob_get_clean();
    }

    /**
     * Titles of the tabs marked active, each checked for both markers.
     *
     * @param string $html Header markup.
     *
     * @return array
     */
    private function active_tabs( string $html ): array {
        $dom      = new \DOMDocument();
        $previous = libxml_use_internal_errors( true );
        $dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );

        $active = [];

        foreach ( ( new \DOMXPath( $dom ) )->query( '//ul[contains(@class,"dokan-list-inline")]/li' ) as $li ) {
            $link = $li->getElementsByTagName( 'a' )->item( 0 );

            $this->assertNotNull( $link, 'Every tab has a link.' );
            $this->assertSame(
                'is-active' === $li->getAttribute( 'class' ),
                'page' === $link->getAttribute( 'aria-current' ),
                'The class and aria-current always go together.'
            );

            if ( 'is-active' === $li->getAttribute( 'class' ) ) {
                $active[] = trim( $link->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMNode property.
            }
        }

        return $active;
    }

    public function test_the_products_tab_is_active_on_the_store_page(): void {
        $this->assertSame( [ 'Products' ], $this->active_tabs( $this->render_header() ) );
    }

    public function test_the_terms_tab_is_active_on_the_terms_page(): void {
        $this->assertSame( [ 'Terms and Conditions' ], $this->active_tabs( $this->render_header( true ) ) );
    }

    public function test_an_extension_tab_is_active_when_the_filter_returns_its_key(): void {
        $add_tab = static function ( $tabs ) {
            $tabs['2024'] = [
                'title' => 'Archive 2024',
                'url'   => 'https://example.org/archive-2024/',
            ];

            return $tabs;
        };
        $current = static function () {
            return '2024';
        };

        add_filter( 'dokan_store_tabs', $add_tab );
        add_filter( 'dokan_current_store_tab', $current );

        $active = $this->active_tabs( $this->render_header() );

        remove_filter( 'dokan_store_tabs', $add_tab );
        remove_filter( 'dokan_current_store_tab', $current );

        // A numeric key becomes an int in the array; it still matches.
        $this->assertSame( [ 'Archive 2024' ], $active );
    }

    public function test_no_tab_is_active_when_the_store_page_is_not_viewed(): void {
        $this->assertSame( [], $this->active_tabs( $this->render_header( false, false ) ) );
    }

    /**
     * Renders from the built assets/blocks; run `npm run build:blocks` first.
     *
     * @group blocks
     */
    public function test_the_store_tabs_block_marks_a_numeric_key_tab(): void {
        $seller_id = $this->factory()->seller->create();
        $add_tab   = static function ( $tabs ) {
            $tabs['2024'] = [
                'title' => 'Archive 2024',
                'url'   => 'https://example.org/archive-2024/',
            ];

            return $tabs;
        };
        $current   = static function () {
            return '2024';
        };

        add_filter( 'dokan_store_tabs', $add_tab );
        add_filter( 'dokan_current_store_tab', $current );
        set_query_var( $this->store_var, get_user_by( 'id', $seller_id )->user_nicename );

        $html = render_block(
            [
                'blockName'    => 'dokan/store-tabs',
                'attrs'        => [],
                'innerBlocks'  => [],
                'innerHTML'    => '',
                'innerContent' => [],
            ]
        );

        $this->assertMatchesRegularExpression( '#<li class="dokan-store-tab dokan-store-tab--2024 is-active"><a href="[^"]*" aria-current="page">#', $html );
        $this->assertStringNotContainsString( 'dokan-store-tab--products is-active', $html );
    }
}

<?php

namespace WeDevs\Dokan\Test;

use WeDevs\Dokan\Core;

/**
 * @group core-feature
 */
class StoreDocumentTitleTest extends DokanTestCase {

    public function test_store_page_shows_the_store_name() {
        $this->visit_store( $this->create_vendor() );

        $expected = [
            'title' => 'Tom & Jerry',
            'page'  => 'Page 2',
            'site'  => 'Site',
        ];

        $this->assertSame( $expected, $this->get_title_parts() );
    }

    public function test_store_tab_is_shown_after_the_store_name() {
        update_option( 'dokan_general', [ 'seller_enable_terms_and_conditions' => 'on' ] );

        $vendor_id = $this->create_vendor();
        update_user_meta( $vendor_id, 'dokan_profile_settings', array_merge( dokan_get_store_info( $vendor_id ), [ 'enable_tnc' => 'on' ] ) );
        $this->visit_store( $vendor_id, true );

        $expected = [
            'title' => 'Tom & Jerry',
            'tab'   => 'Terms and Conditions',
            'page'  => 'Page 2',
            'site'  => 'Site',
        ];

        $this->assertSame( $expected, $this->get_title_parts() );
    }

    public function test_hidden_store_tab_is_not_shown() {
        // Terms and Conditions is off, so the tab has no URL.
        $this->visit_store( $this->create_vendor(), true );

        $this->assertArrayNotHasKey( 'tab', $this->get_title_parts() );
    }

    public function test_tab_added_by_an_extension_is_shown() {
        $this->visit_store( $this->create_vendor() );

        add_filter( 'dokan_current_store_tab', fn() => 'reviews' );
        add_filter( 'dokan_store_tabs', [ $this, 'add_reviews_tab' ] );

        $this->assertSame( 'Reviews', $this->get_title_parts()['tab'] );
    }

    public function test_other_pages_are_not_changed() {
        $this->assertSame( $this->get_default_parts(), $this->get_title_parts() );
    }

    /**
     * Add a Reviews tab, the way Dokan Pro does.
     *
     * @param array $tabs Store tabs.
     *
     * @return array
     */
    public function add_reviews_tab( $tabs ) {
        $tabs['reviews'] = [
            'title' => 'Reviews',
            'url'   => 'https://example.org/store/tom/reviews/',
        ];

        return $tabs;
    }

    /**
     * Create a vendor named "Tom & Jerry".
     *
     * @return int Vendor id.
     */
    protected function create_vendor(): int {
        return $this->factory()->seller->create( [ 'shopname' => 'Tom & Jerry' ] );
    }

    /**
     * Open the vendor's store page, optionally on the Terms and Conditions tab.
     *
     * @param int  $vendor_id Vendor id.
     * @param bool $toc       Whether the Terms and Conditions tab is open.
     *
     * @return void
     */
    protected function visit_store( int $vendor_id, bool $toc = false ) {
        set_query_var( dokan_get_option( 'custom_store_url', 'dokan_general', 'store' ), get_userdata( $vendor_id )->user_nicename );
        set_query_var( 'author', $vendor_id );
        set_query_var( 'toc', $toc ? 'true' : '' );
    }

    /**
     * Title parts WordPress passes to `document_title_parts`.
     *
     * @return array
     */
    protected function get_default_parts(): array {
        return [
            'title' => 'Page title',
            'page'  => 'Page 2',
            'site'  => 'Site',
        ];
    }

    /**
     * Run the default title parts through the filter.
     *
     * @return array
     */
    protected function get_title_parts(): array {
        return ( new Core() )->store_document_title_parts( $this->get_default_parts() );
    }
}

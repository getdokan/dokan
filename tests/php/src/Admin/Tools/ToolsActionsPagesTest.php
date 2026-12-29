<?php

namespace WeDevs\Dokan\Test\Admin\Tools;

use WeDevs\Dokan\Admin\Tools\ToolsActions;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * Covers the page check and the Regenerate action of the admin Tools screen.
 *
 * @since DOKAN_SINCE
 *
 * @group tools
 *
 * @covers \WeDevs\Dokan\Admin\Tools\ToolsActions
 */
class ToolsActionsPagesTest extends DokanTestCase {

    /**
     * Service under test.
     *
     * @var ToolsActions
     */
    protected $tools;

    public function setUp(): void {
        parent::setUp();

        $this->tools = new ToolsActions();
        $this->tools->create_default_pages();
    }

    private function tracked_id( string $key ): int {
        return (int) dokan_get_option( $key, 'dokan_pages', 0 );
    }

    private function all_exist(): string {
        return $this->tools->check_all_dokan_pages_exists()['all_pages_exists'];
    }

    private function count_pages(): int {
        return count(
            get_posts(
                [
                    'post_type'   => 'page',
                    'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future', 'trash' ],
                    'numberposts' => -1,
                    'fields'      => 'ids',
                ]
            )
        );
    }

    /**
     * Free the store listing slot and slug, then put another page on the slug.
     *
     * @param array $args Page fields.
     *
     * @return int
     */
    private function replace_store_listing_with( array $args ): int {
        wp_delete_post( $this->tracked_id( 'store_listing' ), true );

        return self::factory()->post->create(
            array_merge(
                [
                    'post_type'   => 'page',
                    'post_status' => 'publish',
                    'post_name'   => 'store-listing',
                ],
                $args
            )
        );
    }

    public function test_check_does_not_depend_on_the_created_flag() {
        update_option( 'dokan_pages_created', 0 );

        $this->assertSame( '1', $this->all_exist() );
    }

    public function test_check_reports_missing_when_no_page_is_tracked() {
        dokan_save_legacy_settings_section( 'dokan_pages', [] );
        delete_option( 'dokan_admin_settings' );
        delete_option( 'dokan_pages' );
        update_option( 'dokan_pages_created', 1 );

        $this->assertSame( '0', $this->all_exist() );
    }

    public function data_unavailable_page(): array {
        return [
            'trashed' => [
                static function ( $id ) {
                    wp_trash_post( $id );
                },
            ],
            'deleted' => [
                static function ( $id ) {
                    wp_delete_post( $id, true );
                },
            ],
            'draft'   => [
                static function ( $id ) {
                    wp_update_post(
                        [
                            'ID'          => $id,
                            'post_status' => 'draft',
                        ]
                    );
                },
            ],
        ];
    }

    /**
     * @dataProvider data_unavailable_page
     */
    public function test_regenerate_restores_only_the_unavailable_page( callable $remove ) {
        $old_id    = $this->tracked_id( 'vendor_onboarding' );
        $dashboard = $this->tracked_id( 'dashboard' );

        $remove( $old_id );
        $this->assertSame( '0', $this->all_exist() );

        $before = $this->count_pages();
        $this->tools->create_default_pages();

        $new_id = $this->tracked_id( 'vendor_onboarding' );
        $this->assertNotSame( $old_id, $new_id );
        $this->assertSame( 'publish', get_post_status( $new_id ) );
        $this->assertSame( '[dokan-vendor-onboarding-registration]', get_post( $new_id )->post_content );
        $this->assertSame( $dashboard, $this->tracked_id( 'dashboard' ) );
        $this->assertSame( $before + 1, $this->count_pages() );
        $this->assertSame( '1', $this->all_exist() );

        $this->tools->create_default_pages();
        $this->assertSame( $before + 1, $this->count_pages(), 'A second run must not duplicate pages.' );
    }

    public function test_a_page_with_only_the_slug_is_not_adopted() {
        $other_id = $this->replace_store_listing_with( [ 'post_content' => 'Our shops around the world.' ] );

        $this->tools->create_default_pages();

        $new_id = $this->tracked_id( 'store_listing' );
        $this->assertNotSame( $other_id, $new_id );
        $this->assertSame( '[dokan-stores]', get_post( $new_id )->post_content );
        $this->assertSame( 'Our shops around the world.', get_post( $other_id )->post_content );
        $this->assertSame( '1', $this->all_exist() );
    }

    public function test_an_unpublished_page_on_the_slug_is_not_adopted() {
        $draft_id = $this->replace_store_listing_with(
            [
                'post_content' => '[dokan-stores]',
                'post_status'  => 'draft',
            ]
        );

        $this->tools->create_default_pages();

        $this->assertNotSame( $draft_id, $this->tracked_id( 'store_listing' ) );
        $this->assertSame( 'draft', get_post_status( $draft_id ) );
        $this->assertSame( '1', $this->all_exist() );
    }

    public function data_store_listing_content(): array {
        return [
            'shortcode with attributes' => [ 'Intro [dokan-stores per_page="5"]' ],
            'store list block'          => [ '<!-- wp:dokan/store-list /-->' ],
            'store listing pattern'     => [ '<!-- wp:pattern {"slug":"dokan/store-listing-default"} /-->' ],
        ];
    }

    /**
     * @dataProvider data_store_listing_content
     */
    public function test_a_page_that_lists_stores_is_adopted_unchanged( string $content ) {
        $page_id = $this->replace_store_listing_with( [ 'post_content' => $content ] );
        $before  = $this->count_pages();

        $this->tools->create_default_pages();

        $this->assertSame( $page_id, $this->tracked_id( 'store_listing' ) );
        $this->assertSame( $content, get_post( $page_id )->post_content );
        $this->assertSame( $before, $this->count_pages() );
    }

    public function test_a_page_the_admin_selected_is_kept_whatever_it_contains() {
        $page_id = self::factory()->post->create(
            [
                'post_type'    => 'page',
                'post_status'  => 'publish',
                'post_content' => 'Built with a page builder.',
            ]
        );

        $pages                  = get_option( 'dokan_pages' );
        $pages['store_listing'] = $page_id;
        dokan_save_legacy_settings_section( 'dokan_pages', $pages );

        $this->assertSame( '1', $this->all_exist() );
        $this->tools->create_default_pages();
        $this->assertSame( $page_id, $this->tracked_id( 'store_listing' ) );
    }
}

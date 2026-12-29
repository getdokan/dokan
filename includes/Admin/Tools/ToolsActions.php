<?php

namespace WeDevs\Dokan\Admin\Tools;

/**
 * Shared service hosting the free admin Tools actions.
 *
 * The same logic backs both the REST controller (React dashboard) and the AJAX
 * handlers (legacy Vue admin), so a tool behaves identically across both UIs.
 *
 * @since 5.0.9
 */
class ToolsActions {

    /**
     * Default Dokan pages the "Installation Guide" tool ensures exist.
     *
     * @since 5.0.9
     *
     * @return array<int, array<string, string>>
     */
    protected function get_default_pages(): array {
        return [
            [
                'post_title' => __( 'Dashboard', 'dokan-lite' ),
                'slug'       => 'dashboard',
                'page_id'    => 'dashboard',
                'content'    => '[dokan-dashboard]',
            ],
            [
                'post_title' => __( 'Store List', 'dokan-lite' ),
                'slug'       => 'store-listing',
                'page_id'    => 'store_listing',
                'content'    => '[dokan-stores]',
            ],
            [
                'post_title' => __( 'My Orders', 'dokan-lite' ),
                'slug'       => 'my-orders',
                'page_id'    => 'my_orders',
                'content'    => '[dokan-my-orders]',
            ],
            [
                'post_title' => __( 'Vendor Onboarding', 'dokan-lite' ),
                'slug'       => 'vendor-onboarding',
                'page_id'    => 'vendor_onboarding',
                'content'    => '[dokan-vendor-onboarding-registration]',
            ],
        ];
    }

    /**
     * Create any missing Dokan default pages.
     *
     * Unlike the installer (which bails once `dokan_pages_created` is set), this
     * recreates only the pages that are actually missing, so an admin can recover
     * an accidentally-deleted page from the Tools screen at any time.
     *
     * @since 5.0.9
     *
     * @return array
     */
    public function create_default_pages() {
        $dokan_pages = get_option( 'dokan_pages', [] );
        $dokan_pages = is_array( $dokan_pages ) ? $dokan_pages : [];

        foreach ( $this->get_default_pages() as $page ) {
            $existing_id = isset( $dokan_pages[ $page['page_id'] ] ) ? absint( $dokan_pages[ $page['page_id'] ] ) : 0;

            // Already tracked and still published; nothing to do.
            if ( $this->is_published_page( $existing_id ) ) {
                continue;
            }

            // A published page on the same slug that already does the job; adopt it instead of duplicating.
            $existing_page = get_page_by_path( $page['slug'] );
            if ( $existing_page && $this->is_published_page( $existing_page->ID ) && $this->has_page_content( $existing_page, $page ) ) {
                $dokan_pages[ $page['page_id'] ] = $existing_page->ID;
                continue;
            }

            $page_id = wp_insert_post(
                [
                    'post_title'     => $page['post_title'],
                    'post_name'      => $page['slug'],
                    'post_content'   => $page['content'],
                    'post_status'    => 'publish',
                    'post_type'      => 'page',
                    'comment_status' => 'closed',
                ]
            );

            if ( $page_id && ! is_wp_error( $page_id ) ) {
                $dokan_pages[ $page['page_id'] ] = $page_id;
            }
        }

        dokan_save_legacy_settings_section( 'dokan_pages', $dokan_pages );
        update_option( 'dokan_pages_created', 1 );
        flush_rewrite_rules();

        return [
            'message' => __( 'All the default pages has been created!', 'dokan-lite' ),
        ];
    }

    /**
     * Whether every Dokan default page is set and published.
     *
     * @since 5.0.9
     * @since DOKAN_SINCE Checks the pages themselves instead of the `dokan_pages_created` flag.
     *
     * @return array
     */
    public function check_all_dokan_pages_exists() {
        $dokan_pages = get_option( 'dokan_pages', [] );
        $all_exist   = true;

        foreach ( $this->get_default_pages() as $page ) {
            if ( ! $this->is_published_page( absint( $dokan_pages[ $page['page_id'] ] ?? 0 ) ) ) {
                $all_exist = false;
                break;
            }
        }

        return [
            'all_pages_exists' => $all_exist ? '1' : '0',
        ];
    }

    /**
     * Whether the ID belongs to a published page.
     *
     * @since DOKAN_SINCE
     *
     * @param int $page_id Page ID.
     *
     * @return bool
     */
    private function is_published_page( int $page_id ): bool {
        // An ID of 0 would make the post functions fall back to the current global post.
        return $page_id > 0 && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id );
    }

    /**
     * Whether a page holds the shortcode of a default page, or a block that replaces it.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_Post              $post Page to look into.
     * @param array<string, string> $page Default page definition.
     *
     * @return bool
     */
    private function has_page_content( \WP_Post $post, array $page ): bool {
        // Without the closing bracket, so a shortcode with attributes matches too.
        if ( false !== strpos( $post->post_content, rtrim( $page['content'], ']' ) ) ) {
            return true;
        }

        // Only the store listing has a block equivalent; same markers as dokan_is_store_listing().
        return 'store_listing' === $page['page_id']
            && (
                has_block( 'dokan/store-list', $post )
                || false !== strpos( $post->post_content, 'wp:pattern {"slug":"dokan/store-listing' )
            );
    }

    /**
     * Clear all Dokan-related caches (transients + object cache).
     *
     * Removes Dokan's DB transients (cached data, group version markers and their
     * timeouts) so installs without a persistent object cache are trimmed, then
     * flushes the object cache so data held in a persistent backend (Redis/Memcached)
     * is rebuilt on demand.
     *
     * @since 5.0.9
     *
     * @return array
     */
    public function clear_dokan_caches() {
        global $wpdb;

        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_dokan_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_dokan_' ) . '%'
            )
        );

        wp_cache_flush();

        /**
         * Fires after all Dokan caches have been cleared from the admin Tools page.
         *
         * @since 5.0.9
         */
        do_action( 'dokan_caches_cleared' );

        return [
            'process' => 'success',
            'message' => __( 'Dokan caches have been cleared successfully.', 'dokan-lite' ),
        ];
    }

    /**
     * Queue the pending Dokan data updates, the same ones the update notice runs.
     *
     * @since 5.4.0
     *
     * @return array
     */
    public function run_db_updater() {
        $upgrades = dokan()->upgrades;

        if ( $upgrades->has_ongoing_process() ) {
            return [
                'message' => __( 'A Dokan data update is already running in the background.', 'dokan-lite' ),
            ];
        }

        if ( ! $upgrades->can_start_update() ) {
            return [
                'message' => __( 'Dokan data is already up to date.', 'dokan-lite' ),
            ];
        }

        $upgrades->do_upgrade();

        return [
            'message' => __( 'Dokan data update started in the background. The update notice shows its progress.', 'dokan-lite' ),
        ];
    }
}

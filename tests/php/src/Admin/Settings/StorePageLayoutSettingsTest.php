<?php

namespace WeDevs\Dokan\Test\Admin\Settings;

use WeDevs\Dokan\Admin\Settings\Migration\BridgeBootstrap;
use WeDevs\Dokan\Admin\Settings\Migration\LegacyMirror;
use WeDevs\Dokan\Admin\Settings\Migration\LegacySettingsBridge;
use WeDevs\Dokan\Admin\Settings\Repository\LegacySettingsRepository;
use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepository;
use WeDevs\Dokan\Admin\Settings\Schema\SettingsRegistry;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * Store page layout settings share their values with the Customizer.
 *
 * @group admin-settings
 */
class StorePageLayoutSettingsTest extends DokanTestCase {

    /**
     * @var string
     */
    private $theme_mods;

    public function set_up() {
        parent::set_up();

        $this->theme_mods = 'theme_mods_' . get_option( 'stylesheet' );

        $this->flush();
        dokan_get_container()->get( SettingsRepository::class )->replace( [] );
        delete_option( 'dokan_appearance' );
        delete_option( $this->theme_mods );
        delete_option( LegacyMirror::SNAPSHOT_KEY );
        $this->flush();

        $container = dokan_get_container();
        $container->get( BridgeBootstrap::class )->register_overlay_filters();
        $container->get( LegacyMirror::class )->register_write_listeners();
    }

    public function tear_down() {
        dokan_get_container()->get( SettingsRepository::class )->replace( [] );
        delete_option( 'dokan_appearance' );
        delete_option( $this->theme_mods );
        delete_option( LegacyMirror::SNAPSHOT_KEY );
        $this->flush();

        parent::tear_down();
    }

    /**
     * Drop the option caches and the container's in-request snapshots.
     *
     * @return void
     */
    private function flush(): void {
        foreach ( [ 'dokan_admin_settings', 'dokan_appearance', $this->theme_mods, 'alloptions', 'notoptions' ] as $key ) {
            wp_cache_delete( $key, 'options' );
        }

        $container = dokan_get_container();
        $container->get( SettingsRepository::class )->flush_cache();
        $container->get( LegacySettingsRepository::class )->flush_cache( null );
        $container->get( LegacySettingsBridge::class )->flush_cache();
    }

    /**
     * Write an option row without firing option hooks, as a site saved before this change would have it.
     *
     * @param string $option Option name.
     * @param mixed  $value  Value.
     *
     * @return void
     */
    private function write_raw_row( string $option, $value ): void {
        global $wpdb;

        $wpdb->replace(
            $wpdb->options,
            [
                'option_name'  => $option,
                'option_value' => maybe_serialize( $value ),
                'autoload'     => 'yes',
            ]
        );
        $this->flush();
    }

    /**
     * A processed settings element by id.
     *
     * @param string $id Element id.
     *
     * @return array|null
     */
    private function element( string $id ): ?array {
        foreach ( ( new SettingsRegistry() )->get_schema( true ) as $element ) {
            if ( ( $element['id'] ?? '' ) === $id ) {
                return $element;
            }
        }

        return null;
    }

    public function test_sidebar_position_starts_from_the_current_theme_mod(): void {
        // A site set to "right" in the Customizer before the update.
        $this->write_raw_row( $this->theme_mods, [ 'store_layout' => 'right' ] );

        $this->assertSame( 'right', $this->element( 'store_sidebar_position' )['value'] );
        $this->assertSame( 'right', get_theme_mod( 'store_layout', 'left' ), 'The store page is unchanged until the setting is saved.' );
    }

    public function test_saving_the_sidebar_position_updates_the_customizer_value(): void {
        dokan_get_container()->get( SettingsRepository::class )->update( [ 'store_sidebar_position' => 'full' ] );
        $this->flush();

        $this->assertSame( 'full', get_theme_mod( 'store_layout', 'left' ) );
    }

    public function test_a_customizer_change_shows_in_dokan_settings(): void {
        dokan_get_container()->get( SettingsRepository::class )->update( [ 'store_sidebar_position' => 'left' ] );

        set_theme_mod( 'store_layout', 'right' );
        $this->flush();

        $this->assertSame( 'right', $this->element( 'store_sidebar_position' )['value'] );
        $this->assertSame( 'right', get_theme_mod( 'store_layout', 'left' ) );
    }

    public function test_saving_hide_product_filter_writes_the_customizer_value(): void {
        dokan_get_container()->get( SettingsRepository::class )->update( [ 'store_hide_product_filter' => 'on' ] );
        $this->flush();

        $store_products = dokan_get_option( 'store_products', 'dokan_appearance', [] );

        $this->assertSame( 'hide_product_filter', $store_products['hide_product_filter'] ?? null );
    }

    public function test_hide_product_filter_follows_a_customizer_save(): void {
        dokan_get_container()->get( SettingsRepository::class )->update( [ 'store_hide_product_filter' => 'off' ] );

        // The Customizer saves the whole option with the ticked control's id as the value.
        $appearance = get_option( 'dokan_appearance', [] );
        $appearance['store_products']['hide_product_filter'] = 'hide_product_filter';
        update_option( 'dokan_appearance', $appearance );
        $this->flush();

        $this->assertSame( 'on', $this->element( 'store_hide_product_filter' )['value'] );
    }

    public function test_never_saved_sites_keep_the_product_filter(): void {
        $this->assertSame( 'off', $this->element( 'store_hide_product_filter' )['value'] );
    }

    public function test_lazy_display_and_link_are_resolved_for_the_ui(): void {
        $calls  = 0;
        $inject = static function ( array $elements ) use ( &$calls ): array {
            $elements[] = [
                'id'         => 'lazy_notice',
                'type'       => 'field',
                'variant'    => 'info',
                'section_id' => 'store_page_layout_section',
                'display'    => static function () use ( &$calls ) {
                    ++$calls;
                    return false;
                },
                'link_url'   => static function () {
                    return 'https://example.org/store/acme/';
                },
            ];

            return $elements;
        };
        add_filter( 'dokan_get_admin_settings_schema', $inject );

        $this->flush();
        dokan_get_container()->get( LegacySettingsBridge::class )->get_mapping();
        $this->assertSame( 0, $calls, 'The front-end bridge never runs the closures.' );

        try {
            $notice = $this->element( 'lazy_notice' );
        } finally {
            remove_filter( 'dokan_get_admin_settings_schema', $inject );
        }

        $this->assertFalse( $notice['display'] );
        $this->assertSame( 'https://example.org/store/acme/', $notice['link_url'] );
    }

    public function test_the_layout_section_shows_on_a_classic_theme(): void {
        $this->assertFalse( wp_is_block_theme(), 'The test theme is a classic theme.' );
        $this->assertTrue( $this->element( 'store_page_layout_section' )['display'] );
    }

    public function test_a_theme_switch_adopts_the_new_themes_own_sidebar_position(): void {
        $repo     = dokan_get_container()->get( SettingsRepository::class );
        $previous = get_option( 'stylesheet' );
        $other    = 'dokan-test-other-theme';

        $repo->update( [ 'store_sidebar_position' => 'full' ] );
        $this->write_raw_row( 'theme_mods_' . $other, [ 'store_layout' => 'left' ] );

        update_option( 'stylesheet', $other );
        dokan()->customizer->adopt_store_layout_of_new_theme();
        $adopted = $repo->get( 'store_sidebar_position' );
        $old_row = get_option( $this->theme_mods );
        update_option( 'stylesheet', $previous );
        delete_option( 'theme_mods_' . $other );

        $this->assertSame( 'left', $adopted );
        $this->assertSame( 'full', $old_row['store_layout'] ?? null, 'The previous theme keeps its own value.' );
        $this->assertNotFalse( has_action( 'switch_theme', [ dokan()->customizer, 'adopt_store_layout_of_new_theme' ] ) );
    }

    public function test_a_theme_without_a_saved_position_keeps_the_shared_value(): void {
        $repo     = dokan_get_container()->get( SettingsRepository::class );
        $previous = get_option( 'stylesheet' );

        $repo->update( [ 'store_sidebar_position' => 'right' ] );

        update_option( 'stylesheet', 'dokan-test-empty-theme' );
        dokan()->customizer->adopt_store_layout_of_new_theme();
        update_option( 'stylesheet', $previous );

        $this->assertSame( 'right', $repo->get( 'store_sidebar_position' ) );
    }

    public function test_the_layout_section_hides_when_store_pages_use_the_block_template(): void {
        add_filter( 'dokan_use_store_block_template', '__return_true' );
        $section = $this->element( 'store_page_layout_section' );
        remove_filter( 'dokan_use_store_block_template', '__return_true' );

        $this->assertFalse( $section['display'] );
    }

    public function test_the_preview_link_opens_a_vendor_store(): void {
        $this->factory()->seller->create();
        $preview = $this->element( 'store_page_preview' );

        $this->assertTrue( $preview['display'] );

        // The first seller by ID, which may be one an earlier test left behind.
        $slug   = basename( untrailingslashit( (string) $preview['link_url'] ) );
        $seller = get_user_by( 'slug', $slug );

        $this->assertNotFalse( $seller );
        $this->assertSame( dokan_get_store_url( $seller->ID ), $preview['link_url'] );
        $this->assertTrue( dokan_is_user_seller( $seller->ID ) );
    }

    public function test_a_customizer_theme_preview_keeps_mapping_the_active_theme(): void {
        global $wp_customize;

        $previous_manager = $wp_customize;
        $active           = get_option( 'stylesheet' );
        $preview          = static function () {
            return 'dokan-test-preview-theme';
        };

        require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
        $wp_customize = new \WP_Customize_Manager( [ 'theme' => 'dokan-test-preview-theme' ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulates a theme preview.
        add_filter( 'pre_option_stylesheet', $preview );

        try {
            $this->flush();
            $option = dokan_get_container()->get( LegacySettingsBridge::class )->get_mapping()['store_sidebar_position']['option'] ?? '';
        } finally {
            remove_filter( 'pre_option_stylesheet', $preview );
            $wp_customize = $previous_manager; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
            $this->flush();
        }

        $this->assertSame( 'theme_mods_' . $active, $option );
    }

    public function test_an_invalid_saved_layout_reads_as_left(): void {
        $this->write_raw_row( $this->theme_mods, [ 'store_layout' => 'center' ] );

        $this->assertSame( 'left', $this->element( 'store_sidebar_position' )['value'] );
    }

    public function test_a_layout_published_with_activate_and_publish_is_kept(): void {
        foreach ( [ 'twentytwentyfour', 'twentytwentyfive' ] as $theme ) {
            if ( ! wp_get_theme( $theme )->exists() ) {
                $this->markTestSkipped( "$theme is not installed." );
            }
        }

        $original = get_stylesheet();
        $repo     = dokan_get_container()->get( SettingsRepository::class );

        try {
            // Theme A is on "right"; theme B saved "left" long ago.
            switch_theme( 'twentytwentyfour' );
            $repo->update( [ 'store_sidebar_position' => 'right' ] );
            $this->write_raw_row( 'theme_mods_twentytwentyfive', [ 'store_layout' => 'left' ] );

            // Activate & Publish: core switches the theme, then saves the previewed theme mods.
            switch_theme( 'twentytwentyfive' );
            set_theme_mod( 'store_layout', 'right' );

            $this->flush();
            dokan_get_container()->get( LegacyMirror::class )->maybe_reconcile();
            $this->flush();

            $flat     = $repo->get( 'store_sidebar_position' );
            $theme_mod = get_theme_mod( 'store_layout' );
        } finally {
            switch_theme( $original );
            delete_option( 'theme_mods_twentytwentyfour' );
            delete_option( 'theme_mods_twentytwentyfive' );
            $this->flush();
        }

        $this->assertSame( 'right', $flat );
        $this->assertSame( 'right', $theme_mod );
    }
}

<?php

namespace WeDevs\Dokan\Admin\ProPreview;

use WeDevs\Dokan\Contracts\Hookable;

/**
 * Shows Dokan Pro features as previews in Dokan Lite's admin, with a way to upgrade.
 *
 * Nothing here runs when Dokan Pro is active.
 *
 * @since DOKAN_SINCE
 */
class Hooks implements Hookable {

    /**
     * Script and style handle.
     *
     * @since DOKAN_SINCE
     *
     * @var string
     */
    public const SCRIPT_HANDLE = 'dokan-pro-preview';

    /**
     * Query argument that opens the popup of a menu item after a page load.
     *
     * @since DOKAN_SINCE
     *
     * @var string
     */
    public const QUERY_ARG = 'dokan_pro_preview';

    /**
     * Register hooks.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'dokan_rest_admin_settings_response', [ $this, 'add_settings_previews' ] );
        add_action( 'admin_menu', [ $this, 'add_menu_items' ], 30 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ], 5 );
    }

    /**
     * Adds the previews to what the settings screen shows.
     *
     * They are added to the response and not to the schema, so a save never sees them and nothing is stored.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $elements Flat list of settings elements.
     *
     * @return mixed
     */
    public function add_settings_previews( $elements ) {
        if ( ! is_array( $elements ) || dokan()->is_pro_exists() ) {
            return $elements;
        }

        $campaign = Campaign::current();
        $features = Catalog::features();
        $pages    = wp_list_pluck( wp_list_filter( $features, [ 'kind' => 'page' ] ), 'docs', 'subpage_id' );
        $ids      = $this->get_element_ids( $elements );

        foreach ( Catalog::shells() as $shell ) {
            if ( in_array( $shell['id'], $ids, true ) ) {
                continue;
            }

            if ( isset( $pages[ $shell['id'] ] ) ) {
                // The docs icon sits at the top right of the page, like on Dokan's own pages.
                $shell['doc_link'] = $this->get_docs_url( $pages[ $shell['id'] ] );
            }

            $elements[] = $shell;
        }

        foreach ( $features as $feature ) {
            $position = count( $elements );

            if ( isset( $feature['after'] ) ) {
                $found = array_search( $feature['after'], $this->get_element_ids( $elements ), true );

                // The setting it follows is gone: show nothing instead of a preview in the wrong place.
                if ( false === $found ) {
                    continue;
                }

                $position = $found + 1;
            }

            array_splice( $elements, $position, 0, $this->get_feature_elements( $feature, $campaign ) );
        }

        return $elements;
    }

    /**
     * Adds Refunds and Reports to the Dokan menu, right after Vendors, where Dokan Pro has them.
     *
     * Runs after LegacySwitcher rebuilds the Dokan submenu, which would otherwise reorder the entries.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function add_menu_items(): void {
        global $submenu;

        if ( dokan()->is_pro_exists() || empty( $submenu['dokan'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $crown = '<svg class="dokan-pro-preview-menu-crown" viewBox="0 0 24 24" aria-hidden="true"><path d="M11.562 3.266a.5.5 0 0 1 .876 0L15.39 8.87a1 1 0 0 0 1.516.294L21.183 5.5a.5.5 0 0 1 .798.519l-2.834 10.246a1 1 0 0 1-.956.734H5.81a1 1 0 0 1-.957-.734L2.02 6.02a.5.5 0 0 1 .798-.519l4.276 3.664a1 1 0 0 0 1.516-.294z"/><path d="M5 21h14"/></svg>';
        $items = [];

        foreach ( Catalog::menu_items() as $id => $item ) {
            $items[] = [
                esc_html( $item['title'] ) . $crown . '<span class="screen-reader-text"> ' . esc_html__( '(available in Dokan Pro)', 'dokan-lite' ) . '</span>',
                'manage_options',
                'admin.php?page=dokan-dashboard&' . self::QUERY_ARG . '=' . $id,
            ];
        }

        $menu     = array_values( $submenu['dokan'] );
        $position = count( $menu );

        foreach ( $menu as $index => $entry ) {
            if ( '#/vendors' === substr( (string) $entry[2], -9 ) ) {
                $position = $index + 1;
            }
        }

        array_splice( $menu, $position, 0, $items );

        $submenu['dokan'] = $menu; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Loads the preview script and style on Dokan's own admin screens.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function enqueue_scripts(): void {
        global $plugin_page;

        if ( dokan()->is_pro_exists() || ! is_string( $plugin_page ) || ! in_array( $plugin_page, [ 'dokan', 'dokan-dashboard' ], true ) ) {
            return;
        }

        $asset_file = DOKAN_DIR . '/assets/js/dokan-pro-preview.asset.php';

        if ( ! file_exists( $asset_file ) ) {
            return;
        }

        $asset    = require $asset_file;
        $campaign = Campaign::current();

        wp_register_script(
            self::SCRIPT_HANDLE,
            DOKAN_PLUGIN_ASSEST . '/js/dokan-pro-preview.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_register_style(
            self::SCRIPT_HANDLE,
            DOKAN_PLUGIN_ASSEST . '/css/dokan-pro-preview.css',
            [],
            $asset['version']
        );

        wp_set_script_translations( self::SCRIPT_HANDLE, 'dokan-lite' );

        wp_add_inline_script(
            self::SCRIPT_HANDLE,
            'window.dokanProPreview = ' . wp_json_encode(
                [
                    'menuItems' => (object) $this->get_menu_items( $campaign ),
                    'campaign'  => $campaign,
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which popup to show.
                    'openItem'  => isset( $_GET[ self::QUERY_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : '',
                ]
            ) . ';',
            'before'
        );

        wp_enqueue_script( self::SCRIPT_HANDLE );
        wp_enqueue_style( self::SCRIPT_HANDLE );
    }

    /**
     * The popups of the menu items, for people who see those items.
     *
     * @since DOKAN_SINCE
     *
     * @param array<string, mixed>|null $campaign The running campaign.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function get_menu_items( ?array $campaign ): array {
        if ( ! current_user_can( 'manage_options' ) ) {
            return [];
        }

        $items = [];

        foreach ( Catalog::menu_items() as $id => $item ) {
            $items[ $id ] = $this->get_display_data( 'menu_' . $id, $item, $campaign );
        }

        return $items;
    }

    /**
     * The settings elements of one feature: its own card when it has no card to join, a group, and the preview.
     *
     * @since DOKAN_SINCE
     *
     * @param array<string, mixed>      $feature  Feature from the catalog.
     * @param array<string, mixed>|null $campaign The running campaign.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function get_feature_elements( array $feature, ?array $campaign ): array {
        $id    = $feature['id'];
        $field = array_merge(
            $this->get_display_data( $id, $feature, $campaign ),
            [
                'id'      => 'pro_preview_' . $id,
                'type'    => 'field',
                'variant' => 'pro_preview_' . $feature['kind'],
            ]
        );

        // A single setting sits in the same card as the settings around it, as it does in Dokan Pro.
        if ( 'setting' === $feature['kind'] ) {
            $field['section_id'] = $feature['section_id'];
            $field['choices']    = $feature['choices'];

            return [ $field ];
        }

        if ( 'page' === $feature['kind'] ) {
            $field['preview_elements'] = $feature['preview'];
        }

        $elements = [];
        $group    = [
            'id'         => 'pro_preview_group_' . $id,
            'type'       => 'fieldgroup',
            'section_id' => $feature['section_id'] ?? 'pro_preview_section_' . $id,
        ];

        if ( isset( $feature['subpage_id'] ) ) {
            $section = [
                'id'         => 'pro_preview_section_' . $id,
                'type'       => 'section',
                'subpage_id' => $feature['subpage_id'],
            ];

            if ( isset( $feature['priority'] ) ) {
                $section['priority'] = $feature['priority'];
            }

            $elements[] = $section;
        }

        $field['field_group_id'] = $group['id'];

        $elements[] = $group;
        $elements[] = $field;

        return $elements;
    }

    /**
     * What the row, card or popup of a feature shows.
     *
     * @since DOKAN_SINCE
     *
     * @param string                    $id       Feature id, also used to tag the upgrade link.
     * @param array<string, mixed>      $item     Feature or menu item from the catalog.
     * @param array<string, mixed>|null $campaign The running campaign.
     *
     * @return array<string, mixed>
     */
    protected function get_display_data( string $id, array $item, ?array $campaign ): array {
        $images = DOKAN_PLUGIN_ASSEST . '/images/pro-preview/';

        return [
            'feature_id'   => $id,
            'title'        => $item['title'],
            'description'  => $item['description'],
            'plan'         => $item['plan'],
            'points'       => $item['points'] ?? [],
            'list_title'   => $item['list_title'] ?? '',
            'methods'      => $item['methods'] ?? [],
            'image_url'    => isset( $item['icon'] ) ? $images . 'icons/' . $item['icon'] . '.svg' : '',
            'picture'      => isset( $item['picture'] ) ? $images . 'pictures/' . $item['picture'] . '.svg' : '',
            'video'        => isset( $item['video'] ) ? [
                'id'     => $item['video'][0],
                'length' => $item['video'][1],
                'cover'  => 'https://i.ytimg.com/vi/' . $item['video'][0] . '/sddefault.jpg',
            ] : null,
            'animation'    => isset( $item['animation'] ) ? [
                'src' => $images . 'animations/' . $item['animation'][0] . '.svg',
                'alt' => $item['animation'][1],
            ] : null,
            'docs_url'     => $this->get_docs_url( $item['docs'] ?? '' ),
            'upgrade_url'  => Campaign::upgrade_url( $id, $campaign ),
            'features_url' => admin_url( 'admin.php?page=dokan-dashboard#/pro-features' ),
        ];
    }

    /**
     * The docs page of a feature, or an empty string when it has none.
     *
     * @since DOKAN_SINCE
     *
     * @param string $docs Last part of the docs address on dokan.co, or a full address.
     *
     * @return string
     */
    protected function get_docs_url( string $docs ): string {
        if ( '' === $docs || 0 === strpos( $docs, 'https://' ) ) {
            return $docs;
        }

        return 'https://dokan.co/docs/wordpress/modules/' . $docs . '/';
    }

    /**
     * The id of every element, in order, so a position found here is a position in the list.
     *
     * @since DOKAN_SINCE
     *
     * @param array<int, mixed> $elements Flat list of settings elements.
     *
     * @return array<int, string>
     */
    protected function get_element_ids( array $elements ): array {
        return array_map(
            static function ( $element ) {
                return is_array( $element ) && isset( $element['id'] ) ? (string) $element['id'] : '';
            },
            array_values( $elements )
        );
    }
}

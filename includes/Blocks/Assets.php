<?php

namespace WeDevs\Dokan\Blocks;

use WeDevs\Dokan\Contracts\Hookable;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Loads the stylesheets, scripts and data Dokan's blocks need.
 *
 * Block rendering is one job and getting the assets to the page is another: the
 * front end, the editor document and the editor's iframed canvas each need a
 * different set, so they live here rather than in the block registry.
 *
 * @since 5.3.7
 */
class Assets implements Hookable {

    /**
     * Register WordPress hooks.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'init', [ $this, 'register_store_listing_registry' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_block_data' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'localize_store_tab_preview' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'localize_store_header_layouts' ] );
        add_action( 'enqueue_block_assets', [ $this, 'enqueue_editor_preview_assets' ] );
        // After Dokan's own asset logic (@10) so store pages keep their enqueue order.
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_front_block_styles' ], 20 );
    }

    /**
     * Register the store listing extension registry.
     *
     * Extensions that draw into the listing register a starter with
     * `window.dokanStoreListing.onRender( fn )`; the block's view script calls
     * them once the markup exists, which is what makes them work inside the
     * editor canvas. Lite owns the object so a Dokan block and an extension
     * script cannot end up with two different copies of it.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function register_store_listing_registry(): void {
        wp_register_script( 'dokan-blocks-store-listing', false, [], DOKAN_PLUGIN_VERSION, true );

        wp_add_inline_script(
            'dokan-blocks-store-listing',
            'window.dokanStoreListing = window.dokanStoreListing || { starters: [], onRender( starter ) { this.starters.push( starter ); } };'
        );
    }

    /**
     * Load the store styles when Dokan blocks are used outside a store page.
     *
     * Store pages already get these through Assets; a page built with store
     * blocks does not, and enqueuing from the render callbacks would print the
     * stylesheets in the footer, after the markup they style.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function enqueue_front_block_styles(): void {
        $post = get_post();

        if ( ! $post instanceof \WP_Post || false === strpos( $post->post_content, '<!-- wp:dokan/' ) ) {
            return;
        }

        self::enqueue_store_assets();
    }

    /**
     * Enqueue the front-end store assets, honouring the same switches as Dokan's own enqueue.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public static function enqueue_store_assets(): void {
        if ( DOKAN_LOAD_STYLE ) {
            wp_enqueue_style( 'dokan-style' );
            wp_enqueue_style( 'dashicons' );

            if ( 'off' === dokan_get_option( 'disable_dokan_fontawesome', 'dokan_appearance', 'off' ) ) {
                wp_enqueue_style( 'dokan-fontawesome' );
            }
        }

        if ( DOKAN_LOAD_SCRIPTS ) {
            wp_enqueue_script( 'dokan-script' );
        }
    }

    /**
     * Load the front-end store styles inside the block editor canvas.
     *
     * Server-side rendered previews come back as bare HTML — the styles the
     * render callbacks enqueue never reach the editor iframe, so the same
     * stylesheets must ride `enqueue_block_assets` for preview parity.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function enqueue_editor_preview_assets(): void {
        if ( ! is_admin() ) {
            return; // The front end loads these through the block render callbacks.
        }

        $this->enqueue_preview_styles();
        $this->enqueue_preview_scripts();
    }

    /**
     * Load the front-end store styles inside the block editor canvas.
     *
     * @since 5.3.7
     *
     * @return void
     */
    protected function enqueue_preview_styles(): void {
        // Star ratings inside store blocks are styled by WooCommerce, which only
        // registers its front-end stylesheet on the front end.
        if ( ! wp_style_is( 'woocommerce-general', 'registered' ) && function_exists( 'WC' ) ) {
            wp_register_style(
                'woocommerce-general',
                WC()->plugin_url() . '/assets/css/woocommerce.css',
                [],
                defined( 'WC_VERSION' ) ? WC_VERSION : null
            );
        }

        /**
         * Front-end stylesheets to load inside the block editor canvas.
         *
         * Store blocks render through Dokan's own templates, and anything those
         * templates hook into — vendor buttons, badges, colour schemes — is
         * styled by the stylesheet that registered it. Extensions add their
         * handles here so their markup previews the way it looks on the store.
         *
         * @since 5.3.7
         *
         * @param string[] $handles Registered style handles.
         */
        $handles = apply_filters(
            'dokan_blocks_editor_preview_styles',
            [ 'dokan-style', 'dokan-fontawesome', 'dashicons', 'woocommerce-general' ]
        );

        foreach ( (array) $handles as $handle ) {
            if ( wp_style_is( $handle, 'registered' ) ) {
                wp_enqueue_style( $handle );
            }
        }

        /**
         * Extra CSS to print inside the block editor canvas.
         *
         * Appearance settings such as the colour scheme are printed inline on
         * `wp_head`, which the editor iframe never runs, so previews fall back to
         * the default palette. Extensions return their front-end CSS here to keep
         * the preview honest.
         *
         * @since 5.3.7
         *
         * @param string $css Inline CSS.
         */
        $inline_css = apply_filters( 'dokan_blocks_editor_preview_inline_css', '' );

        if ( ! empty( $inline_css ) && wp_style_is( 'dokan-style', 'enqueued' ) ) {
            wp_add_inline_style( 'dokan-style', $inline_css );
        }
    }

    /**
     * Load the editor preview scripts for Dokan blocks.
     *
     * Server rendered previews are inert HTML — nothing wires up the filter,
     * sort or layout controls the way the front end does.
     *
     * @since 5.3.7
     *
     * @return void
     */
    protected function enqueue_preview_scripts(): void {
        /**
         * Script handles to load inside the block editor canvas.
         *
         * A script listed here can register a starter with
         * `window.dokanStoreListing.onRender( fn )` to draw into the listing
         * once the block markup exists. Declare `dokan-blocks-store-listing`
         * as a dependency to be sure the registry is there.
         *
         * @since 5.3.7
         *
         * @param string[] $handles Registered script handles.
         */
        $handles = apply_filters(
            'dokan_blocks_editor_preview_scripts',
            $this->get_block_handles( 'dokan/store-filter-bar', 'view_script_handles' )
        );

        // The canvas body class lands after the view script boots, so the registry — the first
        // listing script the canvas runs — tells every script after it where they are.
        wp_add_inline_script( 'dokan-blocks-store-listing', 'window.dokanBlocksEditorPreview = true;', 'before' );

        foreach ( (array) $handles as $handle ) {
            if ( wp_script_is( $handle, 'registered' ) ) {
                wp_enqueue_script( $handle );
            }
        }
    }

    /**
     * Publish server-side listing data the block editor cannot derive on its own.
     *
     * Sort options are filterable and Pro modules add to them, so the inspector
     * has to be told what exists rather than shipping a hardcoded list.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function enqueue_editor_block_data(): void {
        /**
         * Listing data handed to the block editor.
         *
         * @since 5.3.7
         *
         * @param array $data Editor data.
         */
        $data = apply_filters(
            'dokan_blocks_editor_data',
            [
                'sortOptions' => \WeDevs\Dokan\Vendor\StoreListsFilter::sort_by_options(),
                'settings'    => [
                    'openClose' => 'on' === dokan_get_option( 'store_open_close', 'dokan_appearance', 'on' ),
                    'address'   => ! dokan_is_vendor_info_hidden( 'address' ),
                    'phone'     => ! dokan_is_vendor_info_hidden( 'phone' ),
                    // Store categories are a Dokan Pro taxonomy; the control is dead without it.
                    'storeCategory' => taxonomy_exists( 'store_category' ),
                ],
                /**
                 * Filter fields extensions draw into the store filter bar.
                 *
                 * Each entry is `[ 'key' => ..., 'label' => ..., 'placeholder' => ... ]`.
                 * The block offers a text override for every one, stored on its
                 * `filterLabels` attribute under the field's key, which the extension
                 * reads back as it renders the field.
                 *
                 * @since 5.3.7
                 *
                 * @param array[] $fields Extension filter fields.
                 */
                'filterFields' => apply_filters( 'dokan_store_filter_bar_extension_fields', [] ),
            ]
        );

        // Attached to every Dokan block: any of them may be the only one on a page.
        foreach ( [ 'dokan/store-filter-bar', 'dokan/store-list' ] as $block_name ) {
            foreach ( $this->get_block_handles( $block_name, 'editor_script_handles' ) as $handle ) {
                wp_add_inline_script( $handle, 'window.dokanBlocksData = ' . wp_json_encode( $data ) . ';', 'before' );
            }
        }
    }

    /**
     * Hand the Store Tab Content block the tabs its editor preview can show.
     *
     * The tab list is server-side — extensions add tabs through `dokan_store_tabs`
     * — so the editor's Preview tab control cannot know it on its own. Read for
     * the id-less preview store, which is what extensions check to offer their
     * tabs in the editor. Also passes whether the search and sorting bar shows by default.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function localize_store_tab_preview(): void {
        $tabs = [];

        foreach ( dokan_get_store_tabs( 0 ) as $key => $tab ) {
            $tabs[] = [
                'value' => (string) $key,
                'label' => wp_strip_all_tags( (string) ( $tab['title'] ?? $key ) ),
            ];
        }

        // Both blocks list the tabs: one to preview a body, the other to rename and decorate them.
        foreach ( [ 'dokan/store-tab-content', 'dokan/store-tabs' ] as $block_name ) {
            wp_add_inline_script(
                generate_block_asset_handle( $block_name, 'editorScript' ),
                'window.dokanStoreTabPreview = ' . wp_json_encode(
                    [
                        'tabs'              => $tabs,
                        /** This filter is documented in includes/Product/Hooks.php */
                        'showSearchSorting' => ! apply_filters( 'dokan_store_products_filter_hidden', dokan_is_store_product_filter_hidden(), 0 ),
                    ]
                ) . ';',
                'before'
            );
        }
    }

    /**
     * Hand the Store Header block its layout => pattern map and the resolved default.
     *
     * The "Customize this header" control replaces the block with the pattern it
     * renders, which it can only do if it knows which pattern that is.
     *
     * @since 5.3.7
     *
     * @return void
     */
    public function localize_store_header_layouts(): void {
        $layouts = HeaderLayouts::get_layouts();

        wp_add_inline_script(
            generate_block_asset_handle( 'dokan/store-header', 'editorScript' ),
            'window.dokanStoreHeaderLayouts = ' . wp_json_encode(
                [
                    'layouts' => $layouts,
                    'default' => HeaderLayouts::resolve( '', $layouts ),
                ]
            ) . ';',
            'before'
        );
    }

    /**
     * Read a registered block's generated asset handles.
     *
     * @since 5.3.7
     *
     * @param string $block_name Block name.
     * @param string $property   Handle property on the block type.
     *
     * @return string[]
     */
    protected function get_block_handles( string $block_name, string $property ): array {
        $block = \WP_Block_Type_Registry::get_instance()->get_registered( $block_name );

        return $block instanceof \WP_Block_Type ? (array) $block->{$property} : [];
    }
}

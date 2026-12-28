<?php

namespace WeDevs\Dokan\Product\VariableProduct;

use WC_Admin_Meta_Boxes;
use WC_Meta_Box_Product_Data;
use WC_Product_Variable;
use WeDevs\Dokan\Contracts\Hookable;
use WeDevs\Dokan\Utilities\ProductUtil;

defined( 'ABSPATH' ) || exit;

/**
 * Attribute and variation AJAX of the legacy product form.
 *
 * The handlers are registered only when Dokan Lite runs the feature, so a Dokan Pro that still ships it answers alone.
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 */
class Ajax implements Hookable {

    /**
     * Register hooks.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_hooks(): void {
        // Dokan Pro answers ProductUtil::is_variable_product_handled_by_free() on dokan_loaded.
        add_action( 'dokan_loaded', [ $this, 'register_ajax_handlers' ], 20 );
    }

    /**
     * Register the AJAX handlers when Dokan Lite runs vendor variable products.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_ajax_handlers() {
        if ( ! ProductUtil::is_variable_product_handled_by_free() ) {
            return;
        }

        add_action( 'wp_ajax_dokan_get_pre_attribute', [ $this, 'get_attribute_row' ] );
        add_action( 'wp_ajax_dokan_save_attributes', [ $this, 'save_attributes' ] );
        add_action( 'wp_ajax_dokan_load_variations', [ $this, 'load_variations' ] );
        add_action( 'wp_ajax_dokan_add_variation', [ $this, 'add_variation' ] );
        add_action( 'wp_ajax_dokan_link_all_variations', [ $this, 'link_all_variations' ] );
        add_action( 'wp_ajax_dokan_save_variations', [ $this, 'save_variations' ] );
        add_action( 'wp_ajax_dokan_remove_variation', [ $this, 'remove_variations' ] );
        add_action( 'wp_ajax_dokan_bulk_edit_variations', [ $this, 'bulk_edit_variations' ] );
    }

    /**
     * Print the form row of a new attribute.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function get_attribute_row() {
        check_ajax_referer( 'dokan_reviews' );

        if ( ! current_user_can( 'dokandar' ) ) {
            wp_send_json_error( esc_html__( 'You have no permission to do this action', 'dokan-lite' ), 403 );
        }

        global $wc_product_attributes;

        $taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_POST['taxonomy'] ) ) : '';
        $taxonomy = isset( $wc_product_attributes[ $taxonomy ] ) ? $taxonomy : '';

        ob_start();
        dokan_get_template_part(
            'products/edit/html-product-attribute', '', [
                'i'                  => isset( $_POST['i'] ) ? absint( $_POST['i'] ) : 0,
                'thepostid'          => 0,
                'taxonomy'           => $taxonomy,
                'attribute_taxonomy' => $taxonomy ? $wc_product_attributes[ $taxonomy ] : null,
                'attribute_label'    => $taxonomy ? wc_attribute_label( $taxonomy ) : '',
                'attribute'          => [
                    'name'         => $taxonomy,
                    'value'        => '',
                    'is_visible'   => apply_filters( 'dokan_attribute_default_visibility', 1 ), // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                    'is_variation' => apply_filters( 'dokan_attribute_default_is_variation', 0 ), // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                    'is_taxonomy'  => $taxonomy ? 1 : 0,
                ],
                'metabox_class'      => $taxonomy ? [ 'taxonomy', $taxonomy ] : [ '' ],
                'position'           => 0,
            ]
        );

        wp_send_json_success( ob_get_clean() );
    }

    /**
     * Save the attributes of a product.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function save_attributes() {
        check_ajax_referer( 'dokan_reviews' );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

        if ( ! $this->can_edit_product( $post_id ) ) {
            wp_die( -1, 403 );
        }

        $data = [];
        parse_str( isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '', $data ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.

        $attributes = [];

        if ( isset( $data['attribute_names'] ) && is_array( $data['attribute_names'] ) ) {
            $attribute_names  = array_map( 'wc_clean', $data['attribute_names'] );
            $attribute_values = isset( $data['attribute_values'] ) ? (array) $data['attribute_values'] : [];

            foreach ( $attribute_names as $i => $attribute_name ) {
                if ( empty( $attribute_name ) ) {
                    continue;
                }

                $attribute = [
                    'name'         => $attribute_name,
                    'value'        => '',
                    'position'     => absint( $data['attribute_position'][ $i ] ?? 0 ),
                    'is_visible'   => isset( $data['attribute_visibility'][ $i ] ) ? 1 : 0,
                    'is_variation' => isset( $data['attribute_variation'][ $i ] ) ? 1 : 0,
                    'is_taxonomy'  => empty( $data['attribute_is_taxonomy'][ $i ] ) ? 0 : 1,
                ];

                if ( ! $attribute['is_taxonomy'] ) {
                    if ( isset( $attribute_values[ $i ] ) ) {
                        // Custom values are kept as text, separated by WooCommerce's delimiter.
                        $attribute['value']                           = implode( ' ' . WC_DELIMITER . ' ', array_map( 'wc_clean', (array) $attribute_values[ $i ] ) );
                        $attributes[ sanitize_title( $attribute_name ) ] = $attribute;
                    }

                    continue;
                }

                // Only an attribute taxonomy: any other taxonomy would get the vendor's terms.
                if ( ! taxonomy_is_product_attribute( $attribute_name ) ) {
                    continue;
                }

                $values = [];

                if ( is_array( $attribute_values[ $i ] ?? '' ) ) {
                    // A list of values is a list of term slugs, kept as posted: cleaning strips the %xx of a non-Latin slug.
                    $values = ProductUtil::get_allowed_attribute_values( $attribute_name, array_filter( $attribute_values[ $i ], 'is_string' ) );
                } else {
                    $term_names = array_map( 'wc_clean', explode( WC_DELIMITER, (string) ( $attribute_values[ $i ] ?? '' ) ) );

                    // A text attribute posts term names, and a name that is new becomes a term.
                    foreach ( ProductUtil::get_allowed_attribute_values( $attribute_name, $term_names ) as $term_name ) {
                        $term      = '' === $term_name ? false : get_term_by( 'name', $term_name, $attribute_name );
                        $term      = $term || '' === $term_name ? $term : wp_insert_term( $term_name, $attribute_name );

                        if ( $term && ! is_wp_error( $term ) ) {
                            $values[] = (int) ( is_array( $term ) ? $term['term_id'] : $term->term_id );
                        }
                    }
                }

                $values = array_values( array_filter( $values ) );

                wp_set_object_terms( $post_id, $values, $attribute_name );

                if ( ! empty( $values ) ) {
                    $attributes[ sanitize_title( $attribute_name ) ] = $attribute;
                }
            }
        }

        // A predefined attribute the vendor removed gives its values back, so the product leaves their filters.
        foreach ( array_filter( (array) get_post_meta( $post_id, '_product_attributes', true ), 'is_array' ) as $stored ) {
            $stored_name = (string) ( $stored['name'] ?? '' );

            if ( ! empty( $stored['is_taxonomy'] ) && taxonomy_is_product_attribute( $stored_name ) && ! in_array( $stored_name, wp_list_pluck( $attributes, 'name' ), true ) ) {
                wp_set_object_terms( $post_id, [], $stored_name );
            }
        }

        uasort( $attributes, 'wc_product_attribute_uasort_comparison' );
        update_post_meta( $post_id, '_product_attributes', $attributes );

        wp_die();
    }

    /**
     * Print the variation rows of a product.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function load_variations() {
        check_ajax_referer( 'load-variations', 'security' );

        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

        if ( ! $this->can_edit_product( $product_id ) ) {
            wp_die( -1, 403 );
        }

        global $post;

        // The row template and the hooks in it expect the product as the global post, as on the edit screen.
        $post = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $per_page    = ! empty( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 10;
        $parent_data = $this->get_parent_data( $product_id );
        $variations  = get_posts(
            /** This filter is documented in woocommerce/includes/class-wc-ajax.php */
            apply_filters(
                'woocommerce_ajax_admin_get_variations_args',
                [
                    'post_type'      => 'product_variation',
                    'post_status'    => [ 'private', 'publish' ],
                    'posts_per_page' => $per_page,
                    'paged'          => ! empty( $_POST['page'] ) ? absint( $_POST['page'] ) : 1,
                    'orderby'        => [
                        'menu_order' => 'ASC',
                        'ID'         => 'ASC',
                    ],
                    'post_parent'    => $product_id,
                ],
                $product_id
            )
        );

        foreach ( $variations as $loop => $variation ) {
            $this->render_variation_row( $loop, $variation, $parent_data );
        }

        wp_die();
    }

    /**
     * Add a variation to a product and print its row.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function add_variation() {
        check_ajax_referer( 'add-variation', 'security' );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

        if ( ! $this->can_edit_product( $post_id ) ) {
            wp_die( -1, 403 );
        }

        global $post;

        // The row template and the hooks in it expect the product as the global post, as on the edit screen.
        $post = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $variation_id = wp_insert_post(
            [
                'post_title'   => 'Product #' . $post_id . ' Variation',
                'post_content' => '',
                'post_status'  => 'publish',
                'post_author'  => (int) $post->post_author,
                'post_parent'  => $post_id,
                'post_type'    => 'product_variation',
                'menu_order'   => -1,
            ]
        );

        if ( $variation_id && ! is_wp_error( $variation_id ) ) {
            /**
             * Fires after a variation is added from the legacy product form.
             *
             * @since DOKAN_SINCE
             *
             * @param int $variation_id Variation ID.
             */
            do_action( 'dokan_create_product_variation', $variation_id );

            $this->render_variation_row( isset( $_POST['loop'] ) ? absint( $_POST['loop'] ) : 0, get_post( $variation_id ), $this->get_parent_data( $post_id ) );
        }

        wp_die();
    }

    /**
     * Create a variation for every combination of the product's variation attributes.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function link_all_variations() {
        check_ajax_referer( 'link-variations', 'security' );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

        if ( ! $this->can_edit_product( $post_id ) ) {
            wp_die( -1, 403 );
        }

        wc_set_time_limit( 0 );

        // WooCommerce fires product_variation_linked for each variation it creates.
        $relay = static function ( $variation_id ) {
            /**
             * Fires after a variation is created from the product's attributes.
             *
             * @since DOKAN_SINCE
             *
             * @param int $variation_id Variation ID.
             */
            do_action( 'dokan_product_variation_linked', $variation_id );
        };

        add_action( 'product_variation_linked', $relay );

        // Read as a variable product: a vendor who just picked "Variable" has not saved the product type yet.
        $product = new WC_Product_Variable( $post_id );
        $added   = $product->get_data_store()->create_all_product_variations( $product, defined( 'WC_MAX_LINKED_VARIATIONS' ) ? WC_MAX_LINKED_VARIATIONS : 50 );

        remove_action( 'product_variation_linked', $relay );

        // New variations all start at position 0, so number them now or saving a few of them later moves those to the top.
        $product->get_data_store()->sort_all_product_variations( $post_id );
        wc_delete_product_transients( $post_id );

        echo absint( $added );
        wp_die();
    }

    /**
     * Save the variation rows the vendor changed.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function save_variations() {
        check_ajax_referer( 'save-variations', 'security' );

        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

        if ( ! $this->can_edit_product( $product_id ) ) {
            wp_die( -1, 403 );
        }

        // WooCommerce saves each posted row by its own ID, so every row has to be a variation of this product.
        foreach ( array_map( 'absint', (array) wp_unslash( $_POST['variable_post_id'] ?? [] ) ) as $variation_id ) {
            if ( $variation_id && (int) wp_get_post_parent_id( $variation_id ) !== $product_id ) {
                wp_die( -1, 403 );
            }
        }

        $product_type = empty( $_POST['product_type'] ) ? 'simple' : sanitize_title( wp_unslash( $_POST['product_type'] ) );
        $current_type = wp_get_object_terms( $product_id, 'product_type', [ 'fields' => 'slugs' ] );

        // Variations are saved against a variable product, so a type the vendor just picked is stored first.
        if ( is_wp_error( $current_type ) || $product_type !== ( $current_type[0] ?? '' ) ) {
            Hooks::set_product_type( $product_id, $product_type );
        }

        VariationSaver::keep_fields_missing_from_request();

        WC_Admin_Meta_Boxes::$meta_box_errors = [];
        WC_Meta_Box_Product_Data::save_variations( $product_id, get_post( $product_id ) );

        /**
         * Fires after the variation rows of a product are saved from the legacy product form.
         *
         * @since DOKAN_SINCE
         *
         * @param int $product_id Product ID.
         */
        do_action( 'dokan_ajax_save_product_variations', $product_id );

        wc_delete_product_transients( $product_id );

        // WooCommerce collects what it refused, such as a SKU that is taken; the form shows it above the rows.
        if ( WC_Admin_Meta_Boxes::$meta_box_errors ) {
            echo '<div id="dokan_errors" class="dokan-alert dokan-alert-danger">';

            foreach ( WC_Admin_Meta_Boxes::$meta_box_errors as $error ) {
                echo '<p>' . wp_kses_post( $error ) . '</p>';
            }

            echo '</div>';

            // Otherwise WooCommerce stores them and shows them on the next wp-admin page.
            WC_Admin_Meta_Boxes::$meta_box_errors = [];
        }

        wp_die();
    }

    /**
     * Delete variations.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function remove_variations() {
        check_ajax_referer( 'delete-variations', 'security' );

        foreach ( array_map( 'absint', (array) wp_unslash( $_POST['variation_ids'] ?? [] ) ) as $variation_id ) {
            // An orphaned variation has no product to own it, so only a product's own variations are deleted.
            if ( 'product_variation' === get_post_type( $variation_id ) && $this->can_edit_product( (int) wp_get_post_parent_id( $variation_id ) ) ) {
                wp_delete_post( $variation_id );
            }
        }

        wp_die();
    }

    /**
     * Apply a bulk action to the variations of a product.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function bulk_edit_variations() {
        check_ajax_referer( 'bulk-edit-variations', 'security' );

        $product_id  = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        $bulk_action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';

        if ( ! $bulk_action || ! $this->can_edit_product( $product_id ) ) {
            wp_die( -1, 403 );
        }

        $data       = ! empty( $_POST['data'] ) ? array_map( 'wc_clean', (array) wp_unslash( $_POST['data'] ) ) : [];
        $variations = [];

        /**
         * Filters whether a variation bulk action needs the product's variation IDs.
         *
         * @since DOKAN_SINCE
         *
         * @param bool $need_children Whether to load the variation IDs.
         */
        if ( apply_filters( 'dokan_bulk_edit_variations_need_children', true ) ) {
            $variations = get_posts(
                [
                    'post_parent'    => $product_id,
                    'posts_per_page' => -1,
                    'post_type'      => 'product_variation',
                    'fields'         => 'ids',
                    'post_status'    => [ 'publish', 'private' ],
                ]
            );

            // Load the variations and their meta in two queries rather than two per variation.
            _prime_post_caches( $variations, false, true );
        }

        if ( ! $this->run_bulk_action( $bulk_action, $variations, $data ) ) {
            /**
             * Fires for a variation bulk action Dokan Lite does not run itself.
             *
             * @since DOKAN_SINCE
             *
             * @param string $bulk_action Bulk action.
             * @param array  $data        Posted value of the action.
             * @param int    $product_id  Product ID.
             * @param int[]  $variations  Variation IDs.
             */
            do_action( 'dokan_bulk_edit_variations_default', $bulk_action, $data, $product_id, $variations );
        }

        /**
         * Fires after a variation bulk action.
         *
         * @since DOKAN_SINCE
         *
         * @param string $bulk_action Bulk action.
         * @param array  $data        Posted value of the action.
         * @param int    $product_id  Product ID.
         * @param int[]  $variations  Variation IDs.
         */
        do_action( 'dokan_bulk_edit_variations', $bulk_action, $data, $product_id, $variations );

        WC_Product_Variable::sync( $product_id );
        wc_delete_product_transients( $product_id );
        wp_die();
    }

    /**
     * Run a variation bulk action.
     *
     * @since DOKAN_SINCE
     *
     * @param string $bulk_action Bulk action.
     * @param int[]  $variations  Variation IDs.
     * @param array  $data        Posted value of the action.
     *
     * @return bool False when the action is not one of Dokan Lite's.
     */
    protected function run_bulk_action( string $bulk_action, array $variations, array $data ): bool {
        global $wpdb;

        $toggles = [
            'toggle_downloadable' => '_downloadable',
            'toggle_virtual'      => '_virtual',
            'toggle_manage_stock' => '_manage_stock',
        ];
        $metas   = [
            'variable_download_limit'  => '_download_limit',
            'variable_download_expiry' => '_download_expiry',
        ];
        $prices  = [
            'variable_regular_price',
            'variable_sale_price',
            'variable_sale_schedule',
            'variable_regular_price_increase',
            'variable_regular_price_decrease',
            'variable_sale_price_increase',
            'variable_sale_price_decrease',
        ];

        if ( ! isset( $toggles[ $bulk_action ] ) && ! isset( $metas[ $bulk_action ] ) && ! in_array( $bulk_action, array_merge( $prices, [ 'toggle_enabled', 'variable_stock', 'delete_all' ] ), true ) ) {
            return false;
        }

        // Every action but the toggles and "delete all" sets a value the vendor typed.
        $value = $data['value'] ?? null;

        foreach ( $variations as $variation_id ) {
            if ( 'toggle_enabled' === $bulk_action ) {
                // Written straight to the table, as WooCommerce does, so product save hooks do not run once per variation.
                $wpdb->update( $wpdb->posts, [ 'post_status' => 'private' === get_post_status( $variation_id ) ? 'publish' : 'private' ], [ 'ID' => $variation_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                clean_post_cache( $variation_id );
            } elseif ( isset( $toggles[ $bulk_action ] ) ) {
                update_post_meta( $variation_id, $toggles[ $bulk_action ], 'yes' === get_post_meta( $variation_id, $toggles[ $bulk_action ], true ) ? 'no' : 'yes' );
            } elseif ( 'delete_all' === $bulk_action ) {
                if ( 'true' === ( $data['allowed'] ?? '' ) ) {
                    wp_delete_post( $variation_id );
                }
            } elseif ( isset( $metas[ $bulk_action ] ) ) {
                // A prompt the vendor cancelled sends no value.
                if ( null === $value ) {
                    continue;
                }

                update_post_meta( $variation_id, $metas[ $bulk_action ], (string) $value );
            } elseif ( 'variable_stock' === $bulk_action ) {
                if ( null === $value ) {
                    continue;
                }

                // A variation that does not manage its own stock has no quantity to set.
                if ( 'yes' === get_post_meta( $variation_id, '_manage_stock', true ) ) {
                    wc_update_product_stock( $variation_id, wc_stock_amount( $value ) );
                } else {
                    delete_post_meta( $variation_id, '_stock' );
                }
            } else {
                $this->bulk_set_price( $bulk_action, (int) $variation_id, $data );
            }
        }

        return true;
    }

    /**
     * Set the price or the sale dates of a variation from a bulk action.
     *
     * @since DOKAN_SINCE
     *
     * @param string $bulk_action  Bulk action.
     * @param int    $variation_id Variation ID.
     * @param array  $data         Posted value of the action.
     *
     * @return void
     */
    protected function bulk_set_price( string $bulk_action, int $variation_id, array $data ) {
        $regular_price = get_post_meta( $variation_id, '_regular_price', true );
        $sale_price    = get_post_meta( $variation_id, '_sale_price', true );
        $date_from     = get_post_meta( $variation_id, '_sale_price_dates_from', true );
        $date_to       = get_post_meta( $variation_id, '_sale_price_dates_to', true );
        // The dates are stored as timestamps of the site's midnight, so they are read back in the site's timezone.
        $date_from = ! empty( $date_from ) ? wp_date( 'Y-m-d', (int) $date_from ) : '';
        $date_to   = ! empty( $date_to ) ? wp_date( 'Y-m-d', (int) $date_to ) : '';

        if ( 'variable_sale_schedule' === $bulk_action ) {
            if ( ! isset( $data['date_from'] ) && ! isset( $data['date_to'] ) ) {
                return;
            }

            // The form sends "false" for a date the vendor left as it was.
            $date_from = 'false' === ( $data['date_from'] ?? 'false' ) ? $date_from : $data['date_from'];
            $date_to   = 'false' === ( $data['date_to'] ?? 'false' ) ? $date_to : $data['date_to'];
        } elseif ( ! isset( $data['value'] ) ) {
            return;
        } elseif ( 'variable_regular_price' === $bulk_action ) {
            $regular_price = $data['value'];
        } elseif ( 'variable_sale_price' === $bulk_action ) {
            $sale_price = $data['value'];
        } else {
            $is_regular = 0 === strpos( $bulk_action, 'variable_regular_price' );
            $price      = $is_regular ? $regular_price : $sale_price;

            // Like WooCommerce, a variation without this price keeps none: a change to nothing would make it free.
            if ( '' === (string) $price ) {
                return;
            }

            $price = (float) $price;
            $change     = '%' === substr( $data['value'], -1 ) ? $price / 100 * (float) wc_format_decimal( substr( $data['value'], 0, -1 ) ) : (float) wc_format_decimal( $data['value'] );
            $price     += '_increase' === substr( $bulk_action, -9 ) ? $change : -$change;

            if ( $is_regular ) {
                $regular_price = $price;
            } else {
                $sale_price = $price;
            }
        }

        dokan_save_product_price( $variation_id, $regular_price, $sale_price, $date_from, $date_to );
    }

    /**
     * Whether the current user may edit a product from the Vendor Dashboard.
     *
     * @since DOKAN_SINCE
     *
     * @param int $product_id Product ID.
     *
     * @return bool
     */
    protected function can_edit_product( int $product_id ): bool {
        if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
            return false;
        }

        // Store Admins edit any product; a vendor or their staff only the vendor's own.
        return current_user_can( 'manage_woocommerce' ) || ( current_user_can( 'dokandar' ) && current_user_can( 'dokan_edit_product' ) && dokan_is_product_author( $product_id ) );
    }

    /**
     * Get the data of a variable product its variation rows are printed with.
     *
     * @since DOKAN_SINCE
     *
     * @param int $product_id Product ID.
     *
     * @return array
     */
    protected function get_parent_data( int $product_id ): array {
        $parent_data = [
            'id'                   => $product_id,
            // Keep only array rows: the meta is vendor-writable, and anything else is not an attribute.
            'attributes'           => array_filter( (array) get_post_meta( $product_id, '_product_attributes', true ), 'is_array' ),
            'tax_class_options'    => wc_get_product_tax_class_options(),
            'sku'                  => get_post_meta( $product_id, '_sku', true ),
            'tax_class'            => get_post_meta( $product_id, '_tax_class', true ),
            'backorder_options'    => wc_get_product_backorder_options(),
            'stock_status_options' => wc_get_product_stock_status_options(),
        ];

        foreach ( [ 'weight', 'length', 'width', 'height' ] as $dimension ) {
            $parent_data[ $dimension ] = wc_format_localized_decimal( (float) get_post_meta( $product_id, "_{$dimension}", true ) );
        }

        return $parent_data;
    }

    /**
     * Print the form row of a variation.
     *
     * @since DOKAN_SINCE
     *
     * @param int      $loop        Position of the variation in the list.
     * @param \WP_Post $variation   Variation post.
     * @param array    $parent_data Data of the variable product.
     *
     * @return void
     */
    protected function render_variation_row( int $loop, $variation, array $parent_data ) {
        $variation_id   = absint( $variation->ID );
        $variation_data = [];
        $fields         = [
            '_sku'                   => '',
            '_stock'                 => '',
            '_regular_price'         => '',
            '_sale_price'            => '',
            '_weight'                => '',
            '_length'                => '',
            '_width'                 => '',
            '_height'                => '',
            '_download_limit'        => '',
            '_download_expiry'       => '',
            '_downloadable_files'    => '',
            '_downloadable'          => '',
            '_virtual'               => '',
            '_thumbnail_id'          => '',
            '_sale_price_dates_from' => '',
            '_sale_price_dates_to'   => '',
            '_manage_stock'          => '',
            '_stock_status'          => '',
            '_backorders'            => null,
            '_tax_class'             => null,
            '_variation_description' => '',
            '_low_stock_amount'      => '',
        ];

        foreach ( $fields as $field => $default ) {
            $variation_data[ $field ] = metadata_exists( 'post', $variation_id, $field ) ? get_post_meta( $variation_id, $field, true ) : $default;
        }

        $shipping_classes = get_the_terms( $variation_id, 'product_shipping_class' );
        $variation_data   = array_merge( $variation_data, wc_get_product_variation_attributes( $variation_id ) );

        $variation_data['_regular_price']    = wc_format_localized_price( $variation_data['_regular_price'] );
        $variation_data['_sale_price']       = wc_format_localized_price( $variation_data['_sale_price'] );
        $variation_data['_weight']           = wc_format_localized_decimal( $variation_data['_weight'] );
        $variation_data['_length']           = wc_format_localized_decimal( $variation_data['_length'] );
        $variation_data['_width']            = wc_format_localized_decimal( $variation_data['_width'] );
        $variation_data['_height']           = wc_format_localized_decimal( $variation_data['_height'] );
        $variation_data['_thumbnail_id']     = absint( $variation_data['_thumbnail_id'] );
        $variation_data['image']             = $variation_data['_thumbnail_id'] ? wp_get_attachment_thumb_url( $variation_data['_thumbnail_id'] ) : '';
        $variation_data['shipping_class']    = $shipping_classes && ! is_wp_error( $shipping_classes ) ? current( $shipping_classes )->term_id : '';
        $variation_data['menu_order']        = $variation->menu_order;
        $variation_data['_stock']            = '' === $variation_data['_stock'] ? '' : wc_stock_amount( $variation_data['_stock'] );
        $variation_data['_low_stock_amount'] = '' === $variation_data['_low_stock_amount'] ? '' : wc_format_decimal( $variation_data['_low_stock_amount'] );

        dokan_get_template_part(
            'products/edit/html-product-variation', '', [
                'loop'           => $loop,
                'variation_id'   => $variation_id,
                'parent_data'    => $parent_data,
                'variation_data' => $variation_data,
                'variation'      => $variation,
            ]
        );
    }
}

<?php

namespace WeDevs\Dokan\Product\VariableProduct;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use WC_Product_Variable;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the variation rows of the legacy product form.
 *
 * @since DOKAN_SINCE
 */
class VariationSaver {

    /**
     * Variation fields WooCommerce empties when a save request leaves them out, as request key => product getter.
     *
     * @since DOKAN_SINCE
     */
    const HIDDEN_FIELDS = [
        'variable_weight'           => 'get_weight',
        'variable_length'           => 'get_length',
        'variable_width'            => 'get_width',
        'variable_height'           => 'get_height',
        'variable_global_unique_id' => 'get_global_unique_id',
    ];

    /**
     * Put the stored value of every field the form did not show into the request, so a save leaves it as it was.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public static function keep_fields_missing_from_request() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The AJAX handler verified it.
        $fields = self::HIDDEN_FIELDS;

        // WooCommerce saves a variation's cost only while Cost of Goods Sold is on, and warns on the getter otherwise.
        if ( FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' ) ) {
            $fields['variable_cost_value'] = 'get_cogs_value';
        }

        $missing       = array_diff_key( $fields, $_POST );
        $variation_ids = isset( $_POST['variable_post_id'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['variable_post_id'] ) ) : [];

        foreach ( $variation_ids as $i => $variation_id ) {
            $variation = wc_get_product( $variation_id );

            if ( ! $variation ) {
                continue;
            }

            foreach ( $missing as $field => $getter ) {
                // get_global_unique_id() exists from WooCommerce 9.1 only.
                if ( is_callable( [ $variation, $getter ] ) ) {
                    $_POST[ $field ][ $i ] = wp_slash( (string) $variation->{$getter}( 'edit' ) );
                }
            }

            // The row posts an empty stock status for "unchanged", which WooCommerce would save as "In stock".
            if ( isset( $_POST['variable_stock_status'][ $i ] ) && '' === sanitize_text_field( wp_unslash( $_POST['variable_stock_status'][ $i ] ) ) ) {
                $_POST['variable_stock_status'][ $i ] = $variation->get_stock_status( 'edit' );
            }

            if ( isset( $_POST['upload_image_id'][ $i ] ) ) {
                $_POST['upload_image_id'][ $i ] = self::get_allowed_image_id( $variation, absint( $_POST['upload_image_id'][ $i ] ) );
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /**
     * Get the image a variation may be given: one of the vendor's own store, or the one it already has.
     *
     * @since DOKAN_SINCE
     *
     * @param \WC_Product|false $variation Variation.
     * @param int               $image_id  Posted image ID.
     *
     * @return int
     */
    protected static function get_allowed_image_id( $variation, int $image_id ): int {
        $current_id = $variation ? (int) $variation->get_image_id( 'edit' ) : 0;

        return ! $image_id || $image_id === $current_id || dokan_current_store_owns_image( $image_id ) ? $image_id : $current_id;
    }

    /**
     * Save the variation rows posted with the legacy product form.
     *
     * @since DOKAN_SINCE Moved from Dokan Pro's `dokan_save_variations()`.
     *
     * @param int $post_id Product ID.
     *
     * @return void
     */
    public static function save_from_product_form( int $post_id ) {
        global $wpdb, $woocommerce_errors;

        // Keep only array rows: the meta is vendor-writable, and anything else is not an attribute.
        $attributes = array_filter( (array) get_post_meta( $post_id, '_product_attributes', true ), 'is_array' );
        $data       = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The product form handler verified it.

        update_post_meta( $post_id, '_create_variation', 'yes' );

        foreach ( (array) ( $data['variable_post_id'] ?? [] ) as $i => $variation_id ) {
            $variation_id = absint( $variation_id );
            $post_status  = isset( $data['variable_enabled'][ $i ] ) ? 'publish' : 'private';
            $menu_order   = (int) ( $data['variation_menu_order'][ $i ] ?? 0 );

            if ( ! $variation_id ) {
                $variation_id = wp_insert_post(
                    [
                        'post_content' => '',
                        'post_status'  => $post_status,
                        'post_author'  => dokan_get_current_user_id(),
                        'post_parent'  => $post_id,
                        'post_type'    => 'product_variation',
                        'menu_order'   => $menu_order,
                    ]
                );

                if ( ! $variation_id || is_wp_error( $variation_id ) ) {
                    continue;
                }

                $variation = wc_get_product( $variation_id );

                do_action( 'woocommerce_create_product_variation', $variation_id, $variation ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                do_action( 'dokan_create_product_variation', $variation_id, $variation ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
            } else {
                // A posted row is only saved when it is a variation of this product, whoever sent it.
                if ( 'product_variation' !== get_post_type( $variation_id ) || $post_id !== (int) wp_get_post_parent_id( $variation_id ) ) {
                    continue;
                }

                $modified = current_time( 'mysql' );

                // Written straight to the table, as WooCommerce does, so product save hooks do not run once per row.
                $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->posts,
                    [
                        'post_status'       => $post_status,
                        'menu_order'        => $menu_order,
                        'post_modified'     => $modified,
                        'post_modified_gmt' => get_gmt_from_date( $modified ),
                    ],
                    [ 'ID' => $variation_id ]
                );

                clean_post_cache( $variation_id );

                $variation = wc_get_product( $variation_id );

                do_action( 'woocommerce_update_product_variation', $variation_id, $variation ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                do_action( 'dokan_update_product_variation', $variation_id, $variation ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
            }

            // Unique SKU.
            $new_sku = wc_clean( $data['variable_sku'][ $i ] ?? '' );

            if ( '' === $new_sku ) {
                update_post_meta( $variation_id, '_sku', '' );
            } elseif ( get_post_meta( $variation_id, '_sku', true ) !== $new_sku ) {
                if ( wc_product_has_unique_sku( $variation_id, $new_sku ) ) {
                    update_post_meta( $variation_id, '_sku', $new_sku );
                } else {
                    /* translators: %s: variation id */
                    $woocommerce_errors[] = sprintf( esc_html__( '#%s &ndash; Variation SKU must be unique.', 'dokan-lite' ), $variation_id );
                }
            }

            $is_downloadable = isset( $data['variable_is_downloadable'][ $i ] ) ? 'yes' : 'no';
            $manage_stock    = isset( $data['variable_manage_stock'][ $i ] ) ? 'yes' : 'no';

            update_post_meta( $variation_id, '_thumbnail_id', self::get_allowed_image_id( $variation, absint( $data['upload_image_id'][ $i ] ?? 0 ) ) );
            update_post_meta( $variation_id, '_virtual', isset( $data['variable_is_virtual'][ $i ] ) ? 'yes' : 'no' );
            update_post_meta( $variation_id, '_downloadable', $is_downloadable );

            // A variation's own weight, size, shipping class and tax class are only saved when the form shows them.
            foreach ( [ 'weight', 'length', 'width', 'height' ] as $dimension ) {
                if ( isset( $data[ "variable_{$dimension}" ][ $i ] ) ) {
                    update_post_meta( $variation_id, "_{$dimension}", '' === $data[ "variable_{$dimension}" ][ $i ] ? '' : wc_format_decimal( $data[ "variable_{$dimension}" ][ $i ] ) );
                }
            }

            if ( isset( $data['variable_shipping_class'] ) ) {
                wp_set_object_terms( $variation_id, ! empty( $data['variable_shipping_class'][ $i ] ) ? (int) $data['variable_shipping_class'][ $i ] : '', 'product_shipping_class' );
            }

            if ( isset( $data['variable_tax_class'][ $i ] ) && 'parent' !== $data['variable_tax_class'][ $i ] ) {
                update_post_meta( $variation_id, '_tax_class', wc_clean( $data['variable_tax_class'][ $i ] ) );
            } elseif ( isset( $data['variable_tax_class'] ) ) {
                delete_post_meta( $variation_id, '_tax_class' );
            }

            // Stock handling.
            update_post_meta( $variation_id, '_manage_stock', $manage_stock );

            if ( 'yes' === $manage_stock ) {
                update_post_meta( $variation_id, '_backorders', wc_clean( $data['variable_backorders'][ $i ] ?? 'no' ) );
                wc_update_product_stock( $variation_id, wc_stock_amount( $data['variable_stock'][ $i ] ?? 0 ) );

                $low_stock_amount = $data['variable_low_stock_amount'][ $i ] ?? '';
                update_post_meta( $variation_id, '_low_stock_amount', '' === $low_stock_amount ? '' : wc_stock_amount( $low_stock_amount ) );
            } else {
                $parent_stock = ! empty( $data['_manage_stock'] ) && isset( $data['_stock'] ) ? wc_stock_amount( wc_clean( $data['_stock'] ) ) : '';

                delete_post_meta( $variation_id, '_backorders' );
                wc_update_product_stock( $variation_id, $parent_stock );
            }

            // The stock status the vendor picked is applied before stock levels are looked at.
            if ( ! empty( $data['variable_stock_status'][ $i ] ) ) {
                wc_update_product_stock_status( $variation_id, wc_clean( $data['variable_stock_status'][ $i ] ) );
            }

            dokan_save_product_price(
                $variation_id,
                $data['variable_regular_price'][ $i ] ?? '',
                $data['variable_sale_price'][ $i ] ?? '',
                $data['variable_sale_price_dates_from'][ $i ] ?? '',
                $data['variable_sale_price_dates_to'][ $i ] ?? ''
            );

            if ( 'yes' === $is_downloadable ) {
                $download_limit  = (int) ( $data['variable_download_limit'][ $i ] ?? 0 );
                $download_expiry = (int) ( $data['variable_download_expiry'][ $i ] ?? 0 );
                $file_names      = array_map( 'wc_clean', (array) ( $data['_wc_variation_file_names'][ $variation_id ] ?? [] ) );
                $file_urls       = array_map( 'esc_url_raw', array_map( 'trim', (array) ( $data['_wc_variation_file_urls'][ $variation_id ] ?? [] ) ) );
                $files           = [];
                $stored_ids      = [];

                // An unchanged file keeps its stored id, so buyers' download count, limit and expiry survive the save.
                foreach ( $variation->get_downloads() as $download_id => $download ) {
                    $stored_ids[ esc_url_raw( trim( $download->get_file() ) ) ][] = $download_id;
                }

                foreach ( $file_urls as $index => $file_url ) {
                    if ( ! empty( $file_url ) ) {
                        $file_id = ! empty( $stored_ids[ $file_url ] ) ? array_shift( $stored_ids[ $file_url ] ) : md5( $file_url );

                        $files[ $file_id ] = [
                            'name' => $file_names[ $index ] ?? '',
                            'file' => $file_url,
                        ];
                    }
                }

                update_post_meta( $variation_id, '_download_limit', $download_limit > 0 ? $download_limit : '' );
                update_post_meta( $variation_id, '_download_expiry', $download_expiry > 0 ? $download_expiry : '' );

                // Orders already paid get access to the files added now.
                do_action( 'dokan_process_file_download', $post_id, $variation_id, $files ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                update_post_meta( $variation_id, '_downloadable_files', $files );
            } else {
                update_post_meta( $variation_id, '_download_limit', '' );
                update_post_meta( $variation_id, '_download_expiry', '' );
                update_post_meta( $variation_id, '_downloadable_files', '' );
            }

            update_post_meta( $variation_id, '_variation_description', wp_kses_post( $data['variable_description'][ $i ] ?? '' ) );

            // Attribute values of the variation.
            $attribute_keys = [];

            foreach ( $attributes as $attribute ) {
                if ( empty( $attribute['is_variation'] ) ) {
                    continue;
                }

                $attribute_key    = 'attribute_' . sanitize_title( $attribute['name'] );
                $attribute_keys[] = $attribute_key;
                $value            = (string) ( $data[ $attribute_key ][ $i ] ?? '' );

                // Term slugs are kept as they are: wc_clean() would break sanitized characters.
                update_post_meta( $variation_id, $attribute_key, ! empty( $attribute['is_taxonomy'] ) ? sanitize_title( $value ) : wc_clean( $value ) );
            }

            // Values of attributes the product no longer varies by are removed.
            foreach ( array_keys( get_post_meta( $variation_id ) ) as $meta_key ) {
                if ( 0 === strpos( $meta_key, 'attribute_' ) && ! in_array( $meta_key, $attribute_keys, true ) ) {
                    delete_post_meta( $variation_id, $meta_key );
                }
            }

            do_action( 'woocommerce_save_product_variation', $variation_id, $i ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment

            /**
             * Fires after a variation row of the legacy product form is saved.
             *
             * @since DOKAN_SINCE
             *
             * @param int $variation_id Variation ID.
             * @param int $i            Position of the row in the request.
             */
            do_action( 'dokan_save_product_variation', $variation_id, $i );
        }

        // The parent's price range follows its variations.
        WC_Product_Variable::sync( $post_id );

        // Default values of the variation form on the product page.
        $default_attributes = [];

        foreach ( $attributes as $attribute ) {
            $key = sanitize_title( $attribute['name'] ?? '' );

            if ( empty( $attribute['is_variation'] ) || empty( $data[ "default_attribute_{$key}" ] ) ) {
                continue;
            }

            $value = trim( (string) $data[ "default_attribute_{$key}" ] );
            $value = ! empty( $attribute['is_taxonomy'] ) ? sanitize_title( $value ) : wc_clean( $value );

            if ( $value ) {
                $default_attributes[ $key ] = $value;
            }
        }

        update_post_meta( $post_id, '_default_attributes', $default_attributes );
    }
}

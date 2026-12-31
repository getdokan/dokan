<?php

namespace WeDevs\Dokan\Product;

use WeDevs\Dokan\Commission\Formula\Fixed;
use WeDevs\Dokan\Commission\Settings\Product as ProductCommissionSettings;
use WeDevs\Dokan\ProductCategory\Helper;
use WC_Product;
use WeDevs\Dokan\Utilities\ProductUtil;

/**
 * Admin Hooks
 *
 * @since   3.0.0
 *
 * @package dokan
 */
class Hooks {

    /**
     * Load autometically when class initiate
     *
     * @since 3.0.0
     */
    public function __construct() {
        add_action( 'template_redirect', [ $this, 'bulk_product_status_change' ] );
        add_action( 'dokan_bulk_product_status_change', [ $this, 'bulk_product_delete' ], 10, 2 );
        add_action( 'dokan_store_profile_frame_after', [ $this, 'store_products_orderby' ], 30, 2 );
        add_action( 'wp_ajax_dokan_store_product_search_action', [ $this, 'store_product_search_action' ], 10, 2 );
        add_action( 'wp_ajax_nopriv_dokan_store_product_search_action', [ $this, 'store_product_search_action' ], 10, 2 );
        add_action( 'woocommerce_product_quick_edit_save', [ $this, 'update_category_data_for_bulk_and_quick_edit' ], 10, 1 );
        add_action( 'woocommerce_product_bulk_edit_save', [ $this, 'update_category_data_for_bulk_and_quick_edit' ], 10, 1 );
        add_action( 'woocommerce_new_product', [ $this, 'update_category_data_for_new_and_update_product' ], 10, 1 );
        add_action( 'woocommerce_update_product', [ $this, 'update_category_data_for_new_and_update_product' ], 10, 1 );
        add_filter( 'dokan_post_status', [ $this, 'set_product_status' ], 1, 2 );
        // Keeps the priority it had in Dokan Pro, so it still has the last word over the callbacks at 1 and 2.
        add_filter( 'dokan_post_status', [ $this, 'offer_publish_status' ], 3, 2 );
        add_filter( 'dokan_get_default_product_status', [ $this, 'apply_product_status_setting' ], 10, 1 );
        add_action( 'dokan_new_product_added', [ $this, 'set_new_product_email_status' ], 1, 1 );

        // Add WooCommerce product brands support.
        add_action( 'dokan_new_product_added', [ $this, 'update_product_brands_by_id' ], 10, 2 );
        add_action( 'dokan_product_updated', [ $this, 'update_product_brands_by_id' ], 10, 2 );
        // Creating a product has to record its chosen category too, or nothing downstream knows what was picked.
        add_action( 'dokan_new_product_added', [ $this, 'sync_category_data_for_commission' ] );
        add_action( 'dokan_product_updated', [ $this, 'sync_category_data_for_commission' ] );
        add_action( 'dokan_product_edit_after_pricing_fields', [ $this, 'add_product_brand_template_in_edit_product' ] );
        add_action( 'dokan_new_product_after_product_category', [ $this, 'add_product_brand_template_in_add_product' ] );

        // Remove product type filter if pro not exists.
        add_filter( 'dokan_product_listing_filter_args', [ $this, 'remove_product_type_filter' ] );
        add_action( 'woocommerce_before_single_product', [ $this, 'own_product_not_purchasable_notice' ] );
        // product review action hook
        add_action( 'comment_notification_recipients', [ $this, 'product_review_notification_recipients' ], 10, 2 );
        // Every REST route that saves a product or variation passes one of these, Dokan Pro's variations route included.
        add_filter( 'woocommerce_rest_pre_insert_product_object', [ $this, 'drop_unsafe_meta_from_rest_save' ], 10, 2 );
        add_filter( 'woocommerce_rest_pre_insert_product_variation_object', [ $this, 'drop_unsafe_meta_from_rest_save' ], 10, 2 );
        add_filter( 'dokan_rest_pre_insert_product_variation_object', [ $this, 'drop_unsafe_meta_from_rest_save' ], 10, 2 );
        add_filter( 'woocommerce_rest_pre_insert_product_object', [ $this, 'drop_new_attribute_values_from_rest_save' ] );
        // WooCommerce has no vendors, so its variation and duplicate routes are kept to a vendor's own products here.
        add_filter( 'rest_request_before_callbacks', [ $this, 'keep_vendor_to_own_products_on_wc_rest' ], 10, 3 );
        // Reject negative prices on these REST saves; late priority keeps the WP_Error from being dereferenced.
        add_filter( 'woocommerce_rest_pre_insert_product_object', [ $this, 'reject_negative_product_price' ], PHP_INT_MAX, 2 );
        add_filter( 'woocommerce_rest_pre_insert_product_variation_object', [ $this, 'reject_negative_product_price' ], PHP_INT_MAX, 2 );
        add_filter( 'dokan_rest_pre_insert_product_variation_object', [ $this, 'reject_negative_product_price' ], PHP_INT_MAX, 2 );
        // WooCommerce's wc/v1 product route fires its own filter, before it sets the prices.
        add_filter( 'woocommerce_rest_pre_insert_product', [ $this, 'reject_negative_product_price_on_v1_rest_save' ], 10, 2 );
        // Every other WooCommerce product save has no error path, so a negative price is cleared there instead.
        add_action( 'woocommerce_before_product_object_save', [ $this, 'clear_negative_product_price' ] );
        // Init Product Cache Class
        new VendorStoreInfo();
        new ProductCache();

        // Product commission
        add_action( 'woocommerce_product_options_advanced', array( $this, 'add_per_product_commission_options' ), 15 );
        add_action( 'woocommerce_process_product_meta_simple', array( $this, 'save_per_product_commission_options' ), 15 );
        add_action( 'woocommerce_process_product_meta_variable', array( $this, 'save_per_product_commission_options' ), 15 );
        add_filter( 'woocommerce_rest_pre_insert_product_object', [ $this, 'protect_per_product_commission_meta' ] );

        add_filter( 'woocommerce_new_product_variation_data', [ $this, 'set_new_variation_author_to_vendor' ] );

        // WooCommerce before 11.3.1 checks only edit_products here, which every vendor holds, so ownership is checked before its handlers run.
        add_action( 'wp_ajax_woocommerce_load_variations', [ $this, 'block_variation_ajax_on_foreign_products' ], 1 );
        add_action( 'wp_ajax_woocommerce_save_variations', [ $this, 'block_variation_ajax_on_foreign_products' ], 1 );
        add_action( 'wp_ajax_woocommerce_bulk_edit_variations', [ $this, 'block_variation_ajax_on_foreign_products' ], 1 );
        add_action( 'wp_ajax_woocommerce_add_variation', [ $this, 'block_variation_ajax_on_foreign_products' ], 1 );
        add_action( 'wp_ajax_woocommerce_link_all_variations', [ $this, 'block_variation_ajax_on_foreign_products' ], 1 );
        add_action( 'wp_ajax_woocommerce_remove_variations', [ $this, 'block_variation_ajax_on_foreign_products' ], 1 );

        // WooCommerce's product search lists private products to anyone with read_private_products, which every vendor holds.
        add_filter( 'woocommerce_json_search_found_products', [ $this, 'hide_other_stores_unpublished_products' ] );
    }

    /**
     * Stop WooCommerce's variation AJAX when it targets a product the user does not own.
     *
     * @since 5.3.9
     *
     * @return void
     */
    public function block_variation_ajax_on_foreign_products() {
        // Admins and shop managers may edit any product.
        if ( current_user_can( 'edit_others_products' ) ) {
            return;
        }

        $request = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its nonce right after this.

        $product_ids   = array_filter( [ absint( $request['product_id'] ?? 0 ), absint( $request['post_id'] ?? 0 ) ] );
        $variation_ids = array_filter( array_map( 'absint', array_merge( (array) ( $request['variable_post_id'] ?? [] ), (array) ( $request['variation_ids'] ?? [] ) ) ) );

        // Variations are saved and deleted by their own ids, so each one's product must be the vendor's too; an orphaned variation has none.
        foreach ( array_merge( $product_ids, array_map( 'wp_get_post_parent_id', $variation_ids ) ) as $product_id ) {
            if ( ! $product_id || ! dokan_is_product_author( $product_id ) ) {
                wp_die( -1 );
            }
        }
    }

    /**
     * Keep another store's unpublished products out of WooCommerce's product search.
     *
     * @since 5.3.11
     *
     * @param array $products Found products, as product ID => formatted name.
     *
     * @return array
     */
    public function hide_other_stores_unpublished_products( $products ) {
        if ( ! is_array( $products ) || current_user_can( 'manage_woocommerce' ) ) {
            return $products;
        }

        return array_filter(
            $products,
            function ( $product_id ) {
                $parent_id = wp_get_post_parent_id( $product_id );
                $parent_id = $parent_id ? $parent_id : $product_id;

                // A store sees all of its own products; anyone else sees only what is live on the storefront.
                return dokan_is_product_author( $parent_id ) || ( 'publish' === get_post_status( $product_id ) && 'publish' === get_post_status( $parent_id ) );
            },
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Give a new variation its product's vendor as author.
     *
     * WooCommerce stamps whoever creates it, so a variation an admin adds would fall outside the vendor's scope.
     *
     * @since 5.3.0
     *
     * @param array $data Post data WooCommerce inserts for the variation.
     *
     * @return array
     */
    public function set_new_variation_author_to_vendor( $data ) {
        $vendor_id = empty( $data['post_parent'] ) ? 0 : dokan_get_vendor_by_product( $data['post_parent'], true );

        if ( $vendor_id ) {
            $data['post_author'] = $vendor_id;
        }

        return $data;
    }

    /**
     * Keep the values a vendor may not add out of the predefined attributes of a product REST save.
     *
     * @since 5.4.0
     *
     * @param \WC_Data $product Product assembled from the request, not yet saved.
     *
     * @return \WC_Data
     */
    public function drop_new_attribute_values_from_rest_save( $product ) {
        if ( ! $product instanceof WC_Product ) {
            return $product;
        }

        $attributes = $product->get_attributes( 'edit' );

        foreach ( $attributes as $attribute ) {
            // WooCommerce turns a value it does not know into a new term when it saves the product.
            if ( $attribute instanceof \WC_Product_Attribute && $attribute->is_taxonomy() ) {
                $attribute->set_options( ProductUtil::get_allowed_attribute_values( $attribute->get_name(), $attribute->get_options() ) );
            }
        }

        $product->set_attributes( $attributes );

        return $product;
    }

    /**
     * Keep unsafe raw meta out of a product or variation REST save, unless a Store Admin sends it.
     *
     * Unsafe is a key WooCommerce owns, such as `_product_attributes` or a variation's `attribute_*`,
     * or a value holding a serialized PHP object.
     *
     * @since 5.3.5
     *
     * @param \WC_Data              $product Product or variation assembled from the request, not yet saved.
     * @param \WP_REST_Request|null $request Request the save came from.
     *
     * @return \WC_Data
     */
    public function drop_unsafe_meta_from_rest_save( $product, $request = null ) {
        if ( ! $product instanceof WC_Product || empty( $request['meta_data'] ) || current_user_can( 'manage_woocommerce' ) ) {
            return $product;
        }

        $internal_keys = \WC_Data_Store::load( 'product' )->get_internal_meta_keys();
        $is_variation  = $product instanceof \WC_Product_Variation;

        if ( $is_variation ) {
            // The variation data store also owns this key, on top of the product list.
            $internal_keys[] = '_cogs_value_is_additive';
        }

        foreach ( $product->get_meta_data() as $meta ) {
            // A variation stores its attribute values as `attribute_*` rows, which WooCommerce writes from `attributes`.
            $is_variation_attribute = $is_variation && 0 === stripos( (string) $meta->key, 'attribute_' );

            if ( $is_variation_attribute || in_array( $meta->key, $internal_keys, true ) || ProductAttribute::contains_php_object( $meta->value ) ) {
                // Unsafe meta goes back to what is stored, which for a new entry is nothing.
                $meta->key   = $meta->get_data()['key'];
                $meta->value = $meta->id ? $meta->get_data()['value'] : null;
            }
        }

        return $product;
    }

    /**
     * Keep a vendor to their own products on WooCommerce's variation and duplicate REST routes.
     *
     * WooCommerce has no vendors: on these routes it asks only whether the user may create or edit products at all.
     *
     * @since 5.4.0
     *
     * @param mixed            $response Result that replaces the route's callback, when there is one.
     * @param array            $handler  Route handler.
     * @param \WP_REST_Request $request  Request being dispatched.
     *
     * @return mixed
     */
    public function keep_vendor_to_own_products_on_wc_rest( $response, $handler, $request ) {
        $controller = is_array( $handler['callback'] ?? null ) ? $handler['callback'][0] : null;
        $method     = $controller ? (string) $handler['callback'][1] : '';

        // WooCommerce serves these controllers under several namespaces and in any letter case, so the handler decides, not the path.
        $is_variation_route = is_a( $controller, 'WC_REST_Product_Variations_V2_Controller' ) || is_a( $controller, 'WC_REST_Product_Variations_V1_Controller' );
        $is_duplicate_route = is_a( $controller, 'WC_REST_Products_Controller' ) && 'duplicate_product' === $method;
        // Dokan's own controllers extend WooCommerce's and check the vendor themselves.
        $is_dokan_route = is_object( $controller ) && 0 === strpos( get_class( $controller ), 'WeDevs\\' );
        $is_read        = in_array( $request->get_method(), [ 'GET', 'HEAD' ], true );

        if ( is_wp_error( $response ) || $is_read || $is_dokan_route || ! ( $is_variation_route || $is_duplicate_route ) ) {
            return $response;
        }

        // Store Admins manage every product; other roles that are not vendors stay with WooCommerce's own rules.
        if ( current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'dokandar' ) ) {
            return $response;
        }

        $id_key       = $is_variation_route ? 'product_id' : 'id';
        $variation_id = $is_variation_route ? absint( $request['id'] ) : 0;
        // WooCommerce reads the product from the body or the query string before the URL, so each one has to be the vendor's.
        $post_ids = [ absint( $request->get_url_params()[ $id_key ] ?? 0 ), absint( $request[ $id_key ] ) ];

        if ( $variation_id ) {
            // A variation belongs to its own product, whichever product the request names next to it.
            $parent_id  = (int) wp_get_post_parent_id( $variation_id );
            $post_ids[] = $parent_id ? $parent_id : $variation_id;
        }

        foreach ( array_unique( $post_ids ) as $post_id ) {
            if ( ! $post_id || ! dokan_is_product_author( $post_id ) ) {
                return new \WP_Error(
                    'dokan_rest_cannot_edit',
                    __( 'You do not have permission to view/edit this product.', 'dokan-lite' ),
                    [ 'status' => 403 ]
                );
            }
        }

        // New variations start blank for a vendor, as they do on Dokan's own route.
        if ( 'generate' === $method ) {
            unset( $request['default_values'], $request['meta_data'] );
        }

        return $response;
    }

    /**
     * Reject a vendor product/variation REST save that carries a negative price.
     *
     * WooCommerce's price setters only normalise the value and keep a leading minus, so a negative
     * regular or sale price would otherwise be stored. Store Admins are exempt.
     *
     * @since 5.3.9
     *
     * @param \WC_Data              $product Product or variation assembled from the request, not yet saved.
     * @param \WP_REST_Request|null $request Request the save came from.
     *
     * @return \WC_Data|\WP_Error
     */
    public function reject_negative_product_price( $product, $request = null ) {
        if ( ! $product instanceof WC_Product || current_user_can( 'manage_woocommerce' ) ) {
            return $product;
        }

        // Only the writable inputs; the effective price is derived from these after the save.
        foreach ( [ 'regular_price', 'sale_price' ] as $type ) {
            // WooCommerce's formatting keeps every minus sign, so one left in the value means a negative or malformed price.
            if ( false !== strpos( (string) $product->{"get_$type"}( 'edit' ), '-' ) ) {
                return new \WP_Error(
                    'dokan_rest_negative_price',
                    __( 'Product price cannot be negative.', 'dokan-lite' ),
                    [ 'status' => 400 ]
                );
            }
        }

        return $product;
    }

    /**
     * Reject a vendor product save on WooCommerce's wc/v1 route that carries a negative price.
     *
     * That route sets the prices after this filter and saves the filter's result unchecked, so the
     * prices are read from the request and the save is stopped with the exception the route catches.
     *
     * @since 5.3.9
     *
     * @param \WC_Data         $product Product assembled from the request, prices not yet set.
     * @param \WP_REST_Request $request Request the save came from.
     *
     * @throws \WC_REST_Exception When a regular or sale price is negative.
     *
     * @return \WC_Data
     */
    public function reject_negative_product_price_on_v1_rest_save( $product, $request ) {
        if ( current_user_can( 'manage_woocommerce' ) ) {
            return $product;
        }

        // The product's own prices, then those of the variations this route accepts inline.
        foreach ( array_merge( [ $request->get_params() ], (array) $request['variations'] ) as $item ) {
            foreach ( [ 'regular_price', 'sale_price' ] as $type ) {
                if ( isset( $item[ $type ] ) && false !== strpos( (string) wc_format_decimal( $item[ $type ] ), '-' ) ) {
                    throw new \WC_REST_Exception( 'dokan_rest_negative_price', esc_html__( 'Product price cannot be negative.', 'dokan-lite' ), 400 );
                }
            }
        }

        return $product;
    }

    /**
     * Clear a negative price a vendor is saving on a product or variation.
     *
     * Covers the WooCommerce saves the REST checks never see, such as the variation save and
     * bulk edit actions and the CSV import. Store Admins are exempt.
     *
     * @since 5.3.9
     *
     * @param \WC_Data $product Product or variation about to be saved.
     *
     * @return void
     */
    public function clear_negative_product_price( $product ) {
        // A save with no logged-in user is the site's own (cron, WP-CLI), never a vendor's.
        if ( ! is_user_logged_in() || current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $changes = $product->get_changes();

        foreach ( [ 'regular_price', 'sale_price' ] as $type ) {
            // Only a price this save changes, so a save a customer triggers never touches a stored price.
            if ( isset( $changes[ $type ] ) && false !== strpos( (string) $changes[ $type ], '-' ) ) {
                $product->{"set_$type"}( '' );
            }
        }
    }

    /**
     * Callback for Ajax Action Initialization
     *
     * @since 3.8.2
     * @return void
     */
    public function store_product_search_action() {
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'dokan_store_product_search_nonce' ) ) {
            wp_send_json_error( __( 'Error: Nonce verification failed', 'dokan-lite' ) );
        }

        global $wpdb;

        $return_result              = [];
        $return_result['type']      = 'error';
        $return_result['data_list'] = '<li> ' . __( 'Products not found with this search', 'dokan-lite' ) . ' </li>';
        $output                     = '';

        if ( ! isset( $_POST['search_term'] ) || empty( $_POST['search_term'] ) || ! isset( $_POST['store_id'] ) ) {
            die();
        }

        $keyword  = wc_clean( wp_unslash( $_POST['search_term'] ) ); //phpcs:ignore
        $store_id = intval( wp_unslash( $_POST['store_id'] ) ); //phpcs:ignore
        // escaping keyword
        $keyword_escaped = '%' . $wpdb->esc_like( $keyword ) . '%';

        $visibility_terms = wc_get_product_visibility_term_ids();
        $exclude_term_ids = [ $visibility_terms['exclude-from-search'] ];

        if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
            $exclude_term_ids[] = $visibility_terms['outofstock'];
        }

        $exclude_placeholders = implode( ',', array_fill( 0, count( $exclude_term_ids ), '%d' ) );

        $query_args   = array_merge(
            [ $keyword_escaped, $keyword_escaped, $keyword_escaped, $store_id ],
            $exclude_term_ids
        );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders are interpolated.
        $querystr = $wpdb->prepare(
            "SELECT DISTINCT posts.ID
                FROM $wpdb->posts as posts, $wpdb->postmeta as postmeta
                WHERE posts.ID = postmeta.post_id
                AND (
                    (postmeta.meta_key = '_sku' AND postmeta.meta_value LIKE %s)
                    OR
                    (posts.post_content LIKE %s)
                    OR
                    (posts.post_title LIKE %s)
                )
                AND posts.post_status = 'publish'
                AND posts.post_type   = 'product'
                AND posts.post_author = %d
                AND posts.ID NOT IN (
                    SELECT object_id FROM $wpdb->term_relationships
                    WHERE term_taxonomy_id IN ($exclude_placeholders)
                )
                ORDER BY posts.post_date DESC LIMIT 100",
            ...$query_args
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $query_results = apply_filters( 'dokan_store_product_search_results', $wpdb->get_results( $querystr ), $store_id, $keyword ); // phpcs:ignore

        if ( empty( $query_results ) ) {
            echo wp_json_encode( $return_result );
            die();
        }

        foreach ( $query_results as $result ) {
            $product    = wc_get_product( $result->ID );
            $regular_price = $product->get_regular_price();
            $price         = wc_price( '' !== $regular_price ? $regular_price : $product->get_price() );
            $price_sale = $product->get_sale_price();
            $stock      = $product->get_stock_status();
            $sku        = $product->get_sku();
            $get_name   = $product->get_name();
            $categories = wp_get_post_terms( $result->ID, 'product_cat' );

            if ( 'variable' === $product->get_type() ) {
                $price = wc_price( $product->get_variation_price() ) . ' - ' . wc_price( $product->get_variation_price( 'max' ) );
            }

            $get_product_image = esc_url( get_the_post_thumbnail_url( $result->ID, 'thumbnail' ) );

            if ( empty( $get_product_image ) && function_exists( 'wc_placeholder_img_src' ) ) {
                $get_product_image = wc_placeholder_img_src();
            }

            $output .= '<li>';
            // Escape every vendor-controlled value below before it is injected into the AJAX search markup.
            $output .= '<a href="' . esc_url( get_post_permalink( $result->ID ) ) . '">';
            $output .= '<div class="dokan-ls-product-image">';
            $output .= '<img src="' . $get_product_image . '">';
            $output .= '</div>';
            $output .= '<div class="dokan-ls-product-data">';
            $output .= '<h3>' . esc_html( $get_name ) . '</h3>';

            if ( ! empty( $price ) ) {
                $output .= '<div class="product-price">';
                $output .= '<span class="dokan-ls-regular-price">' . $price . '</span>';
                if ( ! empty( $price_sale ) ) {
                    $output .= '<span class="dokan-ls-sale-price">' . wc_price( $price_sale ) . '</span>';
                }
                $output .= '</div>';
            }

            if ( ! empty( $categories ) ) {
                $output .= '<div class="dokan-ls-product-categories">';
                foreach ( $categories as $category ) {
                    if ( $category->parent ) {
                        $parent = get_term_by( 'id', $category->parent, 'product_cat' );
                        $output .= '<span>' . esc_html( $parent->name ) . '</span>';
                    }
                    $output .= '<span>' . esc_html( $category->name ) . '</span>';
                }
                $output .= '</div>';
            }

            if ( ! empty( $sku ) ) {
                $output .= '<div class="dokan-ls-product-sku">' . esc_html__( 'SKU:', 'dokan-lite' ) . ' ' . esc_html( $sku ) . '</div>';
            }

            $output .= '</div>';
            $output .= '</a>';
            $output .= '</li>';
        }

        if ( $output ) {
            $return_result['type']      = 'success';
            $return_result['data_list'] = $output;
        }

        echo wp_json_encode( $return_result );
        die();
    }

    /**
     * Output the store product sorting options
     *
     * @since 3.8.2
     * @return void
     */
    public function store_products_orderby() {
        $store_products = dokan_get_option( 'store_products', 'dokan_appearance' );

        if ( ! empty( $store_products['hide_product_filter'] ) ) {
            return;
        }

        $orderby_options = dokan_store_product_catalog_orderby();
        $store_user      = dokan()->vendor->get( get_query_var( 'author' ) );
        $store_id        = $store_user->get_id();
        ?>
        <div class="dokan-store-products-filter-area dokan-clearfix">
            <form class="dokan-store-products-ordeby" method="get">
                <input type="text" name="product_name" class="product-name-search dokan-store-products-filter-search"
                        placeholder="<?php esc_attr_e( 'Enter product name', 'dokan-lite' ); ?>" autocomplete="off"
                        value="<?php echo isset( $_GET['product_name'] ) ? esc_attr( wc_clean( wp_unslash( $_GET['product_name'] ) ) ) : ''; ?>"
                        data-store_id="<?php echo esc_attr( $store_id ); ?>">
                <div id="dokan-store-products-search-result" class="dokan-ajax-store-products-search-result" aria-live="polite"></div>
                <input type="submit" name="search_store_products" class="search-store-products dokan-btn-theme"
                        value="<?php esc_attr_e( 'Search', 'dokan-lite' ); ?>">

                <?php if ( is_array( $orderby_options['catalogs'] ) && isset( $orderby_options['orderby'] ) ) : ?>
                    <select name="product_orderby" class="orderby orderby-search"
                            aria-label="<?php esc_attr_e( 'Shop order', 'dokan-lite' ); ?>"
                            onchange='if(this.value != 0) { this.form.submit(); }'>
                        <?php foreach ( $orderby_options['catalogs'] as $id => $name ) : ?>
                            <option
                                value="<?php echo esc_attr( $id ); ?>" <?php selected( $orderby_options['orderby'], $id ); ?>><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <input type="hidden" name="paged" value="1" />
            </form>
        </div>
        <?php
    }

    /**
     * Change bulk product status in vendor dashboard
     *
     * @since 2.8.6
     * @return void
     */
    public function bulk_product_status_change() {
        if ( ! current_user_can( 'dokan_delete_product' ) ) {
            return;
        }

        if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_key( $_POST['security'] ), 'bulk_product_status_change' ) ) {
            return;
        }
        if ( ! isset( $_POST['status'] ) || ! isset( $_POST['bulk_products'] ) ) {
            return;
        }

        $status = sanitize_text_field( wp_unslash( $_POST['status'] ) );
        // -1 means bluk action option value
        if ( '-1' === $status ) {
            return;
        }

        $products = array_map( 'absint', wp_unslash( $_POST['bulk_products'] ) );

        do_action( 'dokan_bulk_product_status_change', $status, $products );
    }

    /**
     * Bulk product delete
     *
     * @param string $action
     * @param object $products
     *
     * @return void
     */
    public function bulk_product_delete( $action, $products ) {
        if ( 'delete' !== $action || empty( $products ) ) {
            return;
        }

        do_action( 'dokan_product_bulk_delete', $products );
        foreach ( $products as $product_id ) {
            if ( dokan_is_product_author( $product_id ) ) {
                dokan()->product->delete( $product_id, true );
            }
        }
        do_action( 'dokan_product_bulk_deleted', $products );

        wp_safe_redirect( add_query_arg( [ 'message' => 'product_deleted' ], dokan_get_navigation_url( 'products' ) ) );
        exit;
    }

    /**
     * Triggers when admin quick edits products or bulk edit products from admin panel.
     * we are auto selecting all category ancestors here.
     *
     * @since 3.6.4
     *
     * @param object $product
     *
     * @return void
     */
    public function update_category_data_for_bulk_and_quick_edit( $product ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        if ( ! isset( $_REQUEST['woocommerce_quick_edit_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_REQUEST['woocommerce_quick_edit_nonce'] ), 'woocommerce_quick_edit_nonce' ) ) {
            return;
        }

        $this->update_product_categories( $product->get_id() );
    }

    /**
     * Triggers when admin saves/edits products.
     * we are auto selecting all category ancestors here.
     *
     * @since 3.6.4
     *
     * @param int $product_id
     *
     * @return void
     */
    public function update_category_data_for_new_and_update_product( $product_id ) {
        if ( ! is_admin() ) {
            return;
        }

        $this->update_product_categories( $product_id );
    }

    /**
     * Gets chosen categories and updated product categories.
     *
     * @since 3.6.4
     *
     * @param int $product_id
     *
     * @return void
     */
    private function update_product_categories( $product_id ) {
        $terms             = wp_get_post_terms( $product_id, 'product_cat', [ 'fields' => 'ids' ] );
        $chosen_categories = Helper::generate_chosen_categories( $terms );

        Helper::set_object_terms_from_chosen_categories( $product_id, $chosen_categories );
    }

    /**
     * Set product edit status
     *
     * @since 3.8.2
     *
     * @param int   $product_id
     *
     * @param array $all_statuses
     *
     * @return array
     */
    public function set_product_status( $all_statuses, int $product_id ) {
        if ( ! is_user_logged_in() ) {
            return [
                'draft' => dokan_get_post_status( 'draft' ),
            ];
        }

        $user_id = get_current_user_id();
        if ( ! dokan_is_seller_trusted( $user_id ) ) {
            unset( $all_statuses['publish'] );
        } else {
            unset( $all_statuses['pending'] );
        }

        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return $all_statuses;
        }

        switch ( $product->get_status() ) {
            case 'pending':
                $all_statuses['pending'] = dokan_get_post_status( 'pending' );
                break;

            case 'publish':
                $all_statuses['publish'] = dokan_get_post_status( 'publish' );
                unset( $all_statuses['pending'] );
                break;
        }

        return $all_statuses;
    }

    /**
     * Offer "Published" to a vendor whose products go live without review.
     *
     * @since 5.3.10 Moved from Dokan Pro.
     *
     * @param array $all_statuses Statuses the vendor can pick, as status => label.
     * @param int   $product_id   Product ID.
     *
     * @return array
     */
    public function offer_publish_status( $all_statuses, $product_id ) {
        $product = wc_get_product( $product_id );

        if ( ! $product ) {
            return $all_statuses;
        }

        $vendor_id = dokan_get_vendor_by_product( $product_id, true );

        if ( 'publish' !== dokan_get_default_product_status( $vendor_id ) ) {
            return $all_statuses;
        }

        $all_statuses['publish'] = dokan_get_post_status( 'publish' );

        // A product that is waiting for review can stay there; any other one has no use for that status.
        if ( 'pending' !== $product->get_status() ) {
            unset( $all_statuses['pending'] );
        }

        return $all_statuses;
    }

    /**
     * Apply the store-wide Product Status setting to the default status of a vendor's product.
     *
     * @since 5.3.10 Moved from Dokan Pro.
     *
     * @param string $status Default product status so far.
     *
     * @return string
     */
    public function apply_product_status_setting( $status ) {
        // Direct Publishing already publishes; every other vendor follows the store-wide setting.
        if ( 'publish' === $status ) {
            return $status;
        }

        return dokan_get_option( 'product_status', 'dokan_selling', 'pending' );
    }

    /**
     * Set new product email status to false
     *
     * @since 3.8.2
     *
     * @param int|WC_Product $product_id
     *
     * @return void
     */
    public function set_new_product_email_status( $product_id ) {
        if ( is_a( $product_id, 'WC_Product' ) ) {
            $product_id->update_meta_data( '_dokan_new_product_email_sent', 'no' );
        } else {
            update_post_meta( $product_id, '_dokan_new_product_email_sent', 'no' );
        }
    }

    /**
     * Remove product type filter if dokan pro does not exist.
     *
     * @since 3.8.2
     *
     * @param array $args
     *
     * @return array
     */
    public function remove_product_type_filter( $args ) {
        global $wp;

        if ( dokan_is_seller_dashboard() && isset( $wp->query_vars['products'] ) && ! function_exists( 'dokan_pro' ) ) {
            $args['product_types'] = '';
        }

        return $args;
    }

    /**
     * Display own product not punchable notice.
     *
     * @since 3.9.2
     *
     * @return void
     */
    public function own_product_not_purchasable_notice() {
        global $product;

        if ( ! dokan_is_product_author( $product->get_id() ) || 'auction' === $product->get_type() ) {
            return;
        }

        wc_print_notice( __( 'As this is your own product, the "Add to Cart" button has been removed. Please visit as a guest to view it.', 'dokan-lite' ), 'notice' );
    }

    /**
     * Filter the recipients of the product review notification.
     *
     * Right now, if someone leaves a review for a vendor product, the vendor is receiving a notification email.
     * This email notification should be sent to the admin instead of the vendor.
     *
     * @since 3.9.2
     *
     * @param array $emails
     * @param int   $comment_id
     *
     * @return array
     */
    public function product_review_notification_recipients( $emails, $comment_id ) {
        $comment = get_comment( $comment_id );

        $product = wc_get_product( $comment->comment_post_ID );
        if ( ! $product ) {
            // the comment is not for a product
            return $emails;
        }

        // Facilitate unsetting below without knowing the keys.
        $filtered_emails = array_flip( $emails );

        $vendor = dokan_get_vendor_by_product( $product->get_id() );
        if ( array_key_exists( $vendor->get_email(), $filtered_emails ) ) {
            unset( $filtered_emails[ $vendor->get_email() ] );
        }

        // revert the array flip
        $filtered_emails = array_flip( $filtered_emails );

        // get admin email
        $admin_email = get_option( 'admin_email' );
        if ( ! in_array( $admin_email, $filtered_emails, true ) ) {
            $filtered_emails[] = $admin_email;
        }

        return $filtered_emails;
    }

    /**
     * Add per product commission options
     * Moved from dokan pro in version 3.14.0
     *
     * @since 2.4.12
     *
     * @return void
     */
    public function add_per_product_commission_options() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $product          = wc_get_product( get_the_ID() );
        $admin_commission = $product->get_meta( '_per_product_admin_commission' );
        $additional_fee   = $product->get_meta( '_per_product_admin_additional_fee' );
        ?>

        <div class="commission show_if_simple show_if_variable show_if_booking">
            <p class="form-field dimensions_field">
                <label for="admin_commission">
                    <?php esc_html_e( 'Admin Commission', 'dokan-lite' ); ?>
                    <span
                        class="woocommerce-help-tip"
                        tabindex="0" for="admin_commission"
                        aria-label="<?php esc_attr_e( 'When the value is 0, no commissions will be deducted from this vendor.', 'dokan-lite' ); ?>"
                        data-tip="<?php esc_attr_e( 'When the value is 0, no commissions will be deducted from this vendor.', 'dokan-lite' ); ?>"
                    ></span>
                </label>

                <span class="wrapper">
                    <input type="hidden" value="fixed" name="_per_product_admin_commission_type">
                    <input id="admin_commission" class="input-text wc_input_price" min="0" max="100" type="text" name="_per_product_admin_commission" value="<?php echo esc_attr( wc_format_localized_price( $admin_commission ) ); ?>">
                    <span class="additional_fee">
                        <?php echo esc_html( '% &nbsp;&nbsp; +' ); ?>
                        <input class="input-text wc_input_price" type="text" name="_per_product_admin_additional_fee" value="<?php echo esc_attr( wc_format_localized_price( $additional_fee ) ); ?>">
                    </span>
                    <span class="combine-commission-description"></span>
                </span>
            </p>
        </div>

        <style type="text/css">
            .commission .wrapper input {
                width: 60px;
                float: none;
            }
            span.combine-commission-description {
                margin-left: 5px;
                font-size: 13px;
                font-style: italic;
            }
        </style>
        <?php
    }

    /**
     * Save per product commission options
     *  Moved from dokan pro in version 3.14.0
     *
     * @since 2.4.12
     *
     * @param integer $post_id
     * @param array   $data
     *
     * @return void
     */
    public static function save_per_product_commission_options( $post_id, $data = [] ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $commission_type  = Fixed::SOURCE;
        $admin_commission = '';
        $additional_fee   = '';
        $data             = empty( $data ) ? $_POST : $data; // phpcs:ignore

        if ( isset( $data['_per_product_admin_commission_type'] ) ) {
            $commission_type = ! empty( $data['_per_product_admin_commission_type'] ) ? sanitize_text_field( $data['_per_product_admin_commission_type'] ) : Fixed::SOURCE;
        }

        if ( isset( $data['_per_product_admin_commission'] ) ) {
            $_per_product_admin_commission = wc_format_decimal( sanitize_text_field( $data['_per_product_admin_commission'] ) );

            if ( 0 <= $_per_product_admin_commission && 100 >= $_per_product_admin_commission ) {
                $admin_commission = ( '' === $data['_per_product_admin_commission'] ) ? '' : $_per_product_admin_commission;
            }
        }

        if ( isset( $data['_per_product_admin_additional_fee'] ) ) {
            $additional_fee = ( '' === $data['_per_product_admin_additional_fee'] ) ? '' : sanitize_text_field( $data['_per_product_admin_additional_fee'] );

            if ( 0 > $additional_fee ) {
                $additional_fee = '';
            }

            $additional_fee = wc_format_decimal( $additional_fee );
        }

        dokan()->product->save_commission_settings(
            $post_id,
            [
                'type'       => $commission_type,
                'percentage' => $admin_commission,
                'flat'       => $additional_fee,
            ]
        );
    }

    /**
     * Keep a REST product save from changing the per-product admin commission unless a store admin sent it.
     *
     * Runs after WooCommerce has copied the request's meta onto the product, on its own product
     * routes (wc/v2, wc/v3) as well as Dokan's (dokan/v1, dokan/v3). A vendor's entries for these
     * keys — sent by key, or by a meta id that retargets the admin's row — are undone by putting
     * the stored values back, behind the same gate as save_per_product_commission_options().
     *
     * @since 5.3.5
     *
     * @param \WC_Data $product Product assembled from the request, not yet saved.
     *
     * @return \WC_Data
     */
    public function protect_per_product_commission_meta( $product ) {
        if ( ! $product instanceof WC_Product || current_user_can( 'manage_woocommerce' ) ) {
            return $product;
        }

        foreach ( ProductCommissionSettings::admin_only_meta_keys() as $key ) {
            // A stored value wins over anything the request carried; without one the key must not appear at all.
            if ( $product->get_id() && metadata_exists( 'post', $product->get_id(), $key ) ) {
                $product->update_meta_data( $key, get_post_meta( $product->get_id(), $key, true ) );
            } else {
                $product->delete_meta_data( $key );
            }
        }

        return $product;
    }

    /**
     * Add product brand taxonomy template
     *
     * @since 4.2.6
     *
     * @return void
     */
    public function add_product_brand_template_in_add_product(): void {
        dokan_get_template_part( 'products/product-brand', '', [ 'product_brands' => [] ] );
    }

    /**
     * Add product brand taxonomy template
     *
     * @since 4.0.4
     *
     * @param \WP_Post $post The post object of the product being edited.
     *
     * @return void
     */
    public function add_product_brand_template_in_edit_product( \WP_Post $post ): void {
        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return;
        }

        $product_brands = dokan()->product->get_brands( $post->ID );

        dokan_get_template_part( 'products/product-brand', '', [ 'product_brands' => $product_brands ] );
    }

    /**
     * Update product brands
     *
     * @since 4.0.4
     *
     * @param int   $product_id   The ID of the product being updated.
     * @param array $product_data The product data containing brand information.
     *
     * @return void
     */
    public function update_product_brands_by_id( int $product_id, array $product_data = array() ): void {
        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return;
        }

        $brand_ids = $product_data['product_brand'] ?? array();
        if ( ! count( $brand_ids ) ) {
            return;
		}
        dokan()->product->save_brands( $product_id, $brand_ids );
    }

    /**
     * Sync category data for commission
     *
     * @since 5.0.6
     *
     * @param int   $product_id   The ID of the product being created or updated.
     *
     * @return void
     */
    public function sync_category_data_for_commission( int $product_id ): void {
        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return;
        }

        $this->update_product_categories( $product_id );
    }
}

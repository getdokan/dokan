<?php

namespace WeDevs\Dokan\Product\VariableProduct;

use WeDevs\Dokan\Contracts\Hookable;
use WeDevs\Dokan\REST\ProductVariationController;
use WeDevs\Dokan\REST\ProductVariationControllerV2;

defined( 'ABSPATH' ) || exit;

/**
 * Variable products on the Vendor Dashboard.
 *
 * Every callback first asks dokan_is_variable_product_handled_by_lite(), so a Dokan Pro that still ships this feature keeps running its own copy alone.
 *
 * @since DOKAN_SINCE
 */
class Hooks implements Hookable {

    /**
     * Register hooks.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'dokan_product_types', [ $this, 'add_variable_product_type' ], 5 );
        add_filter( 'dokan_rest_api_class_map', [ $this, 'register_rest_controllers' ] );
        add_filter( 'woocommerce_ajax_admin_get_variations_args', [ $this, 'include_pending_variations' ] );
        add_filter( 'woocommerce_variable_children_args', [ $this, 'include_pending_variations' ] );
        add_action( 'woocommerce_save_product_variation', [ $this, 'set_variation_author_to_vendor' ] );
        add_action( 'dokan_product_edit_after_inventory_variants', [ $this, 'render_attributes_and_variations' ], 20, 2 );
        add_action( 'dokan_new_product_added', [ $this, 'save_variations_from_product_form' ], 12, 2 );
        add_action( 'dokan_product_updated', [ $this, 'save_variations_from_product_form' ], 12, 2 );
        add_action( 'dokan_new_product_added', [ $this, 'keep_posted_product_type' ], 99 );
        add_action( 'dokan_product_updated', [ $this, 'keep_posted_product_type' ], 99 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ], 20 );
    }

    /**
     * Let vendors pick the variable product type.
     *
     * @since DOKAN_SINCE
     *
     * @param array $product_types Product types a vendor can create, as slug => label.
     *
     * @return array
     */
    public function add_variable_product_type( $product_types ) {
        if ( dokan_is_variable_product_handled_by_lite() && is_array( $product_types ) ) {
            $product_types['variable'] = __( 'Variable', 'dokan-lite' );
        }

        return $product_types;
    }

    /**
     * Register the product variation REST controllers.
     *
     * @since DOKAN_SINCE
     *
     * @param array $class_map REST controllers, as file path => class name.
     *
     * @return array
     */
    public function register_rest_controllers( $class_map ) {
        if ( dokan_is_variable_product_handled_by_lite() ) {
            $class_map[ DOKAN_DIR . '/includes/REST/ProductVariationController.php' ]   = ProductVariationController::class;
            $class_map[ DOKAN_DIR . '/includes/REST/ProductVariationControllerV2.php' ] = ProductVariationControllerV2::class;
        }

        return $class_map;
    }

    /**
     * Keep the variations of a product that waits for review in WooCommerce's variation queries.
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Variation query arguments.
     *
     * @return array
     */
    public function include_pending_variations( $args ) {
        if ( dokan_is_variable_product_handled_by_lite() && isset( $args['post_status'] ) && is_array( $args['post_status'] ) && ! in_array( 'pending', $args['post_status'], true ) ) {
            $args['post_status'][] = 'pending';
        }

        return $args;
    }

    /**
     * Keep a variation saved in wp-admin under its product's vendor.
     *
     * @since DOKAN_SINCE
     *
     * @param int $variation_id Variation ID.
     *
     * @return void
     */
    public function set_variation_author_to_vendor( $variation_id ) {
        if ( ! is_admin() || ! dokan_is_variable_product_handled_by_lite() ) {
            return;
        }

        $variation = get_post( $variation_id );
        $vendor_id = $variation && $variation->post_parent ? (int) dokan_get_vendor_by_product( $variation->post_parent, true ) : 0;

        if ( ! $vendor_id || $vendor_id === (int) $variation->post_author ) {
            return;
        }

        wp_update_post(
            [
                'ID'          => $variation_id,
                'post_author' => $vendor_id,
            ]
        );

        /**
         * Fires after a variation saved in wp-admin was moved under its product's vendor.
         *
         * @since 2.9.13
         *
         * @param \WC_Product|false $product   The variable product.
         * @param int               $vendor_id Vendor ID.
         */
        do_action( 'dokan_after_override_variation_product_author', wc_get_product( $variation->post_parent ), $vendor_id );
    }

    /**
     * Print the attribute and variation section of the legacy product form.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_Post $post    Product post.
     * @param int      $post_id Product ID.
     *
     * @return void
     */
    public function render_attributes_and_variations( $post, $post_id ) {
        if ( ! dokan_is_variable_product_handled_by_lite() ) {
            return;
        }

        dokan_get_template_part(
            'products/product-variation', '', [
                'post_id'              => $post_id,
                'attribute_taxonomies' => wc_get_attribute_taxonomies(),
            ]
        );
    }

    /**
     * Save the variations posted with the legacy product form.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $product_id Product ID.
     * @param array $data       Posted product data.
     *
     * @return void
     */
    public function save_variations_from_product_form( $product_id, $data = [] ) {
        // Only the legacy form posts its variation rows with the product; REST saves must not run them.
        if ( ! dokan_is_variable_product_handled_by_lite() || ! isset( $_POST['dokan_update_product'] ) || 'variable' !== ( $data['product_type'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The product form handler verified it.
            return;
        }

        VariationSaver::save_from_product_form( (int) $product_id );
    }

    /**
     * Store the product type the vendor picked in the legacy product form once the product is saved.
     *
     * @since DOKAN_SINCE
     *
     * @param int $product_id Product ID.
     *
     * @return void
     */
    public function keep_posted_product_type( $product_id ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The product form handler verified it.
        if ( ! dokan_is_variable_product_handled_by_lite() || empty( $_POST['product_type'] ) ) {
            return;
        }

        // Saving the product writes back the type WooCommerce loaded it as, which is the one from before the switch.
        self::set_product_type( (int) $product_id, sanitize_title( wp_unslash( $_POST['product_type'] ) ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /**
     * Store the type of a product, and make WooCommerce forget the type it loaded the product as.
     *
     * @since DOKAN_SINCE
     *
     * @param int    $product_id   Product ID.
     * @param string $product_type Product type.
     *
     * @return void
     */
    public static function set_product_type( int $product_id, string $product_type ) {
        wp_set_object_terms( $product_id, $product_type, 'product_type' );

        \WC_Cache_Helper::invalidate_cache_group( 'product_' . $product_id );
        clean_post_cache( $product_id );
    }

    /**
     * Load the variation script on the legacy product form.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function enqueue_scripts() {
        // Attribute rows are printed by the product form, its "?edit=1" page and the forms of other product types, such as booking.
        if ( ! ( dokan_is_seller_dashboard() || dokan_is_product_edit_page() ) || ! dokan_is_variable_product_handled_by_lite() ) {
            return;
        }

        wp_enqueue_script( 'dokan-product-variation' );
    }
}

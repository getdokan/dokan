<?php

namespace WeDevs\Dokan\REST;

use WC_Product;
use WC_Product_Simple;
use WC_REST_Products_Controller;
use WeDevs\Dokan\CatalogMode\Helper as CatalogModeHelper;
use WeDevs\Dokan\Intelligence\Manager;
use WeDevs\Dokan\Intelligence\Services\Model;
use WeDevs\Dokan\ProductEditor\Elements;
use WeDevs\Dokan\ProductEditor\FormSchema;
use WeDevs\Dokan\ProductEditor\PayloadResolver;
use WeDevs\Dokan\Traits\VendorAuthorizable;
use WP_REST_Server;
use WP_REST_Response;
use WP_REST_Request;
use WP_Error;
use WeDevs\Dokan\Utilities\ProductUtil;

class ProductControllerV3 extends WC_REST_Products_Controller {

    use VendorAuthorizable;

    /**
     * Endpoint namespace
     *
     * @since 5.0.0
     *
     * @var string
     */
    protected $namespace = 'dokan/v3';

    /**
     * Whether the rest_pre_dispatch filter has already been registered.
     *
     * @since 5.0.0
     *
     * @var bool
     */
    private static $filter_registered = false;

    /**
     * Check if the current user can create a product.
     *
     * @since 5.0.0
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return true|WP_Error
     */
    public function create_item_permissions_check( $request ) {
        if ( ! current_user_can( 'dokan_add_product' ) ) {
            return new WP_Error( 'dokan_rest_cannot_create', __( 'You do not have permission to create products.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        if ( ! current_user_can( 'manage_woocommerce' ) && ! dokan_is_seller_enabled( dokan_get_current_user_id() ) ) {
            return new WP_Error( 'dokan_rest_cannot_create', __( 'Your account is not enabled for selling.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        return true;
    }

    /**
     * Check if the current user can view/update the given product.
     *
     * @since 5.0.0
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return true|WP_Error
     */
    public function check_permission( $request ) {
        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return new WP_Error( 'dokan_rest_cannot_edit', __( 'You do not have permission to edit products.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        if ( ! $this->check_ownership( $request ) ) {
            return new WP_Error( 'dokan_rest_cannot_view', __( 'You do not have permission to view/edit this product.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        return true;
    }

    /**
     * Whether the current user owns the product targeted by the request.
     *
     * Centralizes the per-product authorship gate shared by the update and delete
     * permission checks. A request without an `id` has no product to own, so it
     * passes here and the capability check stays the gate.
     *
     * @since 5.0.7
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return bool
     */
    protected function check_ownership( $request ): bool {
        $product_id = $request->get_param( 'id' );

        return ! $product_id || dokan_is_product_author( $product_id );
    }

    /**
     * Check if the current user has permission for batch operations.
     *
     * @since 5.0.0
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return true|WP_Error
     */
    public function batch_items_permissions_check( $request ) {
        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return new WP_Error( 'dokan_rest_cannot_batch', __( 'You do not have permission to batch update products.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        return true;
    }

    /**
     * Check ownership before a batched product update.
     *
     * WooCommerce's WC_REST_Controller::batch_items() calls this once per "update"
     * item, so this — not the route-level batch_items_permissions_check() — is where
     * a vendor is stopped from editing another vendor's product.
     *
     * @since 5.0.7
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return true|WP_Error
     */
    public function update_item_permissions_check( $request ) {
        return $this->check_permission( $request );
    }

    /**
     * Check ownership before a batched product delete.
     *
     * Mirrors update_item_permissions_check(); the batch route is the only delete
     * path the v3 controller exposes, so the ownership gate must live here.
     *
     * @since 5.0.7
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return true|WP_Error
     */
    public function delete_item_permissions_check( $request ) {
        if ( ! current_user_can( 'dokan_delete_product' ) ) {
            return new WP_Error( 'dokan_rest_cannot_delete', __( 'You do not have permission to delete products.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        if ( ! $this->check_ownership( $request ) ) {
            return new WP_Error( 'dokan_rest_cannot_delete', __( 'You do not have permission to delete this product.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        return true;
    }

    /**
     * Bulk create, update and delete items.
     *
     * Resolves each item's payload through PayloadResolver before delegating
     * to the parent WC_REST_Controller::batch_items().
     *
     * @since 5.0.0
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return array|WP_Error
     */
    public function batch_items( $request ) {
        $body = $request->get_json_params();

        if ( empty( $body ) ) {
            $body = $request->get_body_params();
        }

        foreach ( [ 'update', 'create' ] as $key ) {
            if ( ! empty( $body[ $key ] ) && is_array( $body[ $key ] ) ) {
                foreach ( $body[ $key ] as $index => $item ) {
                    $body[ $key ][ $index ] = PayloadResolver::resolve( $item );
                }
            }
        }

        $request->set_body( wp_json_encode( $body ) );

        return parent::batch_items( $request );
    }

    /**
     * Register the routes for products.
     *
     * @since 5.0.0
     *
     * @return void
     */
    public function register_routes() {
        if ( ! self::$filter_registered ) {
            add_filter( 'rest_pre_dispatch', [ $this, 'resolve_product_payload_before_validation' ], 1, 3 );
            self::$filter_registered = true;
        }

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => [ $this, 'create_item_permissions_check' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
                ],
                'schema' => [ $this, 'get_item_schema' ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'check_permission' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
                ],
                'schema' => [ $this, 'get_item_schema' ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/batch',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'batch_items' ],
                    'permission_callback' => [ $this, 'batch_items_permissions_check' ],
                ],
                'schema' => [ $this, 'get_public_batch_schema' ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/init/fields',
            [
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'init_form_fields' ],
					'permission_callback' => [ $this, 'check_permission' ],
				],
			]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)/fields',
            [
				'args' => [
					'id' => [
						'description' => __( 'Unique identifier for the object.', 'dokan-lite' ),
						'type'        => 'integer',
					],
				],
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_form_fields' ],
					'permission_callback' => [ $this, 'check_permission' ],
				],
			]
        );
    }

    /**
     * Create a product item.
     *
     * @since 5.0.0
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|WP_REST_Response
     */
    public function create_item( $request ) {
        $product = parent::create_item( $request );

        if ( is_wp_error( $product ) ) {
            return $this->clarify_download_error( $product );
        }

        $product_id = (int) $product->data['id'];
        $params     = $request->get_params();
        $this->populate_post_data( $params );

        do_action( 'dokan_new_product_added', $product_id, $params );

        return $product;
    }

    /**
     * Update a product item.
     *
     * @since 5.0.0
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|WP_REST_Response
     */
    public function update_item( $request ) {
        $product = parent::update_item( $request );

        if ( is_wp_error( $product ) ) {
            return $this->clarify_download_error( $product );
        }

        $product_id = (int) $product->data['id'];
        $params     = $request->get_params();
        $this->populate_post_data( $params );

        do_action( 'dokan_product_updated', $product_id, $params );

        return $product;
    }

    /**
     * Prepare a single product for create or update.
     *
     * Every save funnels through here - WooCommerce routes create, update and batch alike through
     * save_object() - so form-level validation runs once here instead of per endpoint, and it judges
     * the product WooCommerce assembled rather than the raw payload. The product itself is not written
     * until save_object() calls save() on what this returns, though the parent call can already have
     * created attachment records when a payload sends images by URL; the vendor form only ever sends
     * attachment ids.
     *
     * @since 5.0.16
     *
     * @param WP_REST_Request $request  Full details about the request.
     * @param bool            $creating Whether a new product is being created.
     *
     * @return WC_Data|WP_Error
     */
    protected function prepare_object_for_database( $request, $creating = false ) {
        // WooCommerce writes each image's title, alt text and source in the parent call, so other stores' images are screened first.
        $invalid = $this->screen_other_stores_images( $request, $creating );

        if ( is_wp_error( $invalid ) ) {
            return $invalid;
        }

        $product = parent::prepare_object_for_database( $request, $creating );

        if ( is_wp_error( $product ) ) {
            return $product;
        }

        $invalid = $this->validate_required_downloads( $request, $product );

        if ( is_wp_error( $invalid ) ) {
            return $invalid;
        }

        // On update only a requested status is moderated, like the v1 API; a create without status defaults to publish in WooCommerce.
        $this->enforce_publish_moderation( $product, $creating || isset( $request['status'] ) );

        $product = $this->apply_image_positions( $product, $request );

        $invalid = $this->validate_required_featured_image( $request, $product, $creating );

        if ( is_wp_error( $invalid ) ) {
            return $invalid;
        }

        $this->apply_catalog_mode( $product, $request );

        /**
         * Filters a vendor product prepared for the database, before it is saved.
         *
         * Scoped to vendor dashboard saves, unlike WooCommerce's own
         * `woocommerce_rest_pre_insert_product_object`. Return a WP_Error to reject the save, which
         * is how extensions enforce required fields they add to the product form.
         *
         * @since 5.0.16
         *
         * @param WC_Data         $product  Product assembled from the request, not yet saved.
         * @param WP_REST_Request $request  Full details about the request.
         * @param bool            $creating Whether a new product is being created.
         */
        $product = apply_filters( "dokan_rest_pre_insert_{$this->post_type}_object", $product, $request, $creating );

        // Existing buyers get added files and lose removed ones, the same permission sync the legacy editor runs before saving.
        if ( ! $creating && $product instanceof WC_Product && $product->is_downloadable() && null !== $request->get_param( Elements::DOWNLOADS ) ) {
            do_action( 'dokan_process_file_download', $product->get_id(), 0, $product->get_downloads() );
        }

        return $product;
    }

    /**
     * Set the product's catalog mode from the editor's fields, under the same rules that decide whether the editor shows them.
     *
     * A field that is not sent, or that the Store Admin does not allow, keeps its stored value.
     *
     * @since DOKAN_SINCE
     *
     * @param WC_Data         $product Product assembled from the request, not yet saved.
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return void
     */
    protected function apply_catalog_mode( $product, $request ): void {
        if ( ! $product instanceof WC_Product || 'auction' === $product->get_type() || ! CatalogModeHelper::current_user_can_edit_product_settings() ) {
            return;
        }

        $fields = [ 'hide_add_to_cart_button' => Elements::CATALOG_MODE_HIDE_ADD_TO_CART ];

        if ( CatalogModeHelper::hide_product_price_option_is_enabled_by_admin() ) {
            $fields['hide_product_price'] = Elements::CATALOG_MODE_HIDE_PRICE;
        }

        $submitted = [];

        foreach ( $fields as $key => $field_id ) {
            $value = $request->get_param( $field_id );

            if ( null !== $value ) {
                // Unlike wc_string_to_bool(), this also reads the stored "on" and "off".
                $submitted[ $key ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? 'on' : 'off';
            }
        }

        if ( ! $submitted ) {
            return;
        }

        $catalog_mode = array_merge( CatalogModeHelper::get_defaults(), CatalogModeHelper::get_catalog_mode_data_by_product( $product ), $submitted );

        // The price can be hidden only together with the Add to Cart button.
        if ( 'on' !== $catalog_mode['hide_add_to_cart_button'] ) {
            $catalog_mode['hide_product_price'] = 'off';
        }

        $product->update_meta_data( '_dokan_catalog_mode', $catalog_mode );
    }

    /**
     * Apply the vendor's default product status when a vendor asks for a live status, as the v1 API does.
     *
     * @since 5.3.3
     *
     * @param WC_Data $product          Product assembled from the request, not yet saved.
     * @param bool    $status_requested Whether the request sets the product's status.
     *
     * @return void
     */
    protected function enforce_publish_moderation( $product, bool $status_requested ): void {
        $live_statuses = [ 'publish', 'future' ];

        if ( ! $status_requested || ! $product instanceof WC_Product || ! in_array( $product->get_status(), $live_statuses, true ) || current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        // WooCommerce defaults a missing status to publish; a disabled vendor always gets pending.
        $vendor_id      = dokan_get_current_user_id();
        $allowed_status = dokan_is_seller_enabled( $vendor_id ) ? dokan_get_default_product_status( $vendor_id ) : 'pending';

        if ( 'publish' !== $allowed_status ) {
            $product->set_status( $allowed_status );
        }
    }

    /**
     * Refuse another store's image, unless the product already has it, and leave that image's own details alone.
     *
     * @since 5.3.11
     *
     * @param WP_REST_Request $request  Full details about the request.
     * @param bool            $creating Whether a new product is being created.
     *
     * @return true|WP_Error
     */
    protected function screen_other_stores_images( $request, bool $creating ) {
        $images = $request['images'];

        if ( ! is_array( $images ) || empty( $images ) ) {
            return true;
        }

        $product     = $creating ? false : wc_get_product( (int) $request['id'] );
        $current_ids = $product ? array_map( 'absint', array_merge( [ $product->get_image_id() ], $product->get_gallery_image_ids() ) ) : [];

        foreach ( $images as $index => $image ) {
            $attachment_id = is_array( $image ) ? absint( $image['id'] ?? 0 ) : 0;

            if ( ! $attachment_id || dokan_current_store_owns_image( $attachment_id ) ) {
                continue;
            }

            if ( ! in_array( $attachment_id, $current_ids, true ) ) {
                return new WP_Error(
                    'dokan_rest_product_invalid_image_owner',
                    /* translators: %s: attachment id */
                    sprintf( __( '#%s is an invalid image ID.', 'dokan-lite' ), $attachment_id ),
                    [ 'status' => 403 ]
                );
            }

            unset( $images[ $index ]['name'], $images[ $index ]['alt'], $images[ $index ]['src'] );
        }

        $request->set_param( 'images', $images );

        return true;
    }

    /**
     * Restore the vendor's featured/gallery split after WooCommerce has consumed `images`.
     *
     * WooCommerce takes the featured image from array index 0, and its v3 images schema has no
     * `position` at all, so a product saved with gallery images but no featured image loses its
     * first gallery image to the featured slot — with a single gallery image the gallery ends up
     * empty. PayloadResolver::resolve_images() tags every entry with the position the vendor
     * actually chose, so the split is reapplied here.
     *
     * Payloads this plugin did not resolve carry no positions and are left to WooCommerce.
     *
     * @since 5.0.19
     *
     * @param WC_Data|WC_Product $product Product assembled from the request, not yet saved.
     * @param WP_REST_Request    $request Full details about the request.
     *
     * @return WC_Data|WC_Product
     */
    protected function apply_image_positions( $product, $request ) {
        $images = $request['images'];

        // Nothing to restore: not a product, no images in the request, or an empty array WooCommerce already cleared.
        if ( ! $product instanceof WC_Product || ! is_array( $images ) || empty( $images ) ) {
            return $product;
        }

        $featured = 0;
        $gallery  = [];

        foreach ( $images as $image ) {
            if ( ! is_array( $image ) || ! isset( $image['id'], $image['position'] ) ) {
                return $product;
            }

            $id = absint( $image['id'] );

            if ( 0 === absint( $image['position'] ) ) {
                $featured = $id;
                continue;
            }

            $gallery[] = $id;
        }

        $product->set_image_id( $featured > 0 ? $featured : '' );
        $product->set_gallery_image_ids( $gallery );

        return $product;
    }

    /**
     * Reject a product saved without a featured image while the form marks "Feature Image" as required.
     *
     * @since 5.3.10
     *
     * @param WP_REST_Request $request  Full details about the request.
     * @param WC_Data         $product  Product assembled from the request, not yet saved.
     * @param bool            $creating Whether a new product is being created.
     *
     * @return WP_Error|null Error when the required image is missing, null otherwise.
     */
    protected function validate_required_featured_image( $request, $product, bool $creating ) {
        // Updates that leave the images alone, such as a bulk status change, keep whatever the product already has.
        if ( ! $product instanceof WC_Product || ( ! $creating && null === $request->get_param( 'images' ) ) ) {
            return null;
        }

        // Read the image this save sets: some product types, such as Simple Auctions, override get_image_id() to read the stored thumbnail.
        $changes  = $product->get_changes();
        $image_id = array_key_exists( 'image_id', $changes ) ? $changes['image_id'] : $product->get_image_id( 'edit' );

        if ( absint( $image_id ) > 0 ) {
            return null;
        }

        $product_type = $product->get_type();
        $field        = FormSchema::get_field( dokan()->product_editor->get_schema(), Elements::FEATURED_IMAGE_ID );

        if ( ! $field || ! FormSchema::is_required( $field, $product_type ) || ! FormSchema::is_visible( $field, $product_type ) ) {
            return null;
        }

        $label = FormSchema::get_label( $field, $product_type );
        $label = '' !== $label ? $label : __( 'Feature Image', 'dokan-lite' );

        return new WP_Error(
            'dokan_rest_product_image_required',
            sprintf(
                /* translators: %s: label of the featured image field. */
                __( '%s is required. Please upload a featured image.', 'dokan-lite' ),
                $label
            ),
            [ 'status' => 400 ]
        );
    }

    /**
     * Reject a downloadable product saved without a file while the form marks "Downloadable Files" as required.
     *
     * The required flag lives in the form schema, where Dokan Pro's Product Form Manager writes it, so it is
     * read back from the schema rather than hard-coded. Browser-side validation alone can be bypassed, which
     * is how incomplete downloadable products reach the review queue.
     *
     * Judged on the assembled product rather than on the payload, because the payload can be shaped to dodge
     * the rule: WooCommerce turns a product downloadable from `downloadable` alone and only reads `downloads`
     * when that key is sent, and it drops file-less rows in save_downloadable_files(). A save that leaves
     * both fields alone, such as quick edit, stays out of scope.
     *
     * Deliberately scoped to this one field: the schema marks several fields required that a partial form
     * never renders yet still submits empty - the quick-create modal omits the required Description - so
     * enforcing every required field here would reject those saves outright. Extensions that need their own
     * rules can hook `dokan_rest_pre_insert_product_object`.
     *
     * Product variations are out of reach here: WooCommerce saves them through WC_REST_Product_Variations_Controller,
     * which never enters this controller, so a downloadable variation is guarded in the browser only.
     *
     * @since 5.0.16
     *
     * @param WP_REST_Request $request Full details about the request.
     * @param WC_Data         $product Product assembled from the request, not yet saved.
     *
     * @return WP_Error|null Error when the required file is missing, null otherwise.
     */
    protected function validate_required_downloads( $request, $product ) {
        $touches_downloads = null !== $request->get_param( Elements::DOWNLOADS )
            || null !== $request->get_param( Elements::DOWNLOADABLE );

        if ( ! $touches_downloads || ! $product instanceof WC_Product ) {
            return null;
        }

        if ( ! $product->is_downloadable() ) {
            return null;
        }

        // WooCommerce drops rows on empty() alone, so a whitespace-only file still arrives here - and still saves when the field is optional.
        foreach ( $product->get_downloads() as $download ) {
            if ( '' !== trim( (string) $download->get_file() ) ) {
                return null;
            }
        }

        // Only a save with nothing attached needs the schema, which is expensive to build - and never its resolved values.
        $product_type = $product->get_type();
        $field        = FormSchema::get_field( dokan()->product_editor->get_schema(), Elements::DOWNLOADS );

        if ( ! $field || ! FormSchema::is_required( $field, $product_type ) || ! FormSchema::is_visible( $field, $product_type ) ) {
            return null;
        }

        $label = FormSchema::get_label( $field, $product_type );
        $label = '' !== $label ? $label : __( 'Downloadable Files', 'dokan-lite' );

        return new WP_Error(
            'dokan_rest_product_download_required',
            sprintf(
                /* translators: %s: label of the downloadable files field. */
                __( '%s is required. Please attach at least one downloadable file.', 'dokan-lite' ),
                $label
            ),
            [ 'status' => 400 ]
        );
    }

    /**
     * Replace WooCommerce's admin-oriented "approved download directory" rejection with vendor-friendly guidance.
     *
     * WooCommerce raises product_invalid_download whenever a downloadable file can't be used — most often because
     * its folder isn't an approved download directory — and tells the user to "contact a site administrator,"
     * which a vendor can't act on. The specific cause isn't exposed (the error code and data are generic) and
     * WooCommerce has already run the directory check, so rather than re-deriving it we simply restate the
     * message; the field's tooltip explains the approved-directory requirement up front.
     *
     * @since 5.0.6
     *
     * @param WP_Error $error Error returned from the parent WooCommerce REST save.
     *
     * @return WP_Error
     */
    protected function clarify_download_error( WP_Error $error ): WP_Error {
        if ( 'product_invalid_download' !== $error->get_error_code() ) {
            return $error;
        }

        return new WP_Error(
            $error->get_error_code(),
            __( 'The downloadable file could not be saved. Please pick a file from upload directory approved by the store admin.', 'dokan-lite' ),
            $error->get_error_data()
        );
    }

    /**
     * Keep each still-attached file on its stored download id.
     *
     * The product editor sends a file's attachment id as `id`; an unchanged URL keeps its stored id so buyers' permissions stay valid.
     * Ids are queued per URL, so two files sharing one URL each keep their own id instead of collapsing into one.
     *
     * @since 5.3.1
     *
     * @param WC_Product $product    Product being saved, still holding its stored downloads.
     * @param array      $downloads  Downloads from the request.
     * @param int        $deprecated Deprecated variation id, passed through to WooCommerce.
     *
     * @return WC_Product
     */
    protected function save_downloadable_files( $product, $downloads, $deprecated = 0 ) {
        $stored_ids = [];
        foreach ( $product->get_downloads() as $download_id => $download ) {
            $stored_ids[ $download->get_file() ][] = $download_id;
        }

        foreach ( $downloads as $key => $file ) {
            if ( isset( $file['file'] ) && ! empty( $stored_ids[ $file['file'] ] ) ) {
                $downloads[ $key ]['id'] = array_shift( $stored_ids[ $file['file'] ] );
            }
        }

        return parent::save_downloadable_files( $product, $downloads, $deprecated );
    }

    /**
     * Populate $_POST with resolved request params so legacy hooks
     * (e.g. dokan_new_product_added, dokan_product_updated consumers)
     * that read from $_POST continue to work.
     *
     * @since 5.0.0
     *
     * @param array $params Resolved request parameters.
     *
     * @return void
     */
    private function populate_post_data( array $params ): void {
        $_POST = array_merge( $_POST, $params ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    /**
     * Resolve product request body before schema validation runs (so WC schema sees WC-shaped payload).
     * Runs on rest_pre_dispatch so that schema_to_wc_api is applied before args validation.
     *
     * @param mixed            $result  Response to replace the short-circuit result with.
     * @param WP_REST_Server  $server  Server instance.
     * @param WP_REST_Request $request Request used to generate the response.
     *
     * @return mixed Unchanged result so dispatch continues; request body is modified in place.
     */
    public function resolve_product_payload_before_validation( $result, $server, $request ) {
        $route = $request->get_route();
        $route_normalized = trim( $route, '/' );
        $prefix = trim( $this->namespace . '/' . $this->rest_base, '/' );
        // Only resolve for create (dokan/v3/products) or update (dokan/v3/products/123), not for .../fields.
        if ( $route_normalized !== $prefix && ! preg_match( '#^' . preg_quote( $prefix, '#' ) . '/\d+$#', $route_normalized ) ) {
            return $result;
        }

        $params   = $request->get_params();
        $resolved = PayloadResolver::resolve( $params );
        $request->set_body( wp_json_encode( $resolved ) );
        return $result;
    }

    public function init_form_fields( $request ) {

        if ( ! dokan_is_seller_enabled( dokan_get_current_user_id() ) ) {
            return new WP_Error(
                'dokan_rest_product_init_error',
                __( 'Your account is not enabled for selling, please contact the admin', 'dokan-lite' ),
                [ 'status' => 401 ]
            );
        }

        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return new WP_Error(
                'dokan_rest_product_init_error',
                __( 'Invalid product ID.', 'dokan-lite' ),
                [ 'status' => 401 ]
            );
        }

        $product_id = $request->get_param( 'id' );
        $product = wc_get_product( $product_id );
        $is_new_product = false;

        if ( empty( $product_id ) ) {
            $product = new WC_Product_Simple();
            $product->set_status( 'auto-draft' );
            $product->set_name( '' );
            $product->save();
            $is_new_product = true;

            // Assign the current vendor as the product author.
            wp_update_post(
                [
                    'ID'          => $product->get_id(),
                    'post_author' => dokan_get_current_user_id(),
                ]
            );
            $product_id = $product->get_id();
        }
        // check if product exists and belongs to the current vendor
        if ( ! dokan_is_product_author( $product_id ) ) {
            return new WP_Error(
                'dokan_rest_product_init_error',
                __( 'Invalid product ID.', 'dokan-lite' ),
                [ 'status' => 404 ]
            );
        }

        $vendor_earning = dokan()->commission->get_earning_by_product( $product_id );
        $fields = dokan()->product_editor->get_schema( $product_id );

        // Preselect the requested product type on a brand-new product, e.g. the
        // "Add New Auction Product" button opens ...#/products/create?type=auction.
        $requested_type = (string) $request->get_param( 'type' );
        if ( $is_new_product && array_key_exists( $requested_type, wc_get_product_types() ) ) {
            foreach ( $fields as &$field ) {
                if ( Elements::TYPE === ( $field['id'] ?? '' ) ) {
                    $field['value'] = $requested_type;
                    break;
                }
            }
            unset( $field );
        }
        $layouts = FormSchema::get_layouts();
        $is_enabled = dokan_get_option( 'dokan_ai_image_gen_availability', 'dokan_ai', 'off' ) === 'on';
        $manager = dokan()->get_container()->get( Manager::class );
        $is_image_configured = $is_enabled && $manager->is_configured( Model::SUPPORTS_IMAGE );

        $args = [
            'form_items'             => $fields,
            'form_layouts'           => $layouts,
            'product_id'             => $product_id,
            'is_new_product'         => $is_new_product,
            'view_product_url'       => get_permalink( $product_id ),
            'vendor_earning'         => $vendor_earning,
            // "Add New Attribute Values" is a Dokan Pro setting, so a value it left behind does not count without it.
            'can_add_new_attribute'  => dokan()->is_pro_exists() && dokan_get_option( 'add_new_attribute', 'dokan_selling', 'off' ) === 'on',
            'ai_settings'            => [
                'ai_text_enable'    => $manager->is_configured(),
                'ai_image_enable'   => $is_image_configured,
            ],
            'products_url'           => dokan_get_navigation_url( 'products', true ),
        ];

        if ( ProductUtil::is_variable_product_handled_by_free() ) {
            $args['variation_form_layouts']              = FormSchema::get_variation_layouts();
            $args['is_variable_product_handled_by_free'] = true;
        }

        $data = apply_filters( 'dokan_product_editor_args', $args, $product_id, $product );

        return rest_ensure_response( $data );
    }

    /**
     * Get item fields for form manager
     *
     * @param WP_REST_Request $request Request data.
     *
     * @since 5.0.0
     *
     * @return WP_REST_Response|WP_Error
     */
    public function get_form_fields( $request ) {
        $product_id = $request->get_param( 'id' );
        $product    = wc_get_product( $product_id );
        $force      = $request->get_param( 'force' ) ?? false;

        if ( ! $product && ! $force ) {
            return new WP_Error( 'dokan_rest_product_invalid_id', __( 'Invalid product ID.', 'dokan-lite' ), [ 'status' => 404 ] );
        }

        $data = [
            'form_items'     => dokan()->product_editor->get_schema( $product_id ),
            'vendor_earning' => dokan()->commission->get_earning_by_product( $product_id ),
        ];

        $data = apply_filters( 'dokan_rest_prepare_product_editor_fields', $data, $product, $request );

        return rest_ensure_response( $data );
    }
}

<?php

namespace WeDevs\Dokan\REST;

use WC_Product_Variation;
use WC_REST_Product_Variations_Controller;
use WeDevs\Dokan\ProductEditor\Elements;
use WeDevs\Dokan\ProductEditor\VariationPayloadResolver;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * REST API product variations controller for Dokan v2.
 *
 * Extends WooCommerce's variation controller with Dokan vendor
 * permission checks and hook integration.
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 */
class ProductVariationControllerV2 extends WC_REST_Product_Variations_Controller {

    /**
     * Endpoint namespace.
     *
     * @since DOKAN_SINCE
     *
     * @var string
     */
    protected $namespace = 'dokan/v2';

    /**
     * User and product the running request was approved for.
     *
     * @since DOKAN_SINCE
     *
     * @var int[]
     */
    protected $approved_access = [];

    /**
     * Register the routes for product variations.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_routes() {
        // A static callback is added only once, however often the routes are registered.
        add_filter( 'rest_pre_dispatch', [ self::class, 'resolve_variation_payload_before_validation' ], 1, 3 );

        // Collection: GET (list) + POST (create).
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                'args'   => [
                    'product_id' => [
                        'description' => esc_html__( 'Unique identifier for the variable product.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                    'args'                => $this->get_collection_params(),
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Single: GET + PUT/PATCH + DELETE.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            [
                'args'   => [
                    'product_id' => [
                        'description' => esc_html__( 'Unique identifier for the variable product.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ],
                    'id'         => [
                        'description' => esc_html__( 'Unique identifier for the variation.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [ $this, 'delete_item' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                    'args'                => [
                        'force' => [
                            'default'     => true,
                            'type'        => 'boolean',
                            'description' => esc_html__( 'Whether to bypass trash and force deletion.', 'dokan-lite' ),
                        ],
                    ],
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Batch: PUT/PATCH.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/batch',
            [
                'args'   => [
                    'product_id' => [
                        'description' => esc_html__( 'Unique identifier for the variable product.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'batch_items' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // Generate: POST (create all variation combinations from attributes).
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/generate',
            [
                'args' => [
                    'product_id' => [
                        'description' => esc_html__( 'Unique identifier for the variable product.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ],
                    'delete'     => [
                        'description' => esc_html__( 'Deletes unused variations.', 'dokan-lite' ),
                        'type'        => 'boolean',
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'generate' ],
                    'permission_callback' => [ $this, 'check_variation_permission' ],
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );
    }

    /**
     * Resolve variation request body before WC schema validation.
     *
     * Runs VariationPayloadResolver::resolve() so the frontend can
     * send data using form field IDs and the server resolves types/keys.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed           $result  Response to replace the short-circuit result with.
     * @param \WP_REST_Server $server  Server instance.
     * @param WP_REST_Request $request Request used to generate the response.
     *
     * @return mixed Unchanged result so dispatch continues; request body is modified in place.
     */
    public static function resolve_variation_payload_before_validation( $result, $server, $request ) {
        // Match create (dokan/v2/products/123/variations) or update (dokan/v2/products/123/variations/456).
        if ( ! preg_match( '#^dokan/v2/products/\d+/variations(/\d+)?$#', trim( $request->get_route(), '/' ) ) ) {
            return $result;
        }

        $method = $request->get_method();
        if ( ! in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
            return $result;
        }

        $params   = $request->get_params();
        $resolved = VariationPayloadResolver::resolve( $params );
        $request->set_body( wp_json_encode( $resolved ) );

        return $result;
    }

    /**
     * Check if the current user has permission to manage variations for a product.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return bool|WP_Error
     */
    public function check_variation_permission( $request ) {
        $product_id = absint( $request['product_id'] );

        if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
            return new WP_Error(
                'dokan_rest_product_invalid_id',
                esc_html__( 'Invalid product ID.', 'dokan-lite' ),
                [ 'status' => 404 ]
            );
        }

        // Store Admins manage any product; a vendor or their staff only the vendor's own.
        if ( ! current_user_can( 'manage_woocommerce' ) && ! ( current_user_can( 'dokandar' ) && current_user_can( 'dokan_edit_product' ) && dokan_is_product_author( $product_id ) ) ) {
            return new WP_Error(
                'dokan_rest_cannot_manage_variation',
                esc_html__( 'You do not have permission to manage the variations of this product.', 'dokan-lite' ),
                [ 'status' => rest_authorization_required_code() ]
            );
        }

        // The check above covers this product only, so the request has to stay inside it.
        if ( ! $this->request_stays_within_product( $request, $product_id ) ) {
            return new WP_Error(
                'dokan_rest_product_variation_invalid_id',
                esc_html__( 'Invalid ID.', 'dokan-lite' ),
                [ 'status' => 404 ]
            );
        }

        // WooCommerce checks its own capabilities again on each variation, which vendor staff do not hold.
        $this->approved_access = [ get_current_user_id(), $product_id ];
        add_filter( 'woocommerce_rest_check_permissions', [ $this, 'allow_approved_product_variations' ], 10, 4 );

        return true;
    }

    /**
     * Let WooCommerce's own checks pass for the variations of the product the request was approved for.
     *
     * @since DOKAN_SINCE
     *
     * @param bool   $permission Whether WooCommerce allows the action.
     * @param string $context    Request context.
     * @param int    $object_id  Variation ID.
     * @param string $post_type  Post type.
     *
     * @return bool
     */
    public function allow_approved_product_variations( $permission, $context, $object_id, $post_type ) {
        if ( $this->post_type !== $post_type || ! $object_id || [ get_current_user_id(), (int) wp_get_post_parent_id( $object_id ) ] !== $this->approved_access ) {
            return $permission;
        }

        return true;
    }

    /**
     * Get the error of a request that sets an image of another store on a variation.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|null
     */
    protected function get_image_owner_error( $request ) {
        $attachment_id = is_array( $request['image'] ) ? absint( $request['image']['id'] ?? 0 ) : 0;
        $variation     = $attachment_id ? wc_get_product( absint( $request['id'] ?? 0 ) ) : false;

        // A vendor adds only their own store's images; the image a variation already has may stay.
        if ( ! $attachment_id || dokan_current_store_owns_image( $attachment_id ) || ( $variation && (int) $variation->get_image_id() === $attachment_id ) ) {
            return null;
        }

        return new WP_Error(
            'dokan_rest_product_invalid_image_owner',
            /* translators: %s: attachment id */
            sprintf( esc_html__( '#%s is an invalid image ID.', 'dokan-lite' ), $attachment_id ),
            [ 'status' => 403 ]
        );
    }

    /**
     * Whether every product and variation a request names is this product or one of its variations.
     *
     * A request names them in its URL, in its body and in each batch item.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request    Full details about the request.
     * @param int             $product_id Product the permission check approved.
     *
     * @return bool
     */
    protected function request_stays_within_product( $request, int $product_id ): bool {
        $url_params    = $request->get_url_params();
        $product_ids   = [ absint( $url_params['product_id'] ?? $product_id ) ];
        $variation_ids = [ absint( $request['id'] ?? 0 ) ];
        $query_params  = $request->get_query_params();

        foreach ( [ 'create', 'update', 'delete' ] as $batch_type ) {
            // WooCommerce reads a batch list from the query string a second time, past this check, so a list belongs in the body.
            if ( is_array( $query_params[ $batch_type ] ?? null ) ) {
                return false;
            }

            // The generate route also takes a boolean `delete`; only batch lists carry items.
            if ( ! is_array( $request[ $batch_type ] ) ) {
                continue;
            }

            foreach ( $request[ $batch_type ] as $item ) {
                $product_ids[]   = is_array( $item ) && isset( $item['product_id'] ) ? absint( $item['product_id'] ) : $product_id;
                $variation_ids[] = absint( is_array( $item ) ? ( $item['id'] ?? 0 ) : $item );
            }
        }

        if ( array_diff( $product_ids, [ $product_id ] ) ) {
            return false;
        }

        $variation_ids = array_filter( $variation_ids );
        _prime_post_caches( $variation_ids, false, false );

        foreach ( $variation_ids as $variation_id ) {
            if ( 'product_variation' !== get_post_type( $variation_id ) || (int) wp_get_post_parent_id( $variation_id ) !== $product_id ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Create the variations a product is missing, one for each combination of its attributes.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function generate( $request ) {
        // The editor asks for the missing combinations only, so a new variation takes no values from the request.
        unset( $request['default_values'], $request['meta_data'] );

        return parent::generate( $request );
    }

    /**
     * Bulk create, update and delete variations.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return array|WP_Error
     */
    public function batch_items( $request ) {
        $product_id = absint( $request->get_url_params()['product_id'] ?? 0 );

        // Variations start without an order of their own, so the full set is numbered before a page of it is reordered.
        if ( array_filter( array_column( array_filter( (array) $request['update'], 'is_array' ), 'menu_order' ), 'is_numeric' ) ) {
            \WC_Data_Store::load( 'product' )->sort_all_product_variations( $product_id );
        }

        return parent::batch_items( $request );
    }

    /**
     * Prepare objects query.
     *
     * Forces variations to be sorted by menu_order (ASC) then ID (ASC),
     * matching WooCommerce admin behavior.
     *
     * @since DOKAN_SINCE
     *
     * @param array           $prepared_args Prepared arguments.
     * @param WP_REST_Request $request       Request object.
     *
     * @return array
     */
    protected function prepare_objects_query( $request ) {
        $args = parent::prepare_objects_query( $request );

        $args['orderby'] = [
            'menu_order' => 'ASC',
            'ID'         => 'ASC',
        ];

        return $args;
    }

    /**
     * Prepare a single variation for response.
     *
     * Keeps all original WC response data and transforms the attributes
     * to the FormSchema format (with options and selected_value).
     *
     * @since DOKAN_SINCE
     *
     * @param \WC_Product_Variable     $product  Product data.
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function prepare_object_for_response( $product, $request ) {
        $response       = parent::prepare_object_for_response( $product, $request );
        $parent_product = wc_get_product( $product->get_parent_id() );

        if ( ! $parent_product ) {
            return $response;
        }

        $data             = $response->get_data();
        $attribute_values = $product->get_attributes( 'edit' );
        $formatted_attrs  = [];

        foreach ( $parent_product->get_attributes( 'edit' ) as $attribute ) {
            if ( ! $attribute->get_variation() ) {
                continue;
            }

            $attr_key     = sanitize_title( $attribute->get_name() );
            $selected_val = $attribute_values[ $attr_key ] ?? '';
            $options      = [];
            $selected     = null;

            $is_taxonomy = $attribute->is_taxonomy();

            foreach ( $is_taxonomy ? (array) $attribute->get_terms() : $attribute->get_options() as $option ) {
                $term = $is_taxonomy ? $option : null;
                $opt  = [
                    'value' => $term ? $term->slug : $option,
                    'label' => apply_filters( 'woocommerce_variation_option_name', $term ? $term->name : $option, $term, $attribute->get_name(), $parent_product ),
                ];

                $options[] = $opt;

                if ( $selected_val === $opt['value'] ) {
                    $selected = $opt;
                }
            }

            $formatted_attrs[] = [
                'label'          => wc_attribute_label( $attribute->get_name() ),
                'value'          => $attr_key,
                'selected_value' => $selected,
                'options'        => $options,
            ];
        }

        $data['attributes'] = $formatted_attrs;
        $response->set_data( $data );

        return $response;
    }

    /**
     * Prepare a variation for the database.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request  Full details about the request.
     * @param bool            $creating Whether a new variation is being created.
     *
     * @return \WC_Data|WP_Error
     */
    protected function prepare_object_for_database( $request, $creating = false ) {
        $variation = parent::prepare_object_for_database( $request, $creating );

        // Existing buyers get added files and lose removed ones, as when a product is saved.
        if ( ! $creating && $variation instanceof WC_Product_Variation && $variation->is_downloadable() && null !== $request->get_param( Elements::DOWNLOADS ) ) {
            do_action( 'dokan_process_file_download', $variation->get_parent_id(), $variation->get_id(), $variation->get_downloads() );
        }

        return $variation;
    }

    /**
     * Keep each unchanged file on its stored download id, as ProductControllerV3 does, so buyers keep their downloads.
     *
     * @since DOKAN_SINCE
     *
     * @param WC_Product_Variation $product    Variation being saved, still holding its stored downloads.
     * @param array                $downloads  Downloads from the request.
     * @param int                  $deprecated Deprecated variation id, passed through to WooCommerce.
     *
     * @return WC_Product_Variation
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
     * Create a single variation.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function create_item( $request ) {
        $response = $this->get_image_owner_error( $request ) ?? parent::create_item( $request );

        if ( ! is_wp_error( $response ) ) {
            $variation_id = (int) $response->data['id'];
            $object       = wc_get_product( $variation_id );

            do_action( "dokan_rest_insert_{$this->post_type}_object", $object, $request, true );
        }

        return $response;
    }

    /**
     * Update a single variation.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( $request ) {
        $response = $this->get_image_owner_error( $request ) ?? parent::update_item( $request );

        if ( ! is_wp_error( $response ) ) {
            $variation_id = (int) $response->data['id'];
            $object       = wc_get_product( $variation_id );

            do_action( "dokan_rest_insert_{$this->post_type}_object", $object, $request, false );
        }

        return $response;
    }

    /**
     * Delete a single variation.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function delete_item( $request ) {
        $variation_id = absint( $request['id'] );
        $object       = wc_get_product( $variation_id );
        $response     = parent::delete_item( $request );

        if ( ! is_wp_error( $response ) && $object ) {
            do_action( "dokan_rest_delete_{$this->post_type}_object", $object, $response, $request );
        }

        return $response;
    }
}

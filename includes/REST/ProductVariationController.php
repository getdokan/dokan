<?php

namespace WeDevs\Dokan\REST;

use WC_Data;
use WC_Product;
use WC_Product_Variation;
use WeDevs\Dokan\Product\ProductAttribute;
use WP_Error;
use WP_REST_Response;
use WP_REST_Server;
use WP_REST_Request;

/**
 * Product Variation controller
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 *
 * @package dokan
 */
class ProductVariationController extends ProductController {

    /**
     * Endpoint namespace.
     *
     * @var string
     */
    protected $namespace = 'dokan/v1';

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'products/(?P<product_id>[\d]+)/variations';

    /**
     * Post type.
     *
     * @var string
     */
    protected $post_type = 'product_variation';

    /**
     * Register the routes for products.
     */
    public function register_routes() {
        register_rest_route(
            $this->namespace, '/' . $this->rest_base, array(
                'args' => array(
                    'product_id' => array(
                        'description' => esc_html__( 'Unique identifier for the variable product.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_items' ),
                    'permission_callback' => array( $this, 'get_product_permissions_check' ),
                    'args'                => $this->get_collection_params(), // @phpstan-ignore-line
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create_item' ),
                    'permission_callback' => array( $this, 'create_product_permissions_check' ),
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ), // @phpstan-ignore-line
                ),
                'schema' => array( $this, 'get_public_item_schema' ),
            )
        );
        register_rest_route(
            $this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', array(
                'args' => array(
                    'product_id' => array(
                        'description' => esc_html__( 'Unique identifier for the variable product.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ),
                    'id' => array(
                        'description' => esc_html__( 'Unique identifier for the variation.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_item' ),
                    'permission_callback' => array( $this, 'get_single_product_permissions_check' ),
                ),
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_item' ),
                    'permission_callback' => array( $this, 'update_product_permissions_check' ),
                    'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ), // @phpstan-ignore-line
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_item' ),
                    'permission_callback' => array( $this, 'delete_product_permissions_check' ),
                ),

                'schema' => array( $this, 'get_public_item_schema' ),
            )
        );

        register_rest_route(
            $this->namespace, '/' . $this->rest_base . '/batch', array(
                'args'   => array(
                    'product_id' => array(
                        'description' => esc_html__( 'Product ID for which variations will be managed.', 'dokan-lite' ),
                        'type'        => 'integer',
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'batch_items' ),
                    'permission_callback' => array( $this, 'batch_items_permissions_check' ),
                    'validate_callback'   => array( $this, 'validate_batch_items' ),
                    'args'                => rest_get_endpoint_args_for_schema( $this->get_batch_schema(), WP_REST_Server::EDITABLE ), // @phpstan-ignore-line
                ),
                'schema' => array( $this, 'get_batch_schema' ),
            )
        );
    }

    /**
     * Get a collection of posts.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_Error|WP_REST_Response
     */
    public function get_items( $request ) {
        // On a list, `id` is the vendor a Store Admin lists for, not a variation.
        $scope_error = $this->get_variation_scope_error( $request, false );

        if ( $scope_error ) {
            return $scope_error;
        }

        // Get variations
        $args = apply_filters(
            'woocommerce_ajax_admin_get_variations_args', [
				'post_status' => wp_parse_args( [ 'private', 'publish' ], $this->post_status ),
			], $request->get_param( 'product_id' )
        );

        /**
         * We have to set `post_status` in this way because in dokan lite it checks for `status` in dokan lite `ProductController.php` and
         * `post_status` in `DokanRESTController.php` if not found the status is updating  and the variations goes blank, see the issue and links as provided below.
         *
         * @see https://github.com/getdokan/dokan/blob/e1e8dd1b26ddd46a45f76bec32dc1b7bdc00d5db/includes/REST/ProductController.php#L632
         * @see https://github.com/getdokan/dokan/blob/e1e8dd1b26ddd46a45f76bec32dc1b7bdc00d5db/includes/Abstracts/DokanRESTController.php#L298
         *
         * @issue https://github.com/getdokan/plugin-vendor-dashboard/pull/119#issuecomment-2272773255
         */
        $request->set_param( 'post_status', $args['post_status'] );
        $request->set_param( 'status', $args['post_status'] );

        $response = parent::get_items( $request ); // @phpstan-ignore-line

        $data = $response->get_data();

        $loop = 0;

        foreach ( $data as $key => $item ) {
            $data[ $key ]['menu_order'] = $loop;

            ++$loop;
        }

        $response->set_data( $data );

        return $response;
    }

    /**
     * Get a variation of the product in the route.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|WP_REST_Response
     */
    public function get_item( $request ) {
        return $this->get_variation_scope_error( $request ) ?? parent::get_item( $request ); // @phpstan-ignore-line
    }

    /**
     * Keep a variation with the vendor of its product, whoever saved it.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request   Full details about the request.
     * @param int             $object_id Variation ID.
     *
     * @return void
     */
    public function update_post_author_if_needed( WP_REST_Request $request, int $object_id ) {
        $vendor_id = (int) get_post_field( 'post_author', wp_get_post_parent_id( $object_id ) );

        if ( $vendor_id && (int) get_post_field( 'post_author', $object_id ) !== $vendor_id ) {
            wp_update_post(
                [
                    'ID'          => $object_id,
                    'post_author' => $vendor_id,
                ]
            );
        }
    }

    /**
     * Prepare objects query.
     *
     * @since  DOKAN_SINCE
     *
     * @param  WP_REST_Request $request Full details about the request.
     * @return array
     */
    protected function prepare_items_query( $prepared_args = array(), $request = null ) {
        $args = parent::prepare_items_query( $prepared_args, $request ); // @phpstan-ignore-line

        $args['orderby'] = [
            'menu_order' => 'ASC',
            'ID'         => 'ASC',
        ];

        return apply_filters( 'dokan_pro_api_get_product_variations_args', $args );
    }

    /**
     * Get the error of a request that leaves the products of the current vendor.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request        Full details about the request.
     * @param bool            $with_variation Whether the request names a variation in `id`.
     *
     * @return WP_Error|null
     */
    protected function get_variation_scope_error( $request, bool $with_variation = true ) {
        $product_id   = absint( $request['product_id'] );
        $variation_id = $with_variation ? absint( $request['id'] ?? 0 ) : 0;
        $url_params   = $request->get_url_params();

        // The handlers read the product from the body or the route, so a request may name only the route's.
        if ( isset( $url_params['product_id'] ) && absint( $url_params['product_id'] ) !== $product_id ) {
            return new WP_Error(
                'dokan_rest_invalid_product_id',
                esc_html__( 'Invalid product ID.', 'dokan-lite' ),
                [ 'status' => 400 ]
            );
        }

        // A variation is reached through its own product only: saved under another product it would move there.
        if ( $variation_id && (int) wp_get_post_parent_id( $variation_id ) !== $product_id ) {
            return new WP_Error(
                "dokan_rest_{$this->post_type}_invalid_id",
                esc_html__( 'Invalid ID.', 'dokan-lite' ),
                [ 'status' => 404 ]
            );
        }

        // Store Admins manage the variations of any product; a vendor works inside a product of their own.
        if ( current_user_can( 'manage_woocommerce' ) || ( 'product' === get_post_type( $product_id ) && dokan_is_product_author( $product_id ) ) ) {
            return null;
        }

        return new WP_Error(
            'dokan_rest_cannot_edit',
            esc_html__( 'Sorry, you are not allowed to manage variations of this product.', 'dokan-lite' ),
            [ 'status' => rest_authorization_required_code() ]
        );
    }

    /**
     * Validation before create variation item
     *
     * @param WP_REST_Request $request
     *
     * @since DOKAN_SINCE
     *
     * @return bool|WP_Error
     */
    public function validation_before_create_item( $request ) {
        $variable_product_id = $request->get_param( 'product_id' );
        $variable_product    = wc_get_product( $variable_product_id );

        if ( ! $variable_product ) {
            return new WP_Error(
                'invalid_product_id',
                esc_html__( 'Invalid product id to create variations.', 'dokan-lite' ),
                [ 'status' => 404 ]
            );
        }

        return true;
    }

    /**
     * Validation before create variation item
     *
     * @param WP_REST_Request $request
     *
     * @since DOKAN_SINCE
     *
     * @return bool|WP_Error
     */
    public function validate_batch_items( $request ) {
        $data = $request->get_params();

        if ( isset( $data['update'] ) && is_array( $data['update'] ) ) {
            foreach ( $data['update'] as $key => $item ) {
                if ( isset( $item['regular_price'] ) && ( ! empty( $item['regular_price'] ) && ! is_numeric( $item['regular_price'] ) ) ) {
                    return new WP_Error(
                        'invalid_param',
                        /* translators: %d: decimal */
                        sprintf( esc_html__( 'Param update[%d][regular_price] is not of type number or an empty value', 'dokan-lite' ), $key ),
                        [
                            'status' => 400,
                        ]
                    );
                }
            }
        }

        return true;
    }

    /**
     * Check if a given request has access to batch modification of items.
     *
     * @since DOKAN_SINCE
     *
     * @param  WP_REST_Request $request Details about the request.
     *
     * @return bool|WP_Error
     */
    public function batch_items_permissions_check( $request ) {
        // Store admins/shop managers may batch-manage any product's variations.
        if ( current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        if ( ! current_user_can( 'dokandar' ) || ! current_user_can( 'dokan_edit_product' ) ) {
            return false;
        }

        // A vendor batch-manages the variations of a product of their own only.
        return $this->get_variation_scope_error( $request ) ?? true;
    }

    /**
     * Get product data.
     *
     * @param WC_Product      $data_object Product instance.
     * @param WP_REST_Request $request     Request
     *
     * @return WP_REST_Response
     */
    protected function prepare_data_for_response( $data_object, $request ) {
        $data = array(
            'id'                    => $data_object->get_id(),
            'date_created'          => wc_rest_prepare_date_response( $data_object->get_date_created(), false ),
            'date_created_gmt'      => wc_rest_prepare_date_response( $data_object->get_date_created() ),
            'date_modified'         => wc_rest_prepare_date_response( $data_object->get_date_modified(), false ),
            'date_modified_gmt'     => wc_rest_prepare_date_response( $data_object->get_date_modified() ),
            'description'           => wc_format_content( $data_object->get_description() ),
            'permalink'             => $data_object->get_permalink(),
            'sku'                   => $data_object->get_sku(),
            'price'                 => $data_object->get_price(),
            'regular_price'         => $data_object->get_regular_price(),
            'sale_price'            => $data_object->get_sale_price(),
            'date_on_sale_from'     => wc_rest_prepare_date_response( $data_object->get_date_on_sale_from(), false ),
            'date_on_sale_from_gmt' => wc_rest_prepare_date_response( $data_object->get_date_on_sale_from() ),
            'date_on_sale_to'       => wc_rest_prepare_date_response( $data_object->get_date_on_sale_to(), false ),
            'date_on_sale_to_gmt'   => wc_rest_prepare_date_response( $data_object->get_date_on_sale_to() ),
            'on_sale'               => $data_object->is_on_sale(),
            'visible'               => $data_object->is_visible(),
            'purchasable'           => $data_object->is_purchasable(),
            'virtual'               => $data_object->is_virtual(),
            'downloadable'          => $data_object->is_downloadable(),
            'downloads'             => $this->get_downloads( $data_object ), // @phpstan-ignore-line
            'download_limit'        => '' !== $data_object->get_download_limit() ? (int) $data_object->get_download_limit() : -1,
            'download_expiry'       => '' !== $data_object->get_download_expiry() ? (int) $data_object->get_download_expiry() : -1,
            'tax_status'            => $data_object->get_tax_status(),
            'tax_class'             => $data_object->get_tax_class(),
            'manage_stock'          => $data_object->managing_stock(),
            'stock_quantity'        => $data_object->get_stock_quantity(),
            'in_stock'              => $data_object->is_in_stock(),
            'backorders'            => $data_object->get_backorders(),
            'backorders_allowed'    => $data_object->backorders_allowed(),
            'backordered'           => $data_object->is_on_backorder(),
            'weight'                => $data_object->get_weight(),
            'dimensions'            => array(
                'length'            => $data_object->get_length(),
                'width'             => $data_object->get_width(),
                'height'            => $data_object->get_height(),
            ),
            'length'                => $data_object->get_length(),
            'width'                 => $data_object->get_width(),
            'height'                => $data_object->get_height(),
            'shipping_class'        => $data_object->get_shipping_class(),
            'shipping_class_id'     => $data_object->get_shipping_class_id(),
            'image'                 => current( $this->get_images( $data_object ) ), // @phpstan-ignore-line
            'attributes'            => $this->get_attributes( $data_object ), // @phpstan-ignore-line
            'menu_order'            => $data_object->get_menu_order(),
            'meta_data'             => $data_object->get_meta_data(),
        );

        $response = rest_ensure_response( $data );
        $response->add_links( $this->prepare_links( $data_object, $request ) ); // @phpstan-ignore-line

        return apply_filters( "dokan_rest_prepare_{$this->post_type}_object", $response, $data_object );
    }

    /**
     * Prepare a single variation for create or update.
     *
     * @param  WP_REST_Request $request Request object.
     * @param  bool            $creating If is creating a new object.
     *
     * @return WP_Error|WC_Data
     */
    protected function prepare_object_for_database( $request, $creating = false ) {
        $scope_error = $this->get_variation_scope_error( $request );

        if ( $scope_error ) {
            return $scope_error;
        }

        if ( isset( $request['id'] ) ) {
            $variation = wc_get_product( absint( $request['id'] ) );
        } else {
            $variation = new WC_Product_Variation();
        }

        $variation->set_parent_id( absint( $request['product_id'] ) );

        // Status.
        if ( isset( $request['visible'] ) ) {
            $variation->set_status( false === $request['visible'] ? 'private' : 'publish' );
        }

        // SKU.
        if ( isset( $request['sku'] ) ) {
            $variation->set_sku( wc_clean( $request['sku'] ) );
        }

        // Thumbnail.
        if ( isset( $request['image'] ) ) {
            if ( is_array( $request['image'] ) ) {
                $image             = $request['image'];
                $image['position'] = 0;

                $variation = $this->set_product_images( $variation, array( $image ) ); // @phpstan-ignore-line
            } else {
                $variation->set_image_id( '' );
            }
        }

        // Virtual variation.
        if ( isset( $request['virtual'] ) ) {
            $variation->set_virtual( $request['virtual'] );
        }

        // Downloadable variation.
        if ( isset( $request['downloadable'] ) ) {
            $variation->set_downloadable( $request['downloadable'] );
        }

        // Downloads.
        if ( $variation->get_downloadable() ) {
            // Downloadable files.
            if ( isset( $request['downloads'] ) && is_array( $request['downloads'] ) ) {
                $variation = $this->save_downloadable_files( $variation, $request['downloads'] ); // @phpstan-ignore-line
            }

            // Download limit.
            if ( isset( $request['download_limit'] ) ) {
                $variation->set_download_limit( $request['download_limit'] );
            }

            // Download expiry.
            if ( isset( $request['download_expiry'] ) ) {
                $variation->set_download_expiry( $request['download_expiry'] );
            }
        }

        // Shipping data.
        $variation = $this->save_product_shipping_data( $variation, $request ); // @phpstan-ignore-line

        // Stock handling.
        if ( isset( $request['manage_stock'] ) ) {
            $variation->set_manage_stock( $request['manage_stock'] );
        }

        if ( isset( $request['in_stock'] ) ) {
            $variation->set_stock_status( true === $request['in_stock'] ? 'instock' : 'outofstock' );
        }

        if ( isset( $request['backorders'] ) ) {
            $variation->set_backorders( $request['backorders'] );
        }

        if ( $variation->get_manage_stock() ) {
            if ( isset( $request['stock_quantity'] ) ) {
                $variation->set_stock_quantity( $request['stock_quantity'] );
            } elseif ( isset( $request['inventory_delta'] ) ) {
                $stock_quantity  = wc_stock_amount( $variation->get_stock_quantity() );
                $stock_quantity += wc_stock_amount( $request['inventory_delta'] );
                $variation->set_stock_quantity( $stock_quantity );
            }
        } else {
            $variation->set_backorders( 'no' );
            $variation->set_stock_quantity( '' );
        }

        // Regular Price.
        if ( isset( $request['regular_price'] ) ) {
            $variation->set_regular_price( $request['regular_price'] );
        }

        // Sale Price.
        if ( isset( $request['sale_price'] ) ) {
            $variation->set_sale_price( $request['sale_price'] );
        }

        if ( isset( $request['date_on_sale_from'] ) ) {
            $variation->set_date_on_sale_from( $request['date_on_sale_from'] );
        }

        if ( isset( $request['date_on_sale_from_gmt'] ) ) {
            $variation->set_date_on_sale_from( $request['date_on_sale_from_gmt'] ? strtotime( $request['date_on_sale_from_gmt'] ) : null );
        }

        if ( isset( $request['date_on_sale_to'] ) ) {
            $variation->set_date_on_sale_to( $request['date_on_sale_to'] );
        }

        if ( isset( $request['date_on_sale_to_gmt'] ) ) {
            $variation->set_date_on_sale_to( $request['date_on_sale_to_gmt'] ? strtotime( $request['date_on_sale_to_gmt'] ) : null );
        }

        // Tax class.
        if ( isset( $request['tax_class'] ) ) {
            $variation->set_tax_class( $request['tax_class'] );
        }

        // Description.
        if ( isset( $request['description'] ) ) {
            $variation->set_description( wp_kses_post( $request['description'] ) );
        }

        // Update taxonomies.
        if ( isset( $request['attributes'] ) ) {
            $attributes        = array();
            $parent            = wc_get_product( $variation->get_parent_id() );
            $parent_attributes = $parent->get_attributes();

            foreach ( $request['attributes'] as $attribute ) {
                $attribute_id   = 0;
                $attribute_name = '';

                // Check ID for global attributes or name for product attributes.
                if ( ! empty( $attribute['id'] ) ) {
                    $attribute_id   = absint( $attribute['id'] );
                    $attribute_name = wc_attribute_taxonomy_name_by_id( $attribute_id );
                } elseif ( ! empty( $attribute['name'] ) ) {
                    $attribute_name = sanitize_title( $attribute['name'] );
                }

                if ( ! $attribute_id && ! $attribute_name ) {
                    continue;
                }

                if ( ! isset( $parent_attributes[ $attribute_name ] ) || ! $parent_attributes[ $attribute_name ]->get_variation() ) {
                    continue;
                }

                $attribute_key   = sanitize_title( $parent_attributes[ $attribute_name ]->get_name() );
                $attribute_value = isset( $attribute['option'] ) ? wc_clean( stripslashes( $attribute['option'] ) ) : '';

                if ( $parent_attributes[ $attribute_name ]->is_taxonomy() ) {
                    // If dealing with a taxonomy, we need to get the slug from the name posted to the API.
                    // @codingStandardsIgnoreStart
                    $term = get_term_by( 'name', $attribute_value, $attribute_name );
                    // @codingStandardsIgnoreEnd

                    if ( $term && ! is_wp_error( $term ) ) {
                        $attribute_value = $term->slug;
                    } else {
                        $attribute_value = sanitize_title( $attribute_value );
                    }
                }

                $attributes[ $attribute_key ] = $attribute_value;
            }

            $variation->set_attributes( $attributes );
        }

        // Menu order.
        if ( isset( $request['menu_order'] ) ) {
            $variation->set_menu_order( $request['menu_order'] );
        }

        // Meta data.
        if ( isset( $request['meta_data'] ) && is_array( $request['meta_data'] ) ) {
            foreach ( $request['meta_data'] as $meta ) {
                // A serialized PHP object left in meta would be revived by a later maybe_unserialize() call; never store one.
                if ( ProductAttribute::contains_php_object( $meta['value'] ) ) {
                    continue;
                }
                $variation->update_meta_data( $meta['key'], $meta['value'], isset( $meta['id'] ) ? $meta['id'] : '' );
            }
        }

        return apply_filters( "dokan_rest_pre_insert_{$this->post_type}_object", $variation, $request, $creating );
    }

    /**
     * Prepare objects query.
     *
     * @since  DOKAN_SINCE
     * @param  WP_REST_Request $request Full details about the request.
     * @return array
     */
    protected function prepare_objects_query( $request ) {
        $args = parent::prepare_objects_query( $request ); // @phpstan-ignore-line

        $args['post_parent'] = $request['product_id'];

        return $args;
    }

    /**
     * Delete a variation.
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return bool|WP_Error|WP_REST_Response
     */
    public function delete_item( $request ) {
        $scope_error = $this->get_variation_scope_error( $request );

        if ( $scope_error ) {
            return $scope_error;
        }

        $object = $this->get_object( (int) $request['id'] );

        if ( ! $object || 0 === $object->get_id() ) {
            return new WP_Error(
                "dokan_rest_{$this->post_type}_invalid_id", esc_html__( 'Invalid ID.', 'dokan-lite' ), array(
                    'status' => 404,
                )
            );
        }

        $response = $this->prepare_data_for_response( $object, $request );

        // If we're forcing, then delete permanently.
        $object->delete( true );
        $result = 0 === $object->get_id();

        if ( ! $result ) {
            return new WP_Error(
                /* translators: %s: post type */
                'dokan_rest_cannot_delete', sprintf( esc_html__( 'The %s cannot be deleted.', 'dokan-lite' ), $this->post_type ), array(
                    'status' => 500,
                )
            );
        }

        // Delete parent product transients.
        if ( 0 !== $object->get_parent_id() ) {
            wc_delete_product_transients( $object->get_parent_id() );
        }

        do_action( "dokan_rest_delete_{$this->post_type}_object", $object, $response, $request );

        return $response;
    }

    /**
     * Prepare links for the request.
     *
     * @param WC_Data         $data_object Object data.
     * @param WP_REST_Request $request     Request object.
     *
     * @return array                   Links for the given post.
     */
    protected function prepare_links( $data_object, $request ) {
        $product_id = $request['product_id'];
        $base       = str_replace( '(?P<product_id>[\d]+)', $product_id, $this->rest_base );
        $links      = array(
            'self' => array(
                'href' => rest_url( sprintf( '/%s/%s/%d', $this->namespace, $base, $data_object->get_id() ) ),
            ),
            'collection' => array(
                'href' => rest_url( sprintf( '/%s/%s', $this->namespace, $base ) ),
            ),
            'up' => array(
                'href' => rest_url( sprintf( '/%s/products/%d', $this->namespace, $product_id ) ),
            ),
        );
        return $links;
    }

    /**
     * Get the Variation's schema, conforming to JSON Schema.
     *
     * @return array
     */
    public function get_item_schema() {
        $weight_unit    = get_option( 'woocommerce_weight_unit' );
        $dimension_unit = get_option( 'woocommerce_dimension_unit' );
        $schema         = array(
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => $this->post_type,
            'type'       => 'object',
            'properties' => array(
                'id'                    => array(
                    'description' => esc_html__( 'Unique identifier for the resource.', 'dokan-lite' ),
                    'type'        => 'integer',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'date_created'          => array(
                    'description' => esc_html__( 'The date the variation was created, in the timezone of the site.', 'dokan-lite' ),
                    'type'        => 'date-time',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'date_modified'         => array(
                    'description' => esc_html__( 'The date the variation was last modified, in the timezone of the site.', 'dokan-lite' ),
                    'type'        => 'date-time',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'description'           => array(
                    'description' => esc_html__( 'Variation description.', 'dokan-lite' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                ),
                'permalink'             => array(
                    'description' => esc_html__( 'Variation URL.', 'dokan-lite' ),
                    'type'        => 'string',
                    'format'      => 'uri',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'sku'                   => array(
                    'description' => esc_html__( 'Unique identifier.', 'dokan-lite' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                ),
                'price'                 => array(
                    'description' => esc_html__( 'Current variation price.', 'dokan-lite' ),
                    'type'        => 'number',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'regular_price'         => array(
                    'description' => esc_html__( 'Variation regular price.', 'dokan-lite' ),
                    'type'        => array( 'number', 'string' ),
                    'context'     => array( 'view', 'edit' ),
                ),
                'sale_price'            => array(
                    'description' => esc_html__( 'Variation sale price.', 'dokan-lite' ),
                    'type'        => 'number',
                    'context'     => array( 'view', 'edit' ),
                ),
                'date_on_sale_from'     => array(
                    'description' => esc_html__( 'Start date of sale price, in the timezone of the site.', 'dokan-lite' ),
                    'type'        => 'date-time',
                    'context'     => array( 'view', 'edit' ),
                ),
                'date_on_sale_from_gmt' => array(
                    'description' => esc_html__( 'Start date of sale price, as GMT.', 'dokan-lite' ),
                    'type'        => 'date-time',
                    'context'     => array( 'view', 'edit' ),
                ),
                'date_on_sale_to'       => array(
                    'description' => esc_html__( 'End date of sale price, in the timezone of the site.', 'dokan-lite' ),
                    'type'        => 'date-time',
                    'context'     => array( 'view', 'edit' ),
                ),
                'date_on_sale_to_gmt'   => array(
                    'description' => esc_html__( 'End date of sale price, as GMT.', 'dokan-lite' ),
                    'type'        => 'date-time',
                    'context'     => array( 'view', 'edit' ),
                ),
                'on_sale'               => array(
                    'description' => esc_html__( 'Shows if the variation is on sale.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'visible'               => array(
                    'description' => esc_html__( 'Define if the variation is visible on the product page.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'default'     => true,
                    'context'     => array( 'view', 'edit' ),
                ),
                'purchasable'           => array(
                    'description' => esc_html__( 'Shows if the variation can be bought.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'virtual'               => array(
                    'description' => esc_html__( 'If the variation is virtual.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'context'     => array( 'view', 'edit' ),
                ),
                'downloadable'          => array(
                    'description' => esc_html__( 'If the variation is downloadable.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'default'     => false,
                    'context'     => array( 'view', 'edit' ),
                ),
                'downloads'             => array(
                    'description' => esc_html__( 'List of downloadable files.', 'dokan-lite' ),
                    'type'        => 'array',
                    'context'     => array( 'view', 'edit' ),
                    'items'       => array(
                        'type'       => 'object',
                        'properties' => array(
                            'id'   => array(
                                'description' => esc_html__( 'File MD5 hash.', 'dokan-lite' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                                'readonly'    => true,
                            ),
                            'name' => array(
                                'description' => esc_html__( 'File name.', 'dokan-lite' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                            ),
                            'file' => array(
                                'description' => esc_html__( 'File URL.', 'dokan-lite' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                            ),
                        ),
                    ),
                ),
                'download_limit'        => array(
                    'description' => esc_html__( 'Number of times downloadable files can be downloaded after purchase.', 'dokan-lite' ),
                    'type'        => 'integer',
                    'default'     => -1,
                    'context'     => array( 'view', 'edit' ),
                ),
                'download_expiry'       => array(
                    'description' => esc_html__( 'Number of days until access to downloadable files expires.', 'dokan-lite' ),
                    'type'        => 'integer',
                    'default'     => -1,
                    'context'     => array( 'view', 'edit' ),
                ),
                'tax_status'            => array(
                    'description' => esc_html__( 'Tax status.', 'dokan-lite' ),
                    'type'        => 'string',
                    'default'     => 'taxable',
                    'enum'        => array( 'taxable', 'shipping', 'none' ),
                    'context'     => array( 'view', 'edit' ),
                ),
                'tax_class'             => array(
                    'description' => esc_html__( 'Tax class.', 'dokan-lite' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                ),
                'manage_stock'          => array(
                    'description' => esc_html__( 'Stock management at variation level.', 'dokan-lite' ),
                    'type'        => 'mixed',
                    'default'     => false,
                    'context'     => array( 'view', 'edit' ),
                ),
                'stock_quantity'        => array(
                    'description' => esc_html__( 'Stock quantity.', 'dokan-lite' ),
                    'type'        => 'integer',
                    'context'     => array( 'view', 'edit' ),
                ),
                'in_stock'              => array(
                    'description' => esc_html__( 'Controls whether or not the variation is listed as in stock or out of stock on the frontend.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'default'     => true,
                    'context'     => array( 'view', 'edit' ),
                ),
                'backorders'            => array(
                    'description' => esc_html__( 'If managing stock, this controls if backorders are allowed.', 'dokan-lite' ),
                    'type'        => 'string',
                    'default'     => 'no',
                    'enum'        => array( 'no', 'notify', 'yes' ),
                    'context'     => array( 'view', 'edit' ),
                ),
                'backorders_allowed'    => array(
                    'description' => esc_html__( 'Shows if backorders are allowed.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'backordered'           => array(
                    'description' => esc_html__( 'Shows if the variation is on backordered.', 'dokan-lite' ),
                    'type'        => 'boolean',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'weight'                => array(
                    /* translators: %s: weight unit */
                    'description' => sprintf( esc_html__( 'Variation weight (%s).', 'dokan-lite' ), $weight_unit ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                ),
                'dimensions'            => array(
                    'description' => esc_html__( 'Variation dimensions.', 'dokan-lite' ),
                    'type'        => 'object',
                    'context'     => array( 'view', 'edit' ),
                    'properties'  => array(
                        'length' => array(
                            /* translators: %s: dimension unit */
                            'description' => sprintf( esc_html__( 'Variation length (%s).', 'dokan-lite' ), $dimension_unit ),
                            'type'        => 'string',
                            'context'     => array( 'view', 'edit' ),
                        ),
                        'width'  => array(
                            /* translators: %s: dimension unit */
                            'description' => sprintf( esc_html__( 'Variation width (%s).', 'dokan-lite' ), $dimension_unit ),
                            'type'        => 'string',
                            'context'     => array( 'view', 'edit' ),
                        ),
                        'height' => array(
                            /* translators: %s: dimension unit */
                            'description' => sprintf( esc_html__( 'Variation height (%s).', 'dokan-lite' ), $dimension_unit ),
                            'type'        => 'string',
                            'context'     => array( 'view', 'edit' ),
                        ),
                    ),
                ),
                'shipping_class'        => array(
                    'description' => esc_html__( 'Shipping class slug.', 'dokan-lite' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                ),
                'shipping_class_id'     => array(
                    'description' => esc_html__( 'Shipping class ID.', 'dokan-lite' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'image'                 => array(
                    'description' => esc_html__( 'Variation image data.', 'dokan-lite' ),
                    'type'        => 'object',
                    'context'     => array( 'view', 'edit' ),
                    'properties'  => array(
                        'id'                => array(
                            'description' => esc_html__( 'Image ID.', 'dokan-lite' ),
                            'type'        => 'integer',
                            'context'     => array( 'view', 'edit' ),
                        ),
                        'date_created'      => array(
                            'description' => esc_html__( 'The date the image was created, in the timezone of the site.', 'dokan-lite' ),
                            'type'        => 'date-time',
                            'context'     => array( 'view', 'edit' ),
                            'readonly'    => true,
                        ),
                        'date_created_gmt'  => array(
                            'description' => esc_html__( 'The date the image was created, as GMT.', 'dokan-lite' ),
                            'type'        => 'date-time',
                            'context'     => array( 'view', 'edit' ),
                            'readonly'    => true,
                        ),
                        'date_modified'     => array(
                            'description' => esc_html__( 'The date the image was last modified, in the timezone of the site.', 'dokan-lite' ),
                            'type'        => 'date-time',
                            'context'     => array( 'view', 'edit' ),
                            'readonly'    => true,
                        ),
                        'date_modified_gmt' => array(
                            'description' => esc_html__( 'The date the image was last modified, as GMT.', 'dokan-lite' ),
                            'type'        => 'date-time',
                            'context'     => array( 'view', 'edit' ),
                            'readonly'    => true,
                        ),
                        'src'               => array(
                            'description' => esc_html__( 'Image URL.', 'dokan-lite' ),
                            'type'        => 'string',
                            'format'      => 'uri',
                            'context'     => array( 'view', 'edit' ),
                        ),
                        'name'              => array(
                            'description' => esc_html__( 'Image name.', 'dokan-lite' ),
                            'type'        => 'string',
                            'context'     => array( 'view', 'edit' ),
                        ),
                        'alt'               => array(
                            'description' => esc_html__( 'Image alternative text.', 'dokan-lite' ),
                            'type'        => 'string',
                            'context'     => array( 'view', 'edit' ),
                        ),
                        'position'          => array(
                            'description' => esc_html__( 'Image position. 0 means that the image is featured.', 'dokan-lite' ),
                            'type'        => 'integer',
                            'context'     => array( 'view', 'edit' ),
                        ),
                    ),
                ),
                'attributes'            => array(
                    'description' => esc_html__( 'List of attributes.', 'dokan-lite' ),
                    'type'        => 'array',
                    'context'     => array( 'view', 'edit' ),
                    'items'       => array(
                        'type'       => 'object',
                        'properties' => array(
                            'id'     => array(
                                'description' => esc_html__( 'Attribute ID.', 'dokan-lite' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit' ),
                            ),
                            'name'   => array(
                                'description' => esc_html__( 'Attribute name.', 'dokan-lite' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                            ),
                            'option' => array(
                                'description' => esc_html__( 'Selected attribute term name.', 'dokan-lite' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                            ),
                        ),
                    ),
                ),
                'menu_order'            => array(
                    'description' => esc_html__( 'Menu order, used to custom sort products.', 'dokan-lite' ),
                    'type'        => 'integer',
                    'context'     => array( 'view', 'edit' ),
                ),
                'meta_data'             => array(
                    'description' => esc_html__( 'Meta data.', 'dokan-lite' ),
                    'type'        => 'array',
                    'context'     => array( 'view', 'edit' ),
                    'items'       => array(
                        'type'       => 'object',
                        'properties' => array(
                            'id'    => array(
                                'description' => esc_html__( 'Meta ID.', 'dokan-lite' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit' ),
                                'readonly'    => true,
                            ),
                            'key'   => array(
                                'description' => esc_html__( 'Meta key.', 'dokan-lite' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                            ),
                            'value' => array(
                                'description' => esc_html__( 'Meta value.', 'dokan-lite' ),
                                'type'        => 'mixed',
                                'context'     => array( 'view', 'edit' ),
                            ),
                        ),
                    ),
                ),
            ),
        );

        return $this->add_additional_fields_schema( $schema ); // @phpstan-ignore-line
    }

    /**
    * Bulk update items.
    *
    * For now, we only support bulk update batch-items.
    * @todo: We can add create, delete support later.
    *
    * @since DOKAN_SINCE
    *
    * @param WP_REST_Request $request Full details about the request.
    *
    * @return array|bool|WP_Error Of WP_Error or WP_REST_Response.
    */
    public function batch_items( $request ) {

        /**
        * REST Server
        *
        * @var WP_REST_Server $wp_rest_server
        */
        global $wp_rest_server;

        $items       = $request->get_params();
        $params      = $request->get_url_params();
        $product_id  = absint( $params['product_id'] );
        $response    = [];

        // Check batch limit.
        $limit = $this->check_batch_limit( $items );
        if ( is_wp_error( $limit ) ) {
            return $limit;
        }

        // Process the requests; an item gets the route's product unless it names one.
        if ( ! empty( $items['update'] ) ) {
            foreach ( $items['update'] as $item ) {
                $item = is_array( $item ) ? array_merge( [ 'product_id' => $product_id ], $item ) : $item;

                // We are preparing and passing new rest request server here so that we can re-use the save functionality of extended classes/
                $prepare_request = new WP_REST_Request();
                foreach ( $item as $key => $data ) {
                    $prepare_request->set_param( $key, $data );
                }
                $prepare_request->set_param( 'post_author', dokan_get_current_user_id() );

                $_response = $this->update_item( $prepare_request ); // @phpstan-ignore-line

                if ( is_wp_error( $_response ) ) {
                    $response['update'][] = array(
                        'id'    => $item['id'],
                        'error' => array(
                            'code'    => $_response->get_error_code(),
                            'message' => $_response->get_error_message(),
                            'data'    => $_response->get_error_data(),
                        ),
                    );
                } else {
                    $response['update'][] = $wp_rest_server->response_to_data( $_response, '' );
                }
            }
        }

        if ( ! empty( $items['defaultAttributes'] ) ) {
            $default_attributes = wc_clean( $items['defaultAttributes'] );
            update_post_meta( $product_id, '_default_attributes', $default_attributes );
            $response['default_attributes'] = $default_attributes;
        }

        return $response;
    }

    /**
    * Check batch limit.
    *
    * @since DOKAN_SINCE
    *
    * @param array $items Request items.
    *
    * @return bool|WP_Error
    */
    protected function check_batch_limit( $items ) {
        $limit = apply_filters( 'dokan_rest_batch_items_limit', 100 );

        if ( ! empty( $items['update'] ) && count( $items['update'] ) > $limit ) {
            /* translators: %s: items limit */
            return new WP_Error( 'dokan_rest_request_entity_too_large', sprintf( esc_html__( 'Unable to accept more than %s items for this request.', 'dokan-lite' ), $limit ), array( 'status' => 413 ) );
        }

        return true;
    }

    /**
    * Get the batch variations schema, conforming to JSON Schema.
    *
    * @since DOKAN_SINCE
    *
    * @return array
    */
    public function get_batch_schema() {
        $schema = array(
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'batch',
            'type'       => 'object',
            'properties' => array(
                'update' => array(
                    'description' => esc_html__( 'List of updated resources.', 'dokan-lite' ),
                    'type'        => 'array',
                    'context'     => array( 'edit' ),
                    'items'       => array(
                        'type'       => 'object',
                        'properties' => $this->get_item_schema()['properties'],
                    ),
                ),
            ),
        );

        return $schema;
    }
}

<?php

namespace WeDevs\Dokan\REST;

use WC_REST_Product_Attribute_Terms_V1_Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

class ProductAttributeTermsController extends WC_REST_Product_Attribute_Terms_V1_Controller {

    /**
     * Endpoint namespace.
     *
     * @var string
     */
    protected $namespace = 'dokan/v1';

    /**
     * Check if a given request has access to read the attributes.
     *
     * @param  WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|boolean
     */
    public function get_items_permissions_check( $request ) {
        if ( ! current_user_can( 'dokandar' ) ) {
            return false;
        }

        return $this->validate_attribute_taxonomy( $request );
    }

    /**
     * Check if a given request has access to create a attribute.
     *
     * @param  WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|boolean
     */
    public function create_item_permissions_check( $request ) {
        return current_user_can( 'dokan_add_product' );
    }

    /**
     * Check if a given request has access to read a attribute.
     *
     * @param  WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|boolean
     */
    public function get_item_permissions_check( $request ) {
        if ( ! current_user_can( 'dokandar' ) ) {
            return false;
        }

        return $this->validate_attribute_taxonomy( $request, true );
    }


    /**
     * Check if a given request has access to update a attribute.
     *
     * @param  WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|boolean
     */
    public function update_item_permissions_check( $request ) {
        if ( ! current_user_can( 'dokan_edit_product' ) ) {
            return false;
        }

        return $this->validate_attribute_taxonomy( $request, true );
    }

    /**
     * Check if a given request has access to delete a attribute.
     *
     * @param  WP_REST_Request $request Full details about the request.
     *
     * @return WP_Error|boolean
     */
    public function delete_item_permissions_check( $request ) {
        if ( ! current_user_can( 'dokan_delete_product' ) ) {
            return false;
        }

        return $this->validate_attribute_taxonomy( $request, true );
    }

    /**
     * Confirm the request targets a real attribute taxonomy, and its term.
     *
     * An unknown attribute id resolves the taxonomy to an empty string, so a term id
     * would otherwise match against any taxonomy, not just this route's attributes.
     * Reject the request before the capability-only check runs.
     *
     * @since DOKAN_SINCE
     *
     * @param WP_REST_Request $request    Full details about the request.
     * @param bool            $check_term Whether the request also carries a single term id.
     *
     * @return true|WP_Error
     */
    protected function validate_attribute_taxonomy( $request, $check_term = false ) {
        $taxonomy = $this->get_taxonomy( $request );

        if ( empty( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
            return new WP_Error( 'dokan_rest_taxonomy_invalid', __( 'Attribute does not exist.', 'dokan-lite' ), array( 'status' => 404 ) );
        }

        if ( $check_term ) {
            $term = get_term( (int) $request['id'], $taxonomy );

            if ( is_wp_error( $term ) || ! $term instanceof \WP_Term || $term->taxonomy !== $taxonomy ) {
                return new WP_Error( 'dokan_rest_term_invalid', __( 'Resource does not exist.', 'dokan-lite' ), array( 'status' => 404 ) );
            }
        }

        return true;
    }

    /**
     * Update a single term, after confirming it belongs to this route's attribute.
     *
     * Covers the batch route too, where the per-item permission check may return false
     * rather than a WP_Error and not stop the dispatch.
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( $request ) {
        $valid = $this->validate_attribute_taxonomy( $request, true );
        if ( is_wp_error( $valid ) ) {
            return $valid;
        }

        return parent::update_item( $request );
    }

    /**
     * Delete a single term from a taxonomy.
     *
     * @param WP_REST_Request $request Full details about the request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function delete_item( $request ) {
        $valid = $this->validate_attribute_taxonomy( $request, true );
        if ( is_wp_error( $valid ) ) {
            return $valid;
        }

        $taxonomy = $this->get_taxonomy( $request );
        $term     = get_term( (int) $request['id'], $taxonomy );

        if ( is_wp_error( $term ) || empty( $term ) ) {
            return new WP_Error( 'dokan_rest_no_term', __( 'The term cannot found', 'dokan-lite' ), array( 'status' => 404 ) );
        }

        $request->set_param( 'context', 'edit' );
        $response = $this->prepare_item_for_response( $term, $request );

        // Delete only in the validated attribute taxonomy, never in whatever taxonomy owns the id.
        $retval = wp_delete_term( $term->term_id, $taxonomy );
        if ( ! $retval ) {
            return new WP_Error( 'dokan_rest_cannot_delete', __( 'The resource cannot be deleted.', 'dokan-lite' ), array( 'status' => 500 ) );
        }

        do_action( "dokan_rest_delete_{$taxonomy}", $term, $response, $request );

        return $response;
    }
}

<?php

namespace WeDevs\Dokan\ProductEditor;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves variation form payload (schema field ids) to WooCommerce REST API shape.
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 */
class VariationPayloadResolver extends PayloadResolver {

    /**
     * Transform request body from schema field ids to WC REST product variation API shape.
     *
     * @since DOKAN_SINCE
     *
     * @param array $data Request body.
     *
     * @return array Data suitable for WC REST variation create/update.
     */
    public static function resolve( array $data ): array {
        $out = ( new static() )->resolve_others_field( parent::resolve( $data ) );

        /**
         * Filters the variation data sent to WooCommerce's REST API.
         *
         * @since DOKAN_SINCE
         *
         * @param array $out  Data in WooCommerce REST shape.
         * @param array $data Request body.
         */
        return apply_filters( 'dokan_product_editor_variation_payload', $out, $data );
    }

    /**
     * Transform the image and the enabled flag into the WC REST variation format.
     *
     * @since DOKAN_SINCE
     *
     * @param array $data Request body.
     *
     * @return array
     */
    public function resolve_others_field( array $data ): array {
        // A variation has one image, where a product has a list.
        if ( isset( $data['images'] ) && is_array( $data['images'] ) ) {
            // An emptied list removes the image.
            $data['image'] = $data['images'][0] ?? [];
            unset( $data['images'] );
        }

        // A disabled variation is private, as in WooCommerce; a request that does not say keeps the status.
        if ( array_key_exists( Elements::ENABLED, $data ) ) {
            $data['status'] = ! empty( $data[ Elements::ENABLED ] ) ? 'publish' : 'private';
            unset( $data[ Elements::ENABLED ] );
        }

        return $data;
    }

    /**
     * Transform attributes to the WC REST API shape.
     *
     * @since DOKAN_SINCE
     *
     * @param array $attributes List of attribute objects.
     *
     * @return array
     */
    public function transform_attributes( array $attributes ): array {
        $result = [];

        foreach ( $attributes as $attr ) {
            $result[] = [
                'id'     => isset( $attr['id'] ) ? (int) $attr['id'] : 0,
                'name'   => isset( $attr['name'] ) ? (string) $attr['name'] : '',
                'option' => $attr['option'] ?? '',
            ];
        }

        return $result;
    }
}

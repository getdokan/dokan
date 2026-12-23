<?php

namespace WeDevs\Dokan\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * Product helpers.
 *
 * @since DOKAN_SINCE
 */
class ProductUtil {

    /**
     * Whether the free plugin runs variable products on the Vendor Dashboard for this request.
     *
     * A Dokan Pro released before the feature moved to the free plugin still runs its own copy, so the free plugin stands down for it.
     * Only call this after `dokan_loaded`: Dokan Pro has not answered before that.
     *
     * @since DOKAN_SINCE
     *
     * @return bool
     */
    public static function is_variable_product_handled_by_free(): bool {
        /**
         * Filters whether the free plugin runs variable products on the Vendor Dashboard.
         *
         * @since DOKAN_SINCE
         *
         * @param bool $handled_by_free True when Dokan Pro is inactive; a Dokan Pro that relies on the free plugin's copy returns true.
         */
        return (bool) apply_filters( 'dokan_is_variable_product_handled_by_free', ! dokan()->is_pro_exists() );
    }

    /**
     * Keep the values of a predefined attribute that the current user may give a product.
     *
     * A text attribute takes typed values. Any other takes its existing values only, unless the user is a
     * Store Admin or "Add New Attribute Values" is on.
     *
     * @since DOKAN_SINCE
     *
     * @param string $taxonomy Attribute taxonomy.
     * @param array  $values   Term IDs, slugs or names.
     *
     * @return array
     */
    public static function get_allowed_attribute_values( string $taxonomy, array $values ): array {
        $attribute = wc_get_attribute( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
        $may_add   = current_user_can( 'manage_woocommerce' ) || ( dokan()->is_pro_exists() && 'on' === dokan_get_option( 'add_new_attribute', 'dokan_selling', 'off' ) );

        if ( $may_add || ( $attribute && 'text' === $attribute->type ) ) {
            return $values;
        }

        return array_values(
            array_filter(
                $values,
                static function ( $value ) use ( $taxonomy ) {
                    return is_int( $value ) || ( is_string( $value ) && term_exists( $value, $taxonomy ) );
                }
            )
        );
    }
}

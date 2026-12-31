<?php

namespace WeDevs\Dokan\Admin\Settings\Migration\Transformer;

/**
 * Maps the new `on`/`off` switch to the Customizer's "Hide product filter" value.
 *
 * The Customizer stores the control id (`hide_product_filter`) when ticked and `''` when not.
 *
 * @since DOKAN_SINCE
 */
final class HideProductFilterTransformer implements TransformerInterface {

    /**
     * Value the Customizer saves when the filter is hidden.
     */
    private const LEGACY_HIDDEN = 'hide_product_filter';

    /**
     * {@inheritDoc}
     */
    public function to_new( $legacy_value ) {
        // Any non-empty value hides the filter, as Product\Hooks::store_products_orderby() reads it.
        return empty( $legacy_value ) ? 'off' : 'on';
    }

    /**
     * {@inheritDoc}
     */
    public function to_legacy( $new_value ) {
        return 'on' === $new_value ? self::LEGACY_HIDDEN : '';
    }
}

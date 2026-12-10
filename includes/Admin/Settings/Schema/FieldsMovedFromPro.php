<?php

namespace WeDevs\Dokan\Admin\Settings\Schema;

use WeDevs\Dokan\Contracts\Hookable;

/**
 * Settings fields that moved from Dokan Pro to Dokan Lite.
 *
 * A Dokan Pro released before the move still adds its own copy of these fields,
 * which would show each of them twice on the settings screen.
 *
 * @since DOKAN_SINCE
 */
class FieldsMovedFromPro implements Hookable {

    /**
     * Ids of the moved fields.
     */
    private const FIELD_IDS = [ 'product_status', 'vendor_product_category_selection_mode' ];

    /**
     * Register hooks.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_hooks(): void {
        // Dokan Pro adds its fields at priority 10, so its copies are in the list by 11.
        add_filter( 'dokan_get_admin_settings_schema', [ $this, 'remove_copies_from_older_pro' ], 11 );
    }

    /**
     * Keep Lite's definition of each moved field and remove the copy an older Dokan Pro added.
     *
     * @since DOKAN_SINCE
     *
     * @param array $elements Flat array of settings elements.
     *
     * @return array
     */
    public function remove_copies_from_older_pro( array $elements ): array {
        $found = [];

        foreach ( $elements as $index => $element ) {
            $id = $element['id'] ?? '';

            if ( ! in_array( $id, self::FIELD_IDS, true ) ) {
                continue;
            }

            // Lite's field comes first in the list; a later one with the same id is Pro's copy.
            if ( isset( $found[ $id ] ) ) {
                unset( $elements[ $index ] );
            }

            $found[ $id ] = true;
        }

        return array_values( $elements );
    }
}

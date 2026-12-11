<?php

namespace WeDevs\Dokan\Admin\Settings\Schema;

use WeDevs\Dokan\Contracts\Hookable;

/**
 * Removes duplicate fields from the admin settings schema.
 *
 * Dokan Lite registers Product Status and Category Selection. A Dokan Pro version
 * that registers them too would show each field twice on the settings screen.
 * This class can be deleted once every supported Dokan Pro version leaves both fields to Dokan Lite.
 *
 * @since DOKAN_SINCE
 */
class DuplicateFieldRemover implements Hookable {

    /**
     * Ids of the fields that must appear only once.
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
        // Dokan Pro adds its fields at priority 10, so a duplicate is in the list by 11.
        add_filter( 'dokan_get_admin_settings_schema', [ $this, 'remove_duplicate_fields' ], 11 );
    }

    /**
     * Keep the first definition of each field and remove any duplicate.
     *
     * @since DOKAN_SINCE
     *
     * @param array $elements Flat array of settings elements.
     *
     * @return array
     */
    public function remove_duplicate_fields( array $elements ): array {
        $found = [];

        foreach ( $elements as $index => $element ) {
            $id = $element['id'] ?? '';

            // A page or section may share an id with a field, so only fields count as duplicates.
            if ( 'field' !== ( $element['type'] ?? '' ) || ! in_array( $id, self::FIELD_IDS, true ) ) {
                continue;
            }

            // Lite's field comes first in the list, so a later one with the same id is the duplicate.
            if ( isset( $found[ $id ] ) ) {
                unset( $elements[ $index ] );
            }

            $found[ $id ] = true;
        }

        return array_values( $elements );
    }
}

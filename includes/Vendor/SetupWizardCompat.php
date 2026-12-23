<?php

namespace WeDevs\Dokan\Vendor;

/**
 * Runs the legacy wizard save actions after a REST save.
 *
 * Their callbacks expect the SetupWizard instance and read `$_POST`, and a REST request has neither.
 *
 * @since DOKAN_SINCE
 */
class SetupWizardCompat {

    /**
     * Fire the legacy store step action with every field that has a `legacy_post_key`.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $vendor_id    Vendor user ID.
     * @param array $sanitized    Sanitized values keyed by field id.
     * @param array $fields_by_id Schema field elements keyed by id.
     *
     * @return void
     */
    public function fire_store_save_action( int $vendor_id, array $sanitized, array $fields_by_id ): void {
        $bag = [];

        foreach ( $fields_by_id as $field_id => $field ) {
            if ( empty( $field['legacy_post_key'] ) ) {
                continue;
            }

            // Legacy handlers read a missing key as cleared, so a field that wasn't sent keeps its current value.
            $bag[ (string) $field['legacy_post_key'] ] = array_key_exists( $field_id, $sanitized ) ? $sanitized[ $field_id ] : ( $field['value'] ?? null );
        }

        // A Pro version without the wizard's category field resets the store category when the key is missing.
        if ( ! isset( $bag['dokan_store_categories'] ) && taxonomy_exists( 'store_category' ) ) {
            $bag['dokan_store_categories'] = wp_get_object_terms( $vendor_id, 'store_category', [ 'fields' => 'ids' ] );
        }

        $this->fire( 'dokan_seller_wizard_store_field_save', $vendor_id, $bag );
    }

    /**
     * Fire the legacy payment step action. Its handlers read `$_POST['settings'][<gateway>][<field>]`.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $vendor_id Vendor user ID.
     * @param array $methods   Sanitized gateway values keyed by gateway id.
     *
     * @return void
     */
    public function fire_payment_save_action( int $vendor_id, array $methods ): void {
        $this->fire( 'dokan_seller_wizard_payment_field_save', $vendor_id, [ 'settings' => $methods ] );
    }

    /**
     * Fire a legacy wizard action.
     *
     * @since DOKAN_SINCE
     *
     * @param string $hook      Legacy action name.
     * @param int    $vendor_id Vendor user ID.
     * @param array  $bag       Key-value pairs to overlay onto `$_POST`.
     *
     * @return void
     */
    protected function fire( string $hook, int $vendor_id, array $bag ): void {
        $wizard             = dokan()->seller_wizard;
        $wizard->store_id   = $vendor_id;
        $wizard->store_info = dokan_get_store_info( $vendor_id );

        $this->with_legacy_post_context(
            $bag,
            static function () use ( $hook, $wizard ) {
                do_action( $hook, $wizard );
            }
        );
    }

    /**
     * Run a callback with extra `$_POST` keys, then restore `$_POST`.
     *
     * @since DOKAN_SINCE
     *
     * @param array    $bag      Key-value pairs to overlay onto `$_POST`.
     * @param callable $callback The code to run inside the overlaid context.
     *
     * @return mixed The callable's return value.
     */
    public function with_legacy_post_context( array $bag, callable $callback ) {
        $snapshot = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- scoped snapshot/restore, no form processing.

        // WordPress always slashes $_POST, and the legacy handlers unslash it.
        foreach ( wp_slash( $bag ) as $key => $value ) {
            $_POST[ $key ] = $value;
        }

        try {
            return $callback();
        } finally {
            $_POST = $snapshot;
        }
    }
}

<?php

namespace WeDevs\Dokan\Vendor\Settings;

/**
 * Saves the setup wizard's store step. Only the wizard's own fields are written; the rest of the profile stays as it is.
 *
 * @since DOKAN_SINCE
 */
class WizardStoreSaver {

    /**
     * Canonical settings writer.
     *
     * @since DOKAN_SINCE
     *
     * @var StoreSettingsWriter
     */
    protected StoreSettingsWriter $writer;

    /**
     * Constructor.
     *
     * @since DOKAN_SINCE
     *
     * @param StoreSettingsWriter|null $writer Writer override, mainly for tests.
     */
    public function __construct( ?StoreSettingsWriter $writer = null ) {
        $this->writer = $writer ? $writer : new StoreSettingsWriter();
    }

    /**
     * Persist the wizard store step for a vendor.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $vendor_id Vendor user ID.
     * @param array $slice     Sanitized owned values: address, location, find_address, show_email.
     *
     * @return array The full merged `dokan_profile_settings` array.
     */
    public function save( int $vendor_id, array $slice ): array {
        $prev = get_user_meta( $vendor_id, 'dokan_profile_settings', true );
        $prev = is_array( $prev ) ? $prev : [];

        // Same profile progress calculation as the legacy wizard.
        $candidate = dokan()->registration->check_and_set_address_profile_completion(
            $vendor_id,
            array_merge( $prev, $slice ),
            $prev
        );

        if ( isset( $candidate['profile_completion'] ) ) {
            $slice['profile_completion'] = $candidate['profile_completion'];
        }

        return $this->writer->save( $vendor_id, $slice, [ 'apply_settings_args_filter' => false ] );
    }
}

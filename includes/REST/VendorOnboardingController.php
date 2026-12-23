<?php

namespace WeDevs\Dokan\REST;

use WeDevs\Dokan\Vendor\Settings\Schema\SetupWizardSchema;
use WeDevs\Dokan\Vendor\Settings\WizardStoreSaver;
use WeDevs\Dokan\Vendor\SetupWizardCompat;
use WP_REST_Server;

/**
 * Vendor Onboarding (setup wizard) REST controller.
 *
 * Reuses the Store settings controller with the wizard's own fields, saving and permission.
 *
 * @since DOKAN_SINCE
 */
class VendorOnboardingController extends VendorStoreSettingsController {

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'vendor-onboarding';

    /**
     * The wizard step being served.
     *
     * @var string
     */
    protected string $step = 'store';

    /**
     * Register REST routes.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_routes() {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<step>store|payment)',
            [
                'args' => [
                    'step' => [
                        'description' => esc_html__( 'The wizard step the values belong to.', 'dokan-lite' ),
                        'type'        => 'string',
                        'enum'        => [ 'store', 'payment' ],
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'check_permission' ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'check_permission' ],
                    'args'                => [
                        'values' => [
                            'description' => esc_html__( 'Flat key-value map of field values keyed by field id.', 'dokan-lite' ),
                            'type'        => 'object',
                            'required'    => true,
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Get a step's fields and values.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_REST_Request $request Request object.
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_items( $request ) {
        $this->step = (string) ( $request['step'] ?? 'store' );

        return parent::get_items( $request );
    }

    /**
     * Save a step.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_REST_Request $request Request object.
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $this->step = (string) ( $request['step'] ?? 'store' );

        return parent::update_item( $request );
    }

    /**
     * Any vendor may use the wizard. Vendor staff also need the dashboard permission for the same fields.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_REST_Request|null $request Request object.
     *
     * @return bool
     */
    public function check_permission( $request = null ) {
        if ( ! current_user_can( 'dokandar' ) ) {
            return false;
        }

        if ( ! current_user_can( 'vendor_staff' ) ) {
            return true;
        }

        // This runs before $this->step is set.
        $step = $request instanceof \WP_REST_Request ? (string) $request['step'] : 'store';

        return current_user_can( 'payment' === $step ? 'dokan_view_store_payment_menu' : 'dokan_view_store_settings_menu' );
    }

    /**
     * Get the schema of the step being saved.
     *
     * @since DOKAN_SINCE
     *
     * @param int $vendor_id Vendor user ID.
     *
     * @return array Flat schema elements.
     */
    protected function get_input_schema( int $vendor_id ): array {
        return 'payment' === $this->step
            ? SetupWizardSchema::get_payment_schema( $vendor_id )
            : SetupWizardSchema::get_schema( $vendor_id );
    }

    /**
     * Get the step schema for the response.
     *
     * @since DOKAN_SINCE
     *
     * @param int $vendor_id Vendor user ID.
     *
     * @return array
     */
    protected function get_response_schema( int $vendor_id ): array {
        $schema = $this->get_input_schema( $vendor_id );

        /**
         * Filter the setup wizard step REST response.
         *
         * @since DOKAN_SINCE
         *
         * @param array  $schema    Flat schema elements with values.
         * @param int    $vendor_id Vendor user ID.
         * @param string $step      Wizard step being served.
         */
        $schema = apply_filters( 'dokan_rest_vendor_onboarding_response', $schema, $vendor_id, $this->step );

        // The callbacks are for the server only.
        foreach ( array_keys( $schema ) as $index ) {
            unset( $schema[ $index ]['sanitize_callback'], $schema[ $index ]['validation_func'] );
        }

        return $schema;
    }

    /**
     * Keep only the payment methods and fields the step shows, so a request can't change other gateway data.
     *
     * @since DOKAN_SINCE
     *
     * @param array $field The field schema element.
     * @param mixed $value The raw submitted value.
     *
     * @return mixed Sanitized value.
     */
    protected function sanitize_field_value( array $field, $value ) {
        $value = parent::sanitize_field_value( $field, $value );

        if ( 'payment_methods' !== ( $field['variant'] ?? '' ) ) {
            return $value;
        }

        $value = (array) $value;
        $clean = [];

        foreach ( (array) ( $field['gateways'] ?? [] ) as $gateway ) {
            $gateway_id = (string) ( $gateway['id'] ?? '' );
            $keys       = wp_list_pluck( (array) ( $gateway['fields'] ?? [] ), 'key' );

            if ( ! empty( $gateway['declaration'] ) ) {
                $keys[] = 'declaration';
            }

            if ( '' === $gateway_id || empty( $keys ) || ! isset( $value[ $gateway_id ] ) || ! is_array( $value[ $gateway_id ] ) ) {
                continue;
            }

            foreach ( $keys as $key ) {
                if ( isset( $value[ $gateway_id ][ $key ] ) && is_scalar( $value[ $gateway_id ][ $key ] ) ) {
                    $clean[ $gateway_id ][ $key ] = $value[ $gateway_id ][ $key ];
                }
            }
        }

        return $clean;
    }

    /**
     * Save the step, then fire the legacy wizard action.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $vendor_id    Vendor user ID.
     * @param array $sanitized    Sanitized values keyed by field id.
     * @param array $fields_by_id Schema field elements keyed by id.
     *
     * @return void
     */
    protected function persist( int $vendor_id, array $sanitized, array $fields_by_id ): void {
        if ( 'payment' === $this->step ) {
            $this->persist_payment( $vendor_id, $sanitized, $fields_by_id );
            return;
        }

        parent::persist( $vendor_id, $sanitized, $fields_by_id );

        ( new SetupWizardCompat() )->fire_store_save_action( $vendor_id, $sanitized, $fields_by_id );
    }

    /**
     * Save the changed part of the vendor profile.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $vendor_id Vendor user ID.
     * @param array $slice     Legacy-shaped profile slice.
     *
     * @return void
     */
    protected function save_slice( int $vendor_id, array $slice ): void {
        ( new WizardStoreSaver() )->save( $vendor_id, $slice );
    }

    /**
     * Save the payment step.
     *
     * @since DOKAN_SINCE
     *
     * @param int   $vendor_id    Vendor user ID.
     * @param array $sanitized    Sanitized values keyed by field id.
     * @param array $fields_by_id Schema field elements keyed by id.
     *
     * @return void
     */
    protected function persist_payment( int $vendor_id, array $sanitized, array $fields_by_id ): void {
        $methods = (array) ( $sanitized['payment_methods'] ?? [] );

        if ( ! empty( $methods ) ) {
            $prev    = get_user_meta( $vendor_id, 'dokan_profile_settings', true );
            $prev    = is_array( $prev ) ? $prev : [];
            $payment = isset( $prev['payment'] ) && is_array( $prev['payment'] ) ? $prev['payment'] : [];

            foreach ( $methods as $gateway_id => $gateway_values ) {
                $gateway_values = (array) $gateway_values;

                // Skip a blank method the vendor never used, or it would count as a finished payment setup.
                if ( ! isset( $payment[ $gateway_id ] ) && ! array_filter( $gateway_values ) ) {
                    continue;
                }

                // The dashboard form and the withdraw export read this as 'on'.
                if ( array_key_exists( 'declaration', $gateway_values ) ) {
                    $gateway_values['declaration'] = empty( $gateway_values['declaration'] ) ? '' : 'on';
                }

                $existing                = isset( $payment[ $gateway_id ] ) && is_array( $payment[ $gateway_id ] ) ? $payment[ $gateway_id ] : [];
                $payment[ $gateway_id ] = array_merge( $existing, $gateway_values );
            }

            $slice = [ 'payment' => $payment ];
            $slice = $this->award_payment_completion( $slice, $prev, $methods );

            // WizardStoreSaver would add the address progress again.
            $this->writer->save( $vendor_id, $slice, [ 'apply_settings_args_filter' => false ] );
        }

        /** This action is documented in includes/REST/VendorStoreSettingsController.php */
        do_action( 'dokan_after_saving_vendor_settings', $vendor_id, $sanitized, $fields_by_id );

        ( new SetupWizardCompat() )->fire_payment_save_action( $vendor_id, $methods );
    }

    /**
     * Add the payment share to the profile progress once. Bank counts before PayPal, as in the legacy wizard.
     *
     * @since DOKAN_SINCE
     *
     * @param array $slice   The payment slice being written.
     * @param array $prev    The vendor's current profile settings.
     * @param array $methods Sanitized gateway values keyed by gateway id.
     *
     * @return array The slice with profile_completion folded in.
     */
    protected function award_payment_completion( array $slice, array $prev, array $methods ): array {
        $completion = isset( $prev['profile_completion'] ) && is_array( $prev['profile_completion'] ) ? $prev['profile_completion'] : [];

        if ( empty( $completion['progress_vals']['payment_method_val'] ) ) {
            return $slice;
        }

        $weight   = (int) $completion['progress_vals']['payment_method_val'];
        $required = array_keys( (array) dokan_bank_payment_required_fields() );
        $bank     = (array) ( $methods['bank'] ?? [] );

        $bank_complete = ! empty( $bank ) && array_reduce(
            $required,
            static function ( $complete, $key ) use ( $bank ) {
                return $complete && '' !== trim( (string) ( $bank[ $key ] ?? '' ) );
            },
            true
        );

        $paypal_set = '' !== trim( (string) ( $methods['paypal']['email'] ?? '' ) );

        if ( ! $bank_complete && ! $paypal_set ) {
            return $slice;
        }

        $already_awarded = ! empty( $completion['bank'] ) || ! empty( $completion['paypal'] );

        if ( $bank_complete ) {
            $completion['bank']   = $weight;
            $completion['paypal'] = 0;
        } else {
            $completion['paypal'] = $weight;
            $completion['bank']   = 0;
        }

        if ( ! $already_awarded ) {
            $completion['progress'] = (int) ( $completion['progress'] ?? 0 ) + $weight;
        }

        $slice['profile_completion'] = $completion;

        return $slice;
    }
}

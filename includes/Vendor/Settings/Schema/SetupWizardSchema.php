<?php

namespace WeDevs\Dokan\Vendor\Settings\Schema;

/**
 * Fields of the vendor setup wizard's store and payment steps.
 *
 * Field ids match StoreSettingsSchema, so both screens share the same React fields and value mapping.
 *
 * @since DOKAN_SINCE
 */
class SetupWizardSchema {

    /**
     * Get the store step schema with the vendor's saved values.
     *
     * @since DOKAN_SINCE
     *
     * @param int $vendor_id Vendor user ID.
     *
     * @return array Flat list of settings elements.
     */
    public static function get_schema( int $vendor_id ): array {
        $info     = (array) dokan_get_store_info( $vendor_id );
        $elements = [
            [
                'id'          => 'setup_store',
                'type'        => 'page',
                'title'       => esc_html__( 'Store', 'dokan-lite' ),
                'description' => esc_html__( "The store's details are vital for tax purposes, product pickup, successful delivery, and building customer trust.", 'dokan-lite' ),
            ],
            [
                'id'       => 'store_details',
                'type'     => 'section',
                'page_id'  => 'setup_store',
                'title'    => '',
                'priority' => 10,
            ],
            self::get_address_field( $info ),
        ];

        if ( dokan_has_map_api_key() ) {
            $elements[] = self::get_map_field( $info );
        }

        if ( ! dokan_is_vendor_info_hidden( 'email' ) ) {
            $elements[] = self::get_show_email_field( $info );
        }

        /**
         * Filter the setup wizard step schemas.
         *
         * @since DOKAN_SINCE
         *
         * @param array  $elements  Flat schema elements with values.
         * @param int    $vendor_id Vendor user ID.
         * @param string $step      Wizard step the schema belongs to.
         */
        return apply_filters( 'dokan_setup_wizard_schema', $elements, $vendor_id, 'store' );
    }

    /**
     * Get the address field.
     *
     * @since DOKAN_SINCE
     *
     * @param array $info Store info.
     *
     * @return array
     */
    protected static function get_address_field( array $info ): array {
        $address = (array) ( $info['address'] ?? [] );

        return [
            'id'                  => 'address',
            'type'                => 'field',
            'variant'             => 'vendor_address',
            'section_id'          => 'store_details',
            'priority'            => 10,
            'part_order'          => [ 'country', 'state', 'city', 'zip', 'street_1', 'street_2' ],
            'part_columns'        => 1,
            'required_parts'      => array_keys( self::get_required_address_parts() ),
            'stateless_countries' => self::get_stateless_countries(),
            'allowed_countries'   => self::get_allowed_countries(),
            'value'               => [
                'street_1' => (string) ( $address['street_1'] ?? '' ),
                'street_2' => (string) ( $address['street_2'] ?? '' ),
                'city'     => (string) ( $address['city'] ?? '' ),
                'zip'      => (string) ( $address['zip'] ?? '' ),
                'country'  => (string) ( $address['country'] ?? '' ),
                'state'    => (string) ( $address['state'] ?? '' ),
            ],
            'default'             => [],
            'legacy_key'          => 'address',
            'validation_func'     => [ self::class, 'validate_address' ],
        ];
    }

    /**
     * Get the store map field.
     *
     * @since DOKAN_SINCE
     *
     * @param array $info Store info.
     *
     * @return array
     */
    protected static function get_map_field( array $info ): array {
        $provider = dokan_get_option( 'map_api_source', 'dokan_appearance', 'google_maps' );
        $key_name = 'mapbox' === $provider ? 'mapbox_access_token' : 'gmap_api_key';

        return [
            'id'         => 'store_map',
            'type'       => 'field',
            'variant'    => 'vendor_map',
            'section_id' => 'store_details',
            'priority'   => 30,
            'title'      => esc_html__( 'Map', 'dokan-lite' ),
            'provider'   => $provider,
            'api_key'    => dokan_get_option( $key_name, 'dokan_appearance', '' ),
            'value'      => [
                'location'     => (string) ( $info['location'] ?? '' ),
                'find_address' => (string) ( $info['find_address'] ?? '' ),
            ],
            'default'    => [
                'location'     => '',
                'find_address' => '',
            ],
        ];
    }

    /**
     * Get the switch that shows the vendor's email on the store page.
     *
     * @since DOKAN_SINCE
     *
     * @param array $info Store info.
     *
     * @return array
     */
    protected static function get_show_email_field( array $info ): array {
        return [
            'id'            => 'show_email',
            'type'          => 'field',
            'variant'       => 'switch',
            'section_id'    => 'store_details',
            'priority'      => 40,
            'title'         => esc_html__( 'Show email address in store', 'dokan-lite' ),
            'description'   => esc_html__( 'Display your account email on the store page so customers can reach you directly.', 'dokan-lite' ),
            'value'         => ( $info['show_email'] ?? 'no' ) === 'yes' ? 'yes' : 'no',
            'default'       => 'no',
            'legacy_key'    => 'show_email',
            'enable_state'  => [
                'label' => esc_html__( 'Visible', 'dokan-lite' ),
                'value' => 'yes',
            ],
            'disable_state' => [
                'label' => esc_html__( 'Hidden', 'dokan-lite' ),
                'value' => 'no',
            ],
        ];
    }

    /**
     * Get the payment step schema with the vendor's saved values.
     *
     * @since DOKAN_SINCE
     *
     * @param int $vendor_id Vendor user ID.
     *
     * @return array Flat list of settings elements.
     */
    public static function get_payment_schema( int $vendor_id ): array {
        $info    = (array) dokan_get_store_info( $vendor_id );
        $payment = (array) ( $info['payment'] ?? [] );
        // A never-saved option is a plain list, so the values hold the method keys.
        $active   = array_values( (array) dokan_withdraw_get_active_methods() );
        $gateways = [];
        $values   = [];

        if ( in_array( 'paypal', $active, true ) ) {
            $gateways[]       = self::get_paypal_gateway();
            $values['paypal'] = [ 'email' => (string) ( $payment['paypal']['email'] ?? '' ) ];
        }

        if ( in_array( 'bank', $active, true ) ) {
            $gateway        = self::get_bank_gateway();
            $gateways[]     = $gateway;
            $values['bank'] = self::get_bank_values( $gateway, (array) ( $payment['bank'] ?? [] ) );
        }

        $elements = [
            [
                'id'          => 'setup_payment',
                'type'        => 'page',
                'title'       => esc_html__( 'Payment', 'dokan-lite' ),
                'description' => esc_html__( 'Payment is crucial in the setup. Customers pay through these methods, while vendors withdraw using those.', 'dokan-lite' ),
            ],
            [
                'id'       => 'payment_section',
                'type'     => 'section',
                'page_id'  => 'setup_payment',
                'title'    => '',
                'priority' => 10,
            ],
            [
                'id'              => 'payment_methods',
                'type'            => 'field',
                'variant'         => 'payment_methods',
                'section_id'      => 'payment_section',
                'priority'        => 10,
                'gateways'        => $gateways,
                'value'           => $values,
                'default'         => [],
                'non_meta'        => true,
                'validation_func' => [ self::class, 'validate_payment_methods' ],
            ],
        ];

        /** This filter is documented in includes/Vendor/Settings/Schema/SetupWizardSchema.php */
        $elements = apply_filters( 'dokan_setup_wizard_schema', $elements, $vendor_id, 'payment' );

        return self::append_remaining_gateways( $elements, $active );
    }

    /**
     * Get the PayPal row.
     *
     * @since DOKAN_SINCE
     *
     * @return array
     */
    protected static function get_paypal_gateway(): array {
        return [
            'id'     => 'paypal',
            'title'  => dokan_withdraw_get_method_title( 'paypal' ),
            'logo'   => DOKAN_PLUGIN_ASSEST . '/images/admin-settings-icons/transaction/paypal.svg',
            'fields' => [
                [
                    'key'         => 'email',
                    'label'       => esc_html__( 'PayPal Email', 'dokan-lite' ),
                    'placeholder' => esc_html__( 'abc@email.com', 'dokan-lite' ),
                ],
            ],
        ];
    }

    /**
     * Get the bank transfer row.
     *
     * @since DOKAN_SINCE
     *
     * @return array
     */
    protected static function get_bank_gateway(): array {
        // Only marked in the form: a withdrawal needs these, but the vendor can add them later.
        $required_keys = array_keys( dokan_bank_payment_required_fields() );

        return [
            'id'          => 'bank',
            'title'       => dokan_withdraw_get_method_title( 'bank' ),
            'logo'        => DOKAN_PLUGIN_ASSEST . '/images/admin-settings-icons/transaction/bank-transfer.svg',
            'fields'      => [
                [
                    'key'         => 'ac_name',
                    'required'    => in_array( 'ac_name', $required_keys, true ),
                    'label'       => esc_html__( 'Account Holder Name', 'dokan-lite' ),
                    'placeholder' => esc_html__( 'Mr. John Doe', 'dokan-lite' ),
                ],
                [
                    'key'      => 'ac_type',
                    'required' => in_array( 'ac_type', $required_keys, true ),
                    'label'    => esc_html__( 'Account Type', 'dokan-lite' ),
                    'input'    => 'select',
                    'options'  => [
                        [
                            'value' => 'personal',
                            'label' => esc_html__( 'Personal', 'dokan-lite' ),
                        ],
                        [
                            'value' => 'business',
                            'label' => esc_html__( 'Business', 'dokan-lite' ),
                        ],
                    ],
                ],
                [
                    'key'         => 'ac_number',
                    'required'    => in_array( 'ac_number', $required_keys, true ),
                    'label'       => esc_html__( 'Account Number', 'dokan-lite' ),
                    'placeholder' => esc_html__( '12345678', 'dokan-lite' ),
                ],
                [
                    'key'         => 'routing_number',
                    'required'    => in_array( 'routing_number', $required_keys, true ),
                    'label'       => esc_html__( 'Routing Number', 'dokan-lite' ),
                    'placeholder' => esc_html__( 'BANK1234', 'dokan-lite' ),
                ],
                [
                    'key'         => 'bank_name',
                    'label'       => esc_html__( 'Bank Name', 'dokan-lite' ),
                    'placeholder' => esc_html__( 'State Bank', 'dokan-lite' ),
                ],
                [
                    'key'         => 'bank_addr',
                    'label'       => esc_html__( 'Bank Address', 'dokan-lite' ),
                    'input'       => 'textarea',
                    'placeholder' => esc_html__( 'State Bank', 'dokan-lite' ),
                ],
                [
                    'key'         => 'iban',
                    'label'       => esc_html__( 'Bank IBAN', 'dokan-lite' ),
                    'placeholder' => esc_html__( 'IE29', 'dokan-lite' ),
                ],
                [
                    'key'         => 'swift',
                    'label'       => esc_html__( 'Swift Code', 'dokan-lite' ),
                    'placeholder' => esc_html__( 'Swift Code', 'dokan-lite' ),
                ],
            ],
            'image'       => DOKAN_PLUGIN_ASSEST . '/images/withdraw-methods/bank-check.png',
            'declaration' => esc_html__( 'I attest that I am the owner and have full authorization to this bank account.', 'dokan-lite' ),
            'note'        => esc_html__( 'Double-check your account details to avoid withdrawal delays and fees.', 'dokan-lite' ),
        ];
    }

    /**
     * Get the vendor's saved values for the bank row.
     *
     * @since DOKAN_SINCE
     *
     * @param array $gateway The bank row config.
     * @param array $bank    Saved bank details.
     *
     * @return array
     */
    protected static function get_bank_values( array $gateway, array $bank ): array {
        $values = [];

        foreach ( wp_list_pluck( $gateway['fields'], 'key' ) as $key ) {
            $values[ $key ] = (string) ( $bank[ $key ] ?? '' );
        }

        // Saved as 'on' by the dashboard form; the checkbox here needs a boolean.
        $values['declaration'] = ! empty( $bank['declaration'] );

        return $values;
    }

    /**
     * Add a row for active methods that no schema describes, such as Stripe Express.
     *
     * They need their own connect screen, so the row links to the dashboard payment settings.
     *
     * @since DOKAN_SINCE
     *
     * @param array    $elements Flat schema elements.
     * @param string[] $active   Active withdraw method keys.
     *
     * @return array
     */
    protected static function append_remaining_gateways( array $elements, array $active ): array {
        foreach ( $elements as &$element ) {
            if ( 'payment_methods' !== ( $element['id'] ?? '' ) ) {
                continue;
            }

            $described = wp_list_pluck( (array) ( $element['gateways'] ?? [] ), 'id' );

            foreach ( $active as $method_key ) {
                if ( in_array( $method_key, $described, true ) ) {
                    continue;
                }

                // Like the legacy step, a method without a callback shows nothing.
                $method = dokan_withdraw_get_method( $method_key );

                if ( empty( $method['callback'] ) || ! is_callable( $method['callback'] ) ) {
                    continue;
                }

                $element['gateways'][] = [
                    'id'      => $method_key,
                    'title'   => dokan_withdraw_get_method_title( $method_key ),
                    'logo'    => dokan_withdraw_get_method_icon( $method_key ),
                    'connect' => [
                        'url'         => esc_url_raw( dokan_get_navigation_url( 'settings/payment' ) ),
                        'label'       => esc_html__( 'Open payment settings', 'dokan-lite' ),
                        'description' => esc_html__( 'Connect this method from your dashboard payment settings after you finish the setup. Your progress is saved.', 'dokan-lite' ),
                        'newTab'      => true,
                    ],
                ];
            }
        }

        return $elements;
    }

    /**
     * Validate the payment step. Every method is optional, so only a malformed email is an error.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $value The sanitized gateway values map.
     *
     * @return string[] Error messages (empty when valid).
     */
    public static function validate_payment_methods( $value ): array {
        $value  = (array) $value;
        $errors = [];

        foreach ( [ 'paypal', 'skrill' ] as $email_gateway ) {
            $email = (string) ( $value[ $email_gateway ]['email'] ?? '' );

            if ( '' !== $email && ! is_email( $email ) ) {
                $errors[] = sprintf(
                    /* translators: %s: payment gateway title */
                    esc_html__( 'Please enter a valid %s email address.', 'dokan-lite' ),
                    'paypal' === $email_gateway ? 'PayPal' : 'Skrill'
                );
            }
        }

        return $errors;
    }

    /**
     * The required address parts and the error shown when one is empty.
     *
     * @since DOKAN_SINCE
     *
     * @return array<string, string> Subfield key => error message.
     */
    protected static function get_required_address_parts(): array {
        return [
            'country'  => esc_html__( 'Country is required.', 'dokan-lite' ),
            'state'    => esc_html__( 'State is required.', 'dokan-lite' ),
            'city'     => esc_html__( 'City is required.', 'dokan-lite' ),
            'zip'      => esc_html__( 'Post/ZIP code is required.', 'dokan-lite' ),
            'street_1' => esc_html__( 'Street address is required.', 'dokan-lite' ),
        ];
    }

    /**
     * Countries the marketplace sells to, per WooCommerce's selling locations.
     *
     * @since DOKAN_SINCE
     *
     * @return string[] Country codes.
     */
    protected static function get_allowed_countries(): array {
        return array_keys( (array) WC()->countries->get_allowed_countries() );
    }

    /**
     * Countries that need no state. One that WooCommerce doesn't list still needs it, as in the legacy wizard.
     *
     * @since DOKAN_SINCE
     *
     * @return string[] Country codes.
     */
    protected static function get_stateless_countries(): array {
        $states = (array) WC()->countries->get_states();

        return array_keys( array_diff_key( $states, array_filter( $states ) ) );
    }

    /**
     * Validate the address with the legacy wizard's rules.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $value The sanitized address array.
     *
     * @return string[] Error messages (empty when valid).
     */
    public static function validate_address( $value ): array {
        $value    = (array) $value;
        $required = self::get_required_address_parts();
        $errors   = [];

        foreach ( [ 'street_1', 'city', 'zip' ] as $part ) {
            if ( empty( $value[ $part ] ) ) {
                $errors[] = $required[ $part ];
            }
        }

        $country = (string) ( $value['country'] ?? '' );

        if ( empty( $country ) ) {
            $errors[] = $required['country'];

            return $errors;
        }

        if ( ! in_array( $country, self::get_allowed_countries(), true ) ) {
            $errors[] = esc_html__( 'Please select a country this marketplace sells to.', 'dokan-lite' );

            return $errors;
        }

        if ( empty( $value['state'] ) && ! in_array( $country, self::get_stateless_countries(), true ) ) {
            $errors[] = $required['state'];
        }

        return $errors;
    }
}

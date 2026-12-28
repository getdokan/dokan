<?php

namespace WeDevs\Dokan\Traits;

use WP_Error;

/**
 * Sanitizes and validates values submitted for admin settings fields.
 *
 * Used by the settings route and the setup guide, so both accept and refuse the same values.
 *
 * @since DOKAN_SINCE
 */
trait SettingsFieldValues {

    /**
     * Sanitize and validate submitted values against their field definitions.
     *
     * Shared with the setup guide, so both routes accept and refuse the same values.
     *
     * @since DOKAN_SINCE
     *
     * @param array $fields      Field elements the values may belong to.
     * @param array $flat_values Submitted values keyed by field id or dot-path.
     *
     * @return array|WP_Error Sanitized values keyed by field id, or the validation errors.
     */
    protected function prepare_values( array $fields, array $flat_values ) {
        // Build lookup by field id (each id is globally unique per SchemaValidator).
        $by_id = [];
        foreach ( $fields as $field ) {
            if ( ! empty( $field['id'] ) ) {
                $by_id[ $field['id'] ] = $field;
            }
        }

        $validation_errors = [];
        $sanitized         = [];

        foreach ( $flat_values as $key => $value ) {
            // The form renderer (plugin-ui) emits dot-path keys like
            // `page.subpage.field_id` reflecting its internal tree state.
            // Normalize to the leaf id, which is what the schema declares
            // and what SchemaValidator guarantees to be globally unique.
            $leaf_id = false !== strpos( (string) $key, '.' )
                ? substr( (string) $key, strrpos( (string) $key, '.' ) + 1 )
                : (string) $key;

            $field = $by_id[ $leaf_id ] ?? null;

            if ( ! $field ) {
                continue;
            }

            // Validate the sanitized value so rules see what will actually be stored.
            $value  = $this->sanitize_field_value( $field, $value );
            $errors = $this->validate_field_value( $field, $value );
            if ( ! empty( $errors ) ) {
                // A hidden field is not on the form: keep what is stored instead of blocking the save.
                if ( ! $this->is_field_hidden( $field, $flat_values ) ) {
                    $validation_errors[ $leaf_id ] = $errors;
                }
                continue;
            }

            $sanitized[ $leaf_id ] = $value;
        }

        if ( ! empty( $validation_errors ) ) {
            return new WP_Error(
                'dokan_rest_validation_failed',
                __( 'Validation failed for one or more fields.', 'dokan-lite' ),
                [
                    'status' => 400,
                    'errors' => $validation_errors,
                ]
            );
        }

        return $sanitized;
    }

    /**
     * Check whether the submitted values hide a field through its dependencies.
     *
     * @since 5.2.0
     *
     * @param array $field  The field schema element.
     * @param array $values The submitted values.
     *
     * @return bool
     */
    protected function is_field_hidden( array $field, array $values ): bool {
        foreach ( $field['dependencies'] ?? [] as $dependency ) {
            $actual     = $values[ $dependency['key'] ?? '' ] ?? null;
            $expected   = $dependency['value'] ?? null;
            $comparison = $dependency['comparison'] ?? '==';

            // Without both values, or with another operator, the field counts as shown.
            if ( ! is_scalar( $actual ) || ! is_scalar( $expected ) || ! in_array( $comparison, [ '==', '===', '!=', '!==' ], true ) ) {
                continue;
            }

            $equal   = (string) $actual === (string) $expected;
            $matched = '!' === $comparison[0] ? ! $equal : $equal;

            if ( 'hide' === ( $dependency['effect'] ?? 'show' ) ? $matched : ! $matched ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate a field value against the field's validation rules.
     *
     * Applies declarative rules from `$field['validations']` (required,
     * min_value, max_value, not_in), then runs the optional per-field
     * `validation_func`, then exposes the accumulated errors to the
     * `dokan_admin_settings_validate_field` filter so addons can layer
     * variant-specific or cross-field validation on top.
     *
     * @since 5.2.0
     *
     * @param array $field The field schema element.
     * @param mixed $value The submitted value.
     *
     * @return string[] Array of error messages (empty if valid).
     */
    protected function validate_field_value( array $field, $value ): array {
        // INF/NaN can't be JSON-encoded and break later maths; report it alone, not beside range errors.
        // Numeric-looking strings count only for numeric fields, so a text value like '123e4567' stays valid.
        $numeric_field = in_array( $field['variant'] ?? '', [ 'number', 'currency', 'combine_input', 'category_based_commission' ], true );
        if ( $this->has_non_finite_number( $value, $numeric_field ) ) {
            return [ __( 'Please enter a valid number.', 'dokan-lite' ) ];
        }

        $errors      = [];
        $validations = $field['validations'] ?? [];
        $variant     = $field['variant'] ?? $field['field_type'] ?? '';

        foreach ( $validations as $rule ) {
            if ( is_array( $rule ) ) {
                foreach ( $rule as $rule_key => $rule_value ) {
                    switch ( $rule_key ) {
                        case 'required':
                        case 'not_empty':
                            if ( '' === $value || null === $value ) {
                                $errors[] = is_string( $rule_value ) ? $rule_value : __( 'This field is required.', 'dokan-lite' );
                            }
                            break;

                        case 'min_value':
                            if ( is_numeric( $value ) && (float) $value < (float) $rule_value ) {
                                /* translators: %s: minimum value */
                                $errors[] = sprintf( __( 'Value must be at least %s.', 'dokan-lite' ), $rule_value );
                            }
                            break;

                        case 'max_value':
                            if ( is_numeric( $value ) && (float) $value > (float) $rule_value ) {
                                /* translators: %s: maximum value */
                                $errors[] = sprintf( __( 'Value must be at most %s.', 'dokan-lite' ), $rule_value );
                            }
                            break;

                        case 'not_in':
                            if ( is_array( $rule_value ) && in_array( $value, $rule_value, true ) ) {
                                $errors[] = is_string( $rule_value ) ? $rule_value : __( 'This value is not allowed.', 'dokan-lite' );
                            }
                            break;
                    }
                }
            }
        }

        // Commission and withdraw charge fields: a percentage stays within 0–100 and a fixed fee is never negative.
        if ( in_array( $variant, [ 'combine_input', 'category_based_commission' ], true ) && is_array( $value ) ) {
            $errors = array_merge( $errors, $this->get_charge_errors( $value ) );
        }

        // Option-list fields only accept one of their declared options; empty means nothing selected.
        $allowed = $this->get_option_values( $field );
        if ( null !== $allowed && '' !== $value && null !== $value ) {
            foreach ( (array) $value as $selected ) {
                if ( ! is_scalar( $selected ) || ! in_array( (string) $selected, $allowed, true ) ) {
                    $errors[] = __( 'Please select a valid option.', 'dokan-lite' );
                    break;
                }
            }
        }

        // Run custom validation_func if present.
        if ( ! empty( $field['validation_func'] ) && is_callable( $field['validation_func'] ) ) {
            $result = call_user_func( $field['validation_func'], $value );
            if ( false === $result ) {
                $errors[] = __( 'Custom validation failed.', 'dokan-lite' );
            } elseif ( is_string( $result ) && '' !== $result ) {
                $errors[] = $result;
            }
        }

        /**
         * Filter the per-field validation errors before they are returned to the caller.
         *
         * Symmetric to `dokan_admin_settings_sanitize_field`. Use it to:
         * - Add validation errors for custom field variants the core controller
         *   does not know about (e.g. a Pro module's `color_with_alpha` variant).
         * - Layer cross-field or environment-aware rules (e.g. reject a
         *   payment-gateway selection when no credentials are configured).
         * - Localize or rewrite the default error messages.
         *
         * Removing an error from the returned array suppresses it; appending a
         * non-empty string adds one. Returning an empty array marks the field
         * as valid.
         *
         * @since 5.2.0
         *
         * @param string[] $errors  Accumulated error messages (may be empty).
         * @param array    $field   The field schema element being validated.
         * @param mixed    $value   The submitted value.
         * @param string   $variant The field's `variant` (or `field_type` fallback) for variant-specific dispatch.
         */
        return (array) apply_filters( 'dokan_rest_admin_settings_validate_field', $errors, $field, $value, $variant );
    }

    /**
     * Range errors for percentage / fixed-fee pairs, including nested per-category values.
     *
     * @since 5.2.0
     *
     * @param array $value Field value.
     *
     * @return string[]
     */
    protected function get_charge_errors( array $value ): array {
        $percentage_keys = [ 'admin_percentage', 'percentage' ];
        $fixed_keys      = [ 'additional_fee', 'flat', 'fixed' ];
        $errors          = [];

        array_walk_recursive(
            $value,
            static function ( $amount, $key ) use ( $percentage_keys, $fixed_keys, &$errors ) {
                // Empty means "not set"; the field's required rules decide whether that is allowed.
                if ( '' === $amount || null === $amount ) {
                    return;
                }

                if ( in_array( $key, $percentage_keys, true ) && ( ! is_numeric( $amount ) || $amount < 0 || $amount > 100 ) ) {
                    $errors['percentage'] = __( 'Percentage must be between 0 and 100.', 'dokan-lite' );
                } elseif ( in_array( $key, $fixed_keys, true ) && ( ! is_numeric( $amount ) || $amount < 0 ) ) {
                    $errors['fixed'] = __( 'Fixed fee must be 0 or more.', 'dokan-lite' );
                }
            }
        );

        return array_values( $errors );
    }

    /**
     * Allowed option values of a select/radio field, or null when the field has no fixed option list.
     *
     * @since 5.2.0
     *
     * @param array $field The field schema element.
     *
     * @return string[]|null
     */
    protected function get_option_values( array $field ): ?array {
        $variants = [ 'select', 'radio', 'radio_capsule', 'radio_box', 'customize_radio' ];
        $options  = $field['options'] ?? null;

        if ( ! in_array( $field['variant'] ?? '', $variants, true ) || ! is_array( $options ) || empty( $options ) ) {
            return null;
        }

        $is_list = array_keys( $options ) === range( 0, count( $options ) - 1 );
        $values  = [];
        foreach ( $options as $key => $option ) {
            if ( is_array( $option ) ) {
                // [ 'value' => …, 'title' => … ] row.
                $values[] = (string) ( $option['value'] ?? '' );
            } elseif ( $is_list ) {
                // A plain list is either the values themselves or index => label, so accept both.
                $values[] = (string) $option;
                $values[] = (string) $key;
            } else {
                // A value => label map.
                $values[] = (string) $key;
            }
        }

        return $values;
    }

    /**
     * Sanitize a field value based on its variant.
     *
     * @since 5.2.0
     *
     * @param array $field The field schema element.
     * @param mixed $value The submitted value.
     *
     * @return mixed Sanitized value.
     */
    protected function sanitize_field_value( array $field, $value ) {
        // Use custom sanitize_callback if provided.
        if ( ! empty( $field['sanitize_callback'] ) && is_callable( $field['sanitize_callback'] ) ) {
            return call_user_func( $field['sanitize_callback'], $value );
        }

        $variant = $field['variant'] ?? 'text';

        switch ( $variant ) {
            case 'text':
            case 'tel':
            case 'password':
            case 'show_hide':
            case 'copy_field':
            case 'base_field_label':
                return sanitize_text_field( $value );

            case 'textarea':
            case 'rich_text':
                return wp_kses_post( $value );

            case 'number':
            case 'currency':
                return is_numeric( $value ) ? $value + 0 : 0;

            case 'switch':
                // Allow the default on/off plus any custom on/off values a field
                // declares via enable_state/disable_state (e.g. provider switches
                // store their id when enabled and '' when disabled).
                $allowed_switch  = [ 'on', 'off' ];
                $disabled_switch = 'off';
                if ( isset( $field['enable_state']['value'] ) ) {
                    $allowed_switch[] = $field['enable_state']['value'];
                }
                if ( isset( $field['disable_state']['value'] ) ) {
                    $allowed_switch[]  = $field['disable_state']['value'];
                    $disabled_switch   = $field['disable_state']['value'];
                }
                return in_array( $value, $allowed_switch, true ) ? $value : $disabled_switch;

            case 'select':
            case 'radio':
            case 'radio_capsule':
            case 'radio_box':
            case 'customize_radio':
            case 'refresh_select':
            case 'select_color_picker':
                return sanitize_text_field( $value );

            case 'checkbox':
            case 'multicheck':
                if ( is_array( $value ) ) {
                    return array_map( 'sanitize_text_field', $value );
                }
                return sanitize_text_field( $value );

            case 'combine_input':
            case 'double_input':
            case 'category_based_commission':
            case 'repeater':
            case 'vendor_info_preview':
            case 'single_product_preview':
                // Complex types — sanitize recursively.
                return $this->sanitize_recursive( $value );

            case 'wp_media_upload':
                // Media fields hold an attachment URL; esc_url_raw() drops unsafe schemes such as javascript:.
                if ( is_numeric( $value ) ) {
                    return absint( $value );
                }
                return is_string( $value ) ? esc_url_raw( $value ) : '';

            case 'html':
            case 'notice':
            case 'info':
                // Display-only fields — no user input to sanitize.
                return $value;

            default:
                /**
                 * Filter to sanitize custom field variants.
                 *
                 * @since 5.2.0
                 *
                 * @param mixed  $value   The raw value.
                 * @param array  $field   The field schema element.
                 * @param string $variant The field variant string.
                 */
                return apply_filters( 'dokan_rest_admin_settings_sanitize_field', $value, $field, $variant );
        }
    }

    /**
     * Whether a value is, or contains, an infinite or NaN number.
     *
     * @since 5.2.0
     *
     * @param mixed $value           Sanitized field value.
     * @param bool  $numeric_strings Also treat numeric strings like '1e400' as numbers.
     *
     * @return bool
     */
    protected function has_non_finite_number( $value, bool $numeric_strings = false ): bool {
        if ( is_float( $value ) ) {
            return ! is_finite( $value );
        }
        if ( $numeric_strings && is_string( $value ) && is_numeric( $value ) ) {
            return ! is_finite( (float) $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $item ) {
                if ( $this->has_non_finite_number( $item, $numeric_strings ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Recursively sanitize an array/object value.
     *
     * @since 5.2.0
     *
     * @param mixed $value The value to sanitize.
     *
     * @return mixed
     */
    protected function sanitize_recursive( $value ) {
        if ( is_array( $value ) ) {
            return array_map( [ $this, 'sanitize_recursive' ], $value );
        }

        if ( is_string( $value ) ) {
            return sanitize_text_field( $value );
        }

        if ( is_numeric( $value ) ) {
            return $value + 0;
        }

        if ( is_bool( $value ) ) {
            return $value;
        }

        return $value;
    }
}

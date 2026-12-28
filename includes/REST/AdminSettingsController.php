<?php

namespace WeDevs\Dokan\REST;

use WeDevs\Dokan\Admin\Settings\Migration\LegacyMirror;
use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepository;
use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepositoryInterface;
use WeDevs\Dokan\Admin\Settings\Schema\SettingsRegistry;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Admin Settings REST Controller.
 *
 * GET  /dokan/v1/admin/settings          — Returns the full flat array schema with values.
 * PUT  /dokan/v1/admin/settings/{page_id} — Saves flat values for a specific page.
 *
 * @since 5.2.0
 */
class AdminSettingsController extends DokanBaseAdminController {

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'settings';

    /**
     * Settings registry instance.
     *
     * @var SettingsRegistry
     */
    protected SettingsRegistry $registry;

    /**
     * Settings repository instance.
     *
     * @var SettingsRepositoryInterface
     */
    protected SettingsRepositoryInterface $settings_repo;

    /**
     * Legacy mirror, which fires the legacy save hooks.
     *
     * @var LegacyMirror
     */
    protected LegacyMirror $legacy_mirror;

    /**
     * Constructor.
     *
     * @param SettingsRegistry|null            $registry      Optional registry instance (for testing).
     * @param SettingsRepositoryInterface|null $settings_repo Optional repository instance (for testing).
     * @param LegacyMirror|null                $legacy_mirror Optional legacy mirror (for testing).
     */
    public function __construct( ?SettingsRegistry $registry = null, ?SettingsRepositoryInterface $settings_repo = null, ?LegacyMirror $legacy_mirror = null ) {
        $this->registry      = $registry ?? new SettingsRegistry();
        $this->settings_repo = $settings_repo ?? new SettingsRepository();
        $this->legacy_mirror = $legacy_mirror ?? dokan_get_container()->get( LegacyMirror::class );
    }

    /**
     * Register REST routes.
     *
     * @since 5.2.0
     */
    public function register_routes() {
        // GET /dokan/v1/admin/settings — full schema with values.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'check_permission' ],
                ],
                'schema' => [ $this, 'get_public_item_schema' ],
            ]
        );

        // PUT /dokan/v1/admin/settings/{page_id} — save values for a page.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<page_id>[a-z_-]+)',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'update_item' ],
                    'permission_callback' => [ $this, 'check_permission' ],
                    'args'                => [
                        'page_id' => [
                            'description' => __( 'The page ID to save settings for.', 'dokan-lite' ),
                            'type'        => 'string',
                            'required'    => true,
                        ],
                        'values' => [
                            'description' => __( 'Flat key-value map of field values.', 'dokan-lite' ),
                            'type'        => 'object',
                            'required'    => true,
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * GET handler — returns the full flat array schema with populated values.
     *
     * @since 5.2.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function get_items( $request ) {
        $schema = $this->registry->get_schema();

        /**
         * Filter the admin settings REST response.
         *
         * @since 5.2.0
         *
         * @param array $schema The full flat array schema with values.
         */
        $schema = apply_filters( 'dokan_rest_admin_settings_response', $schema );

        return rest_ensure_response( $schema );
    }

    /**
     * PUT handler — saves field values for a specific page.
     *
     * Expects request body:
     * ```json
     * {
     *   "page_id": "general",
     *   "values": {
     *     "custom_store_url": "store",
     *     "admin_percentage": "10"
     *   }
     * }
     * ```
     *
     * The keys in `values` are field ids (globally unique per SchemaValidator).
     * Unknown keys are silently ignored. Values are merged into the single
     * `dokan_admin_settings` wp_option.
     *
     * @since 5.2.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( $request ) {
        $page_id     = $request->get_param( 'page_id' );
        $flat_values = $request->get_param( 'values' );

        if ( ! is_array( $flat_values ) ) {
            return new WP_Error(
                'dokan_rest_invalid_values',
                __( 'Values must be an object.', 'dokan-lite' ),
                [ 'status' => 400 ]
            );
        }

        $schema = $this->registry->get_schema();
        $fields = $this->get_fields_by_page( $schema, $page_id );

        if ( empty( $fields ) ) {
            return new WP_Error(
                'dokan_rest_invalid_page',
                /* translators: %s: page ID */
                sprintf( __( 'No fields found for page "%s".', 'dokan-lite' ), $page_id ),
                [ 'status' => 404 ]
            );
        }

        $sanitized = $this->prepare_values( $fields, $flat_values );
        if ( is_wp_error( $sanitized ) ) {
            return $sanitized;
        }

        // Legacy listeners (validation, capabilities, crons) still hook the per-section save actions.
        $legacy_before = $this->legacy_mirror->before_save( $sanitized );
        if ( is_wp_error( $legacy_before ) ) {
            return $legacy_before;
        }

        /**
         * Fired before saving admin settings.
         *
         * @since 5.2.0
         *
         * @param string $page_id     The page being saved.
         * @param array  $sanitized   Sanitized values keyed by field id.
         * @param string $storage_key The wp_options key.
         */
        do_action( 'dokan_rest_before_saving_settings', $page_id, $sanitized, SettingsRepository::OPTION_KEY );

        $this->settings_repo->update( $sanitized );
        $merged = $this->settings_repo->all();

        $this->legacy_mirror->after_save( $legacy_before );

        /**
         * Fired after saving admin settings.
         *
         * @since 5.2.0
         *
         * @param string $page_id     The page that was saved.
         * @param array  $sanitized   Sanitized values that were saved.
         * @param string $storage_key The wp_options key.
         * @param array  $merged      The full merged settings array.
         */
        do_action( 'dokan_rest_after_saving_settings', $page_id, $sanitized, SettingsRepository::OPTION_KEY, $merged );

        $this->registry->clear_cache();

        return rest_ensure_response( apply_filters( 'dokan_rest_admin_settings_response', $this->registry->get_schema() ) );
    }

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
    public function prepare_values( array $fields, array $flat_values ) {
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
     * Get all field elements belonging to a specific page.
     *
     * @since 5.2.0
     *
     * @param array  $schema  The full schema.
     * @param string $page_id The page ID.
     *
     * @return array Field elements.
     */
    protected function get_fields_by_page( array $schema, string $page_id ): array {
        // Collect all element IDs that belong to this page.
        $page_element_ids = $this->collect_page_descendants( $schema, $page_id );

        return array_filter(
            $schema,
            fn( $el ) => 'field' === ( $el['type'] ?? '' ) && in_array( $el['id'], $page_element_ids, true )
        );
    }

    /**
     * Recursively collect all descendant element IDs for a page.
     *
     * @since 5.2.0
     *
     * @param array  $schema  The full schema.
     * @param string $page_id The page ID.
     *
     * @return string[] All descendant element IDs.
     */
    protected function collect_page_descendants( array $schema, string $page_id ): array {
        $parent_pointers = [ 'page_id', 'subpage_id', 'tab_id', 'section_id', 'subsection_id', 'field_group_id' ];
        $ids             = [];
        $queue           = [ $page_id ];

        while ( ! empty( $queue ) ) {
            $parent_id = array_shift( $queue );

            foreach ( $schema as $el ) {
                $el_id = $el['id'] ?? '';

                foreach ( $parent_pointers as $pointer ) {
                    if ( ( $el[ $pointer ] ?? '' ) === $parent_id && ! in_array( $el_id, $ids, true ) ) {
                        $ids[]   = $el_id;
                        $queue[] = $el_id;
                        break;
                    }
                }
            }
        }

        return $ids;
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

    /**
     * REST schema for the settings endpoint.
     *
     * @since 5.2.0
     *
     * @return array
     */
    public function get_item_schema(): array {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'dokan_admin_settings',
            'type'    => 'array',
            'items'   => [
                'type'       => 'object',
                'properties' => [
                    'id'           => [
                        'description' => __( 'Settings element ID.', 'dokan-lite' ),
                        'type'        => 'string',
                        'required'    => true,
                    ],
                    'type'         => [
                        'description' => __( 'Element type (page, subpage, section, field, etc.).', 'dokan-lite' ),
                        'type'        => 'string',
                    ],
                    'variant'      => [
                        'description' => __( 'Field input variant (text, switch, select, etc.).', 'dokan-lite' ),
                        'type'        => 'string',
                    ],
                    'value'        => [
                        'description' => __( 'Field value.', 'dokan-lite' ),
                        'type'        => [ 'string', 'integer', 'array', 'number', 'boolean', 'object' ],
                    ],
                ],
            ],
        ];
    }
}

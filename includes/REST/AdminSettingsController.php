<?php

namespace WeDevs\Dokan\REST;

use WeDevs\Dokan\Admin\Settings\Migration\LegacyMirror;
use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepository;
use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepositoryInterface;
use WeDevs\Dokan\Admin\Settings\Schema\SettingsRegistry;
use WeDevs\Dokan\Traits\SettingsFieldValues;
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

    use SettingsFieldValues;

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

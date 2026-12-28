<?php

namespace WeDevs\Dokan\Abilities\Definitions;

use WeDevs\Dokan\Abilities\Support\Ability;

defined( 'ABSPATH' ) || exit;

/**
 * Ability: list / search vendors.
 *
 * Lets an admin or shop manager discover the vendor to assign a product to (the `vendor_id`
 * consumed by the product-create abilities), and backs the public store directory.
 *
 * Listing approved vendors is public; listing pending ones is restricted to store managers.
 *
 * @since 5.0.15
 */
class VendorsQuery extends AbstractVendorAbility {

    /**
     * Ability name.
     *
     * @since 5.0.15
     *
     * @return string
     */
    public static function get_name(): string {
        return 'dokan/vendors-query';
    }

    /**
     * Ability registration arguments.
     *
     * @since 5.0.15
     *
     * @return array
     */
    public static function get_registration_args(): array {
        return [
            'label'               => __( 'List vendors', 'dokan-lite' ),
            'description'         => __( 'Search the marketplace vendors to find the vendor a product should be assigned to.', 'dokan-lite' ),
            'category'            => 'dokan',
            'ability_class'       => Ability::class,
            'input_schema'        => [
                'type'                 => 'object',
                'properties'           => [
                    'search'   => [
                        'type'        => 'string',
                        'description' => __( 'Filter vendors by store name, name, email, or login.', 'dokan-lite' ),
                    ],
                    'status'   => [
                        'type'        => 'string',
                        'enum'        => [ 'approved', 'pending', 'all' ],
                        'default'     => 'approved',
                        'description' => __( 'Which vendors to list. Only store admins may list pending vendors; other callers always receive approved vendors.', 'dokan-lite' ),
                    ],
                    'page'     => [
                        'type'    => 'integer',
                        'minimum' => 1,
                        'default' => 1,
                    ],
                    'per_page' => [
                        'type'    => 'integer',
                        'minimum' => 1,
                        'maximum' => 100,
                        'default' => 10,
                    ],
                ],
                'additionalProperties' => false,
            ],
            'output_schema'       => [
                'type'                 => 'object',
                'properties'           => [
                    'vendors'  => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'properties' => [
                                'id'                => [ 'type' => 'integer' ],
                                'store_name'        => [ 'type' => 'string' ],
                                'shop_url'          => [ 'type' => 'string' ],
                                'selling_activated' => [
                                    'type'        => 'boolean',
                                    'description' => __( 'Whether the store is live and may transact (Selling Activation).', 'dokan-lite' ),
                                ],
                            ],
                        ],
                    ],
                    'page'     => [ 'type' => 'integer' ],
                    'per_page' => [ 'type' => 'integer' ],
                ],
                'additionalProperties' => false,
            ],
            'execute_callback'    => [ __CLASS__, 'execute' ],
            // The approved store directory is public marketplace data (mirrors the public
            // `dokan/v1/stores` REST endpoint), so vendor listing is available to everyone.
            // Pending vendors are not public — see resolve_status().
            'permission_callback' => '__return_true',
            'meta'                => self::base_meta( true ),
        ];
    }

    /**
     * Resolve the vendor status a caller is allowed to list.
     *
     * A vendor awaiting approval has not been accepted into the marketplace and is not public
     * information, so `pending` and `all` are restricted to Store Admins. Other callers are
     * coerced to `approved` rather than rejected, keeping the public directory usable.
     *
     * @since 5.0.15
     *
     * @param array $input Ability input.
     *
     * @return string One of `approved`, `pending`, `all`.
     */
    protected static function resolve_status( array $input ): string {
        $status = isset( $input['status'] ) ? sanitize_key( (string) $input['status'] ) : 'approved';

        if ( ! in_array( $status, [ 'approved', 'pending', 'all' ], true ) ) {
            return 'approved';
        }

        if ( 'approved' !== $status && ! self::is_store_admin() ) {
            return 'approved';
        }

        return $status;
    }

    /**
     * Find the vendors whose store name or user fields (name, email, login) match the search.
     *
     * @since DOKAN_SINCE
     *
     * @param string $search Text to look for.
     * @param string $status One of `approved`, `pending`, `all`.
     *
     * @return array Vendor IDs for the `include` argument, always with 0.
     */
    protected static function search_vendor_ids( string $search, string $status ): array {
        $args = [
            'fields'      => 'ID',
            'number'      => -1,
            'count_total' => false,
            'status'      => [ $status ],
        ];

        $user_field_args = array_merge( $args, [ 'search' => '*' . $search . '*' ] );
        $store_name_args = array_merge(
            $args,
            [
                'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    [
                        'key'     => 'dokan_store_name',
                        'value'   => $search,
                        'compare' => 'LIKE',
                    ],
                ],
            ]
        );

        // WordPress would require both to match in one query, so the store name is searched on its own.
        $user_field_matches = dokan()->vendor->get_vendors( $user_field_args );
        $store_name_matches = dokan()->vendor->get_vendors( $store_name_args );

        // An empty list would mean "every vendor", so 0 is always in it: no user has that ID.
        return array_merge( [ 0 ], $user_field_matches, $store_name_matches );
    }

    /**
     * Execute the ability.
     *
     * @since 5.0.15
     *
     * @param array $input Ability input.
     *
     * @return array|\WP_Error
     */
    public static function execute( array $input ) {
        $status = self::resolve_status( $input );

        list( $page, $per_page ) = self::pagination( $input );

        // No role__in override: the Vendor Manager's default (seller + administrator) is what the
        // public `dokan/v1/stores` endpoint uses, so admin-owned stores appear here too.
        $args = [
            'number' => $per_page,
            'offset' => ( $page - 1 ) * $per_page,
            'status' => [ $status ],
        ];

        $search = wc_clean( (string) ( $input['search'] ?? '' ) );

        if ( '' !== $search ) {
            $args['include'] = self::search_vendor_ids( $search, $status );
        }

        $vendors = dokan()->vendor->get_vendors( $args );

        $items = array_map(
            static function ( $vendor ) {
                return [
                    'id'                => (int) $vendor->get_id(),
                    'store_name'        => (string) $vendor->get_shop_name(),
                    'shop_url'          => (string) $vendor->get_shop_url(),
                    'selling_activated' => (bool) $vendor->is_enabled(),
                ];
            },
            $vendors
        );

        return [
            'vendors'  => $items,
            'page'     => $page,
            'per_page' => $per_page,
        ];
    }
}

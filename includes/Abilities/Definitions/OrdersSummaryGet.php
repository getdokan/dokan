<?php

namespace WeDevs\Dokan\Abilities\Definitions;

use WeDevs\Dokan\Abilities\Support\Ability;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Ability: order counts per status for one store.
 *
 * The cheapest high-value order read: "how many orders are pending or processing" without
 * pulling a single customer row. Vendors and their staff get their own store; a Store Admin names
 * the store with `vendor_id`.
 *
 * @since 5.3.10
 */
class OrdersSummaryGet extends AbstractVendorAbility {

    /**
     * Ability name.
     *
     * @since 5.3.10
     *
     * @return string
     */
    public static function get_name(): string {
        return 'dokan/orders-summary-get';
    }

    /**
     * Ability registration arguments.
     *
     * @since 5.3.10
     *
     * @return array
     */
    public static function get_registration_args(): array {
        return [
            'label'               => __( 'Get order summary', 'dokan-lite' ),
            'description'         => __( 'Order counts per status for a store, without any customer data. Vendors and vendor staff get their own store; a store admin passes vendor_id to name the store.', 'dokan-lite' ),
            'category'            => 'dokan',
            'ability_class'       => Ability::class,
            'input_schema'        => [
                'type'                 => 'object',
                'properties'           => [
                    'vendor_id' => [
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'description' => __( 'Store to count orders for. Required for store admins; vendors always get their own store.', 'dokan-lite' ),
                    ],
                ],
                'additionalProperties' => false,
            ],
            'output_schema'       => [
                'type'                 => 'object',
                'properties'           => [
                    'vendor_id' => [ 'type' => 'integer' ],
                    'total'     => [
                        'type'        => 'integer',
                        'description' => __( 'All orders of the store, every status.', 'dokan-lite' ),
                    ],
                    'counts'    => [
                        'type'                 => 'object',
                        'description'          => __( 'Order count per status slug, e.g. processing, on-hold, completed.', 'dokan-lite' ),
                        'additionalProperties' => [ 'type' => 'integer' ],
                    ],
                ],
                'additionalProperties' => false,
            ],
            'execute_callback'    => [ __CLASS__, 'execute' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
            'meta'                => self::base_meta( true ),
        ];
    }

    /**
     * Gated like the dashboard's order report.
     *
     * @since 5.3.10
     *
     * @return string
     */
    protected static function required_capability(): string {
        return 'dokan_view_order_report';
    }

    /**
     * Execute the ability.
     *
     * @since 5.3.10
     *
     * @param array $input Ability input.
     *
     * @return array|WP_Error
     */
    public static function execute( array $input ) {
        $denied = self::guard();

        if ( $denied ) {
            return $denied;
        }

        $vendor_id = self::resolve_vendor_id( $input );

        if ( is_wp_error( $vendor_id ) ) {
            return $vendor_id;
        }

        $raw = (array) dokan()->order->count_orders( $vendor_id );

        return [
            'vendor_id' => $vendor_id,
            'total'     => (int) ( $raw['total'] ?? 0 ),
            'counts'    => self::counts_by_status( $raw ),
        ];
    }

    /**
     * The store to count for: a vendor or staff member's own, or the one a Store Admin names.
     *
     * @since 5.3.10
     *
     * @param array $input Ability input.
     *
     * @return int|WP_Error
     */
    protected static function resolve_vendor_id( array $input ) {
        // Everyone below Store Admin is pinned to their own store, whatever they pass.
        if ( ! self::is_store_admin() ) {
            return self::current_vendor_id();
        }

        // A Store Admin is the marketplace, not a store: "my orders" means nothing without a vendor_id.
        if ( empty( $input['vendor_id'] ) ) {
            return new WP_Error( 'dokan_ability_invalid_vendor', __( 'Pass vendor_id: a store admin names the store to count orders for.', 'dokan-lite' ), [ 'status' => 400 ] );
        }

        $vendor_id = absint( $input['vendor_id'] );

        if ( ! dokan_is_user_seller( $vendor_id ) ) {
            return new WP_Error( 'dokan_ability_invalid_vendor', __( 'The selected vendor_id is not a valid vendor.', 'dokan-lite' ), [ 'status' => 400 ] );
        }

        return $vendor_id;
    }

    /**
     * Counts keyed by status slug, as agents and the REST API speak it.
     *
     * @since 5.3.10
     *
     * @param array $raw Output of `dokan()->order->count_orders()`: keyed `wc-<status>`, plus `total`.
     *
     * @return array<string, int>
     */
    protected static function counts_by_status( array $raw ): array {
        $counts = [];

        foreach ( $raw as $status => $count ) {
            if ( 'total' === $status ) {
                continue;
            }

            $status = (string) $status;

            // Stored as `wc-processing`; agents and the REST API speak `processing`.
            if ( 0 === strpos( $status, 'wc-' ) ) {
                $status = substr( $status, 3 );
            }

            $counts[ $status ] = (int) $count;
        }

        return $counts;
    }
}

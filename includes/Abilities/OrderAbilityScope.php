<?php

namespace WeDevs\Dokan\Abilities;

use WeDevs\Dokan\Abilities\Support\AbilityArgs;
use WeDevs\Dokan\Abilities\Support\OwnershipGate;
use WeDevs\Dokan\Abilities\Support\RequestContext;
use WeDevs\Dokan\Abilities\Support\VendorPayload;
use WeDevs\Dokan\Contracts\Hookable;

defined( 'ABSPATH' ) || exit;

/**
 * Vendor-scopes WooCommerce order abilities for multivendor sites.
 *
 * WooCommerce 10.9.0 registers order abilities in two layers, both of which run as the
 * authenticated user and act on the whole store:
 *
 *  - Layer 1 (deprecated REST proxy): `woocommerce/orders-*` re-dispatch standard WC REST
 *    requests via `rest_do_request()`.
 *  - Layer 2 (domain abilities): `woocommerce/orders-query`, `order-add-note`,
 *    `order-update-status` call WC CRUD directly.
 *
 * Rather than re-implementing any ability, this class makes BOTH layers vendor-safe through
 * cross-cutting, public seams:
 *
 *  - Per-object permission: `woocommerce_rest_check_permissions` keeps orders private to the
 *    owning vendor (admins unscoped).
 *  - List scoping: the WC order data-store (legacy CPT + HPOS) and REST query filters constrain
 *    order listings to the current vendor's orders.
 *  - In-place extension: order-list output is annotated with the Dokan parent / Suborder
 *    relationship and owning vendor, so totals can be summed without double-counting a parent and
 *    its Suborders.
 *
 * In Dokan a multi-vendor order is split into a parent (full amount) and one Suborder per vendor
 * (their portion); a single-vendor order is not split. A vendor owns their Suborders / single
 * orders, never the parent.
 *
 * Everything is gated to (Ability Context && vendor) so normal storefront / admin / REST traffic
 * is untouched, and store admins (manage_woocommerce) stay unscoped.
 *
 * @since 5.0.15
 */
class OrderAbilityScope implements Hookable {

    /**
     * Cached vendor order IDs for the current request.
     *
     * @var int[]|null
     */
    private ?array $vendor_order_ids = null;

    /**
     * Re-entrancy guard while resolving the vendor order IDs.
     *
     * Resolving the IDs runs `dokan()->order->all()`, which re-triggers the order query
     * filters below; this prevents recursion / double scoping.
     *
     * @var bool
     */
    private bool $resolving_order_ids = false;

    /**
     * WooCommerce order abilities whose output is enriched with Dokan order relationships.
     *
     * Both layers are named: `/woocommerce/mcp` exposes only the Layer 1 (REST proxy) abilities,
     * while Layer 2 is reached through the abilities REST API and third-party MCP servers. Naming
     * one layer only would leave the annotation inert on whichever surface a client happens to use.
     *
     * @var string[]
     */
    private const ORDER_OUTPUT_ABILITIES = [
        // Layer 2: a collection (`orders`) or a single entity (`order`).
        'woocommerce/orders-query',
        'woocommerce/order-update-status',
        'woocommerce/order-add-note',
        // Layer 1.
        'woocommerce/orders-list',
        'woocommerce/orders-get',
        'woocommerce/orders-create',
        'woocommerce/orders-update',
    ];

    /**
     * WooCommerce order abilities a Vendor or Vendor Staff may run: reading their orders, and the
     * two changes the vendor dashboard offers, a status change and a note. Every other order
     * ability stays with the Store Admin, including one a later WooCommerce adds.
     *
     * @var string[]
     */
    private const VENDOR_ORDER_ABILITIES = [
        'woocommerce/orders-query',
        'woocommerce/order-notes-query',
        'woocommerce/order-refunds-query',
        'woocommerce/order-update-status',
        'woocommerce/order-add-note',
        // WooCommerce 10.9 to 11.2 (REST bridge).
        'woocommerce/orders-list',
        'woocommerce/orders-get',
    ];

    /**
     * Order abilities registered without an execute callback, by name: their output is
     * annotated on WordPress 7.1's result filter instead of a wrapped callback.
     *
     * @var string[]
     */
    private array $unwrapped_abilities = [];

    /**
     * Register hooks.
     *
     * @since 5.0.15
     *
     * @return void
     */
    public function register_hooks(): void {
        // Shared Ability-Context signals (registered once across the product / order scopers).
        RequestContext::register_detection_hooks();

        // Per-object permission: orders are private to the owning vendor (admins unscoped).
        add_filter( 'woocommerce_rest_check_permissions', [ $this, 'scope_order_permissions' ], 99, 4 );

        // Orders list scoping (Layer 2: legacy CPT + HPOS data stores; Layer 1: REST controller).
        add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', [ $this, 'scope_orders_query' ], 99 );
        add_filter( 'woocommerce_orders_table_datastore_get_orders_query', [ $this, 'scope_orders_query' ], 99 );
        add_filter( 'woocommerce_rest_orders_prepare_object_query', [ $this, 'scope_rest_orders_query' ], 99 );

        // Annotate order output with the Dokan parent / Suborder relationship, owning vendor and
        // earning, and decide what a vendor may do and hears when refused.
        add_filter( 'wp_register_ability_args', [ $this, 'extend_order_abilities' ], AbilityArgs::SCOPE_PRIORITY, 2 );

        // WordPress 7.1 also filters the permission result: the same decisions, a second time.
        add_filter( 'wp_ability_permission_result', [ $this, 'honour_order_status_change_setting' ], AbilityArgs::RULE_RESULT_PRIORITY, 2 );
        add_filter( 'wp_ability_permission_result', [ $this, 'limit_vendor_order_abilities' ], AbilityArgs::RULE_RESULT_PRIORITY, 2 );
        add_filter( 'wp_ability_permission_result', [ $this, 'explain_vendor_denial' ], AbilityArgs::EXPLAIN_RESULT_PRIORITY, 2 );

        // The abilities that cannot be wrapped (see $unwrapped_abilities) are annotated on
        // WordPress 7.1's result filter.
        add_filter( 'wp_ability_execute_result', [ $this, 'enrich_unwrapped_result' ], 10, 2 );
    }

    /**
     * Turn a bare refusal of an order ability into one that says what a vendor can do about it.
     *
     * Applied inside the wrapped permission callback and again on `wp_ability_permission_result`;
     * an explained refusal passes through the second time.
     *
     * @since DOKAN_SINCE
     *
     * @param bool|\WP_Error $result       The permission decided so far.
     * @param string         $ability_name The ability being checked.
     *
     * @return bool|\WP_Error
     */
    public function explain_vendor_denial( $result, $ability_name ) {
        if ( ! OwnershipGate::is_bare_vendor_refusal( $result, (string) $ability_name, 'woocommerce/order' ) ) {
            return $result;
        }

        return new \WP_Error( 'dokan_order_not_in_store', __( 'This order is not your store\'s, or your account may not manage orders.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Refuse `woocommerce/order-update-status` to vendors when the "Order Status Change" selling
     * option is off, mirroring Dokan's own REST order update.
     *
     * Only a Vendor or Vendor Staff in an Ability Context is refused; a Store Admin, and any
     * caller outside an Ability Context, keeps WooCommerce's answer. The option is read the way
     * `REST\OrderController` reads it.
     *
     * @since DOKAN_SINCE
     *
     * @param bool|\WP_Error $result       The permission decided so far.
     * @param string         $ability_name The ability being checked.
     *
     * @return bool|\WP_Error
     */
    public function honour_order_status_change_setting( $result, $ability_name ) {
        if ( true !== $result || 'woocommerce/order-update-status' !== $ability_name || ! RequestContext::is_vendor_ability_context() ) {
            return $result;
        }

        if ( 'on' === dokan_get_option( 'order_status_change', 'dokan_selling', 'on' ) ) {
            return $result;
        }

        return new \WP_Error( 'dokan_order_status_change_disabled', __( 'Vendors are not allowed to change order status on this marketplace.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Refuse every order ability outside the vendor's list to a Vendor or Vendor Staff, with the
     * reason. A Store Admin, and a caller who is no vendor, keeps WooCommerce's answer. The rule
     * does not wait for an Ability Context: the Abilities REST API checks permission before one
     * starts.
     *
     * The ownership gate alone would admit some of them: it grants a vendor `edit` on their own
     * orders for the notes and status tools, which WooCommerce 11.4's order-update and
     * order-send-email check too.
     *
     * @since DOKAN_SINCE
     *
     * @param bool|\WP_Error $result       The permission decided so far.
     * @param string         $ability_name The ability being checked.
     *
     * @return bool|\WP_Error
     */
    public function limit_vendor_order_abilities( $result, $ability_name ) {
        $ability_name = (string) $ability_name;

        if ( is_wp_error( $result ) || 0 !== strpos( $ability_name, 'woocommerce/order' ) || in_array( $ability_name, self::VENDOR_ORDER_ABILITIES, true ) ) {
            return $result;
        }

        if ( current_user_can( 'manage_woocommerce' ) || ! dokan_is_user_seller( dokan_get_current_user_id() ) ) {
            return $result;
        }

        return new \WP_Error( 'dokan_order_ability_store_admin_only', __( 'Only the Store Admin can use this order tool. A vendor can read their own orders, change an order status and add notes.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Keep orders private to the owning vendor on per-object WooCommerce REST permission checks.
     *
     * Governs `wc_rest_check_post_permissions()` for shop orders. Reads are allowed at the
     * collection level (rows are scoped by the order query) and for a vendor's own orders.
     *
     * Writes go through {@see OwnershipGate}, which asserts ownership here rather than delegating
     * to WooCommerce. Native capabilities do **not** deny cross-vendor order writes: with this
     * filter removed, `wc_rest_check_post_permissions( 'shop_order', 'edit', $foreign )` returns
     * `true`. This class is load-bearing — see ADR-0006.
     *
     * @since 5.0.15
     *
     * @param bool   $permission Whether the action is currently permitted.
     * @param string $context    Request context: read, create, edit, delete, batch.
     * @param int    $object_id  Target object ID (0 for collection-level checks).
     * @param string $post_type  Post type being checked.
     *
     * @return bool
     */
    public function scope_order_permissions( $permission, $context, $object_id, $post_type ) {
        if ( 'shop_order' !== $post_type || ! RequestContext::is_ability_context() ) {
            return $permission;
        }

        return $this->scope_order_permission( $permission, $context, absint( $object_id ) );
    }

    /**
     * Permission for a single order: private to the owning vendor (admins unscoped).
     *
     * @since 5.0.15
     *
     * @param bool   $permission Incoming permission.
     * @param string $context    Request context.
     * @param int    $object_id  Order ID (0 for collection-level checks).
     *
     * @return bool
     */
    private function scope_order_permission( $permission, $context, $object_id ) {
        if ( current_user_can( 'manage_woocommerce' ) || ! dokan_is_user_seller( dokan_get_current_user_id() ) ) {
            return $permission;
        }

        if ( OwnershipGate::is_write_context( $context ) ) {
            return OwnershipGate::can_write( 'shop_order', $context, $object_id, $permission );
        }

        if ( $object_id > 0 ) {
            return absint( dokan_get_seller_id_by_order( $object_id ) ) === dokan_get_current_user_id()
                && OwnershipGate::has_read_capability( 'shop_order', 'item' );
        }

        // Collection level: vendors may list (rows are scoped by the order query), gated like
        // the dashboard's orders page — staff without the capability are denied at the door.
        if ( 'read' === $context ) {
            return OwnershipGate::has_read_capability( 'shop_order', 'list' );
        }

        return $permission;
    }

    /**
     * Scope an order query (Layer 2, legacy CPT or HPOS) to the current vendor's orders.
     *
     * @since 5.0.15
     *
     * @param array $query Query args passed to the order data store.
     *
     * @return array
     */
    public function scope_orders_query( $query ) {
        if ( ! is_array( $query ) || $this->resolving_order_ids || ! RequestContext::is_vendor_ability_context() ) {
            return $query;
        }

        $vendor_order_ids = $this->get_vendor_order_ids();

        if ( ! empty( $query['post__in'] ) ) {
            $existing          = array_map( 'absint', (array) $query['post__in'] );
            $query['post__in'] = array_values( array_intersect( $existing, $vendor_order_ids ) );

            // An empty intersection must yield no rows, not "all orders".
            if ( empty( $query['post__in'] ) ) {
                $query['post__in'] = [ 0 ];
            }
        } else {
            $query['post__in'] = $vendor_order_ids;
        }

        return $query;
    }

    /**
     * Scope a Layer 1 (REST proxy) order query to the current vendor's orders.
     *
     * @since 5.0.15
     *
     * @param array $args Query args for the orders REST controller.
     *
     * @return array
     */
    public function scope_rest_orders_query( $args ) {
        return $this->scope_orders_query( $args );
    }

    /**
     * Annotate a WooCommerce order-list ability with Dokan order relationships in place.
     *
     * Adds `parent_id`, `order_relation` and the owning `vendor` to each returned order without
     * touching the ability itself, so an MCP client can list parents and Suborders together yet
     * still total amounts without double-counting (a parent's total equals the sum of its
     * Suborders).
     *
     * @since 5.0.15
     *
     * @param array  $args Ability registration arguments.
     * @param string $name Ability name.
     *
     * @return array
     */
    public function extend_order_abilities( $args, $name ) {
        $name = (string) $name;

        if ( ! is_array( $args ) || 0 !== strpos( $name, 'woocommerce/order' ) ) {
            return $args;
        }

        // Works on every WordPress with the Abilities API; the 7.1 result filter repeats it.
        $args = AbilityArgs::wrap_permission(
            $args,
            function ( $result ) use ( $name ) {
                return $this->explain_vendor_denial( $this->limit_vendor_order_abilities( $this->honour_order_status_change_setting( $result, $name ), $name ), $name );
            }
        );

        if ( ! in_array( $name, self::ORDER_OUTPUT_ABILITIES, true ) ) {
            return $args;
        }

        $args = $this->inject_order_output_schema( $args );

        if ( AbilityArgs::has_execute_callback( $args ) ) {
            return AbilityArgs::wrap_execute(
                $args,
                function ( callable $original, $input ) {
                    return $this->enrich_order_result( call_user_func( $original, $input ) );
                }
            );
        }

        $this->unwrapped_abilities[] = $name;

        return $args;
    }

    /**
     * Annotate the result of an order ability that could not be wrapped. Hooked to
     * `wp_ability_execute_result` (WordPress 7.1).
     *
     * @since DOKAN_SINCE
     *
     * @param mixed  $result       Ability result.
     * @param string $ability_name Ability name.
     *
     * @return mixed
     */
    public function enrich_unwrapped_result( $result, $ability_name ) {
        return in_array( (string) $ability_name, $this->unwrapped_abilities, true ) ? $this->enrich_order_result( $result ) : $result;
    }

    /**
     * Add the Dokan order-relationship properties to an order-list output schema.
     *
     * @since 5.0.15
     *
     * @param array $args Ability registration arguments.
     *
     * @return array
     */
    private function inject_order_output_schema( array $args ): array {
        if ( ! isset( $args['output_schema']['properties'] ) || ! is_array( $args['output_schema']['properties'] ) ) {
            return $args;
        }

        $annotations = $this->order_annotation_schema();

        $props = &$args['output_schema']['properties'];

        // Collection of orders: Layer 2 returns `orders`, the Layer 1 REST proxy wraps rows in
        // `data`.
        foreach ( [ 'orders', 'data' ] as $collection ) {
            if ( isset( $props[ $collection ]['items']['properties'] ) && is_array( $props[ $collection ]['items']['properties'] ) ) {
                $props[ $collection ]['items']['properties'] = array_merge(
                    $props[ $collection ]['items']['properties'],
                    $annotations
                );
            }
        }

        // Single entity: Layer 2 wraps it in `order`, Layer 1 returns the order itself.
        if ( isset( $props['order']['properties'] ) && is_array( $props['order']['properties'] ) ) {
            $props['order']['properties'] = array_merge( $props['order']['properties'], $annotations );
        } elseif ( isset( $props['id'] ) ) {
            $props = array_merge( $props, $annotations );
        }

        unset( $props );

        return $args;
    }

    /**
     * The Dokan order-relationship properties added to an order output schema.
     *
     * @since 5.0.15
     *
     * @return array
     */
    private function order_annotation_schema(): array {
        return [
            'parent_id'      => [
                'type'        => 'integer',
                'description' => __( 'Store admins only: the parent order of a sub-order, 0 for a top-level order. Absent for a vendor, whose view ends at their own orders.', 'dokan-lite' ),
            ],
            'order_relation' => [
                'type'        => 'string',
                'enum'        => [ 'parent', 'sub_order', 'single' ],
                'description' => __( 'Dokan order relationship. "parent": a multi-vendor order whose total equals the combined total of its Suborders. "sub_order": one vendor\'s portion of a parent order. "single": a one-vendor order. To total order amounts without double-counting, sum only orders where order_relation is "parent" or "single" (marketplace gross), or only "sub_order" or "single" for a single vendor — never a parent together with its Suborders.', 'dokan-lite' ),
            ],
            'vendor'         => [
                'type'        => 'object',
                'description' => __( 'The vendor (store) the order belongs to. Empty for a multi-vendor parent order.', 'dokan-lite' ),
                'properties'  => [
                    'id'         => [ 'type' => 'integer' ],
                    'store_name' => [ 'type' => 'string' ],
                ],
            ],
            'earning'        => [
                'type'        => 'object',
                'description' => __( 'What the vendor earns on this order and what the marketplace keeps as commission. Present for store admins and the owning vendor; vendor staff need the sales-overview permission.', 'dokan-lite' ),
                'properties'  => [
                    'vendor_earning'   => [ 'type' => [ 'number', 'null' ] ],
                    'admin_commission' => [ 'type' => [ 'number', 'null' ] ],
                ],
            ],
        ];
    }

    /**
     * Enrich an order-list ability result with Dokan order relationships.
     *
     * @since 5.0.15
     *
     * @param mixed $result Ability result.
     *
     * @return mixed
     */
    private function enrich_order_result( $result ) {
        return is_array( $result ) ? $this->map_orders( $result, [ $this, 'add_relationship_to_order' ] ) : $result;
    }

    /**
     * Run a callback on every order in an ability result, wherever the result keeps them.
     *
     * A list is `orders` on the Layer 2 abilities and `data` on the Layer 1 REST proxy; a single
     * order is wrapped in `order` on Layer 2 and is the result itself on Layer 1.
     *
     * @since DOKAN_SINCE
     *
     * @param array    $result Ability result.
     * @param callable $shape  Receives one order payload and returns it.
     *
     * @return array
     */
    private function map_orders( array $result, callable $shape ): array {
        foreach ( [ 'orders', 'data' ] as $list ) {
            if ( isset( $result[ $list ] ) && is_array( $result[ $list ] ) ) {
                $result[ $list ] = array_map( $shape, $result[ $list ] );

                return $result;
            }
        }

        if ( isset( $result['order'] ) && is_array( $result['order'] ) ) {
            $result['order'] = call_user_func( $shape, $result['order'] );

            return $result;
        }

        return isset( $result['id'] ) ? call_user_func( $shape, $result ) : $result;
    }

    /**
     * Attach the Dokan relationship and owning vendor to a single order payload.
     *
     * @since 5.0.15
     *
     * @param mixed $order_data Order payload.
     *
     * @return mixed
     */
    public function add_relationship_to_order( $order_data ) {
        if ( ! is_array( $order_data ) || ! isset( $order_data['id'] ) ) {
            return $order_data;
        }

        $order = wc_get_order( (int) $order_data['id'] );
        if ( ! $order instanceof \WC_Order ) {
            return $order_data;
        }

        $parent_id     = (int) $order->get_parent_id();
        $has_sub_order = (bool) $order->get_meta( 'has_sub_order' );

        if ( $has_sub_order ) {
            $relation = 'parent';
        } elseif ( $parent_id > 0 ) {
            $relation = 'sub_order';
        } else {
            $relation = 'single';
        }

        // A parent multi-vendor order belongs to no single vendor; Suborders / single orders do.
        $vendor_id = 'parent' === $relation ? 0 : absint( dokan_get_seller_id_by_order( $order ) );

        // A vendor's view ends at their own order: the parent, and through it the siblings, are the
        // marketplace's, so a vendor gets no parent_id at all rather than a misleading 0.
        if ( current_user_can( 'manage_woocommerce' ) ) {
            $order_data['parent_id'] = $parent_id;
        } else {
            unset( $order_data['parent_id'] );
        }

        $order_data['order_relation'] = $relation;
        $order_data['vendor']         = VendorPayload::for_user( $vendor_id );

        // Money stays with the owner unless shared: a parent order has no single earning.
        if ( 'parent' !== $relation && $this->can_view_earning( $vendor_id ) ) {
            $order_data['earning'] = $this->earning_for( $order );
        }

        return $order_data;
    }

    /**
     * Whether the caller may see an order's earning split.
     *
     * @since DOKAN_SINCE
     *
     * @param int $vendor_id The owning vendor.
     *
     * @return bool
     */
    protected function can_view_earning( int $vendor_id ): bool {
        if ( current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        return $vendor_id > 0 && dokan_get_current_user_id() === $vendor_id && OwnershipGate::has_read_capability( 'shop_order', 'earning' );
    }

    /**
     * The earning split of a single-vendor order or Suborder.
     *
     * @since DOKAN_SINCE
     *
     * @param \WC_Order $order The order.
     *
     * @return array{vendor_earning:?float,admin_commission:?float}
     */
    protected function earning_for( \WC_Order $order ): array {
        $commission = dokan()->commission;
        $row        = $commission->get_earning_from_order_table( $order->get_id(), 'seller', true );

        // One row answers both sides; only legacy orders (saved admin fee, or no row) take the slow path.
        if ( is_array( $row ) && '' === (string) $order->get_meta( '_dokan_admin_fee', true ) ) {
            return [
                'vendor_earning'   => $row['net_amount'],
                'admin_commission' => $row['order_total'] - $row['net_amount'],
            ];
        }

        $vendor = $commission->get_earning_by_order( $order, 'seller' );
        $admin  = $commission->get_earning_by_order( $order, 'admin' );

        return [
            'vendor_earning'   => is_numeric( $vendor ) ? (float) $vendor : null,
            'admin_commission' => is_numeric( $admin ) ? (float) $admin : null,
        ];
    }

    /**
     * Resolve and cache the current vendor's order IDs.
     *
     * Returns `[ 0 ]` when the vendor has no orders so callers force an empty result set.
     *
     * @since 5.0.15
     *
     * @return int[]
     */
    private function get_vendor_order_ids(): array {
        if ( null !== $this->vendor_order_ids ) {
            return $this->vendor_order_ids;
        }

        $this->resolving_order_ids = true;

        $ids = dokan()->order->all(
            [
                'seller_id' => dokan_get_current_user_id(),
                'return'    => 'ids',
                'limit'     => -1,
            ]
        );

        $this->resolving_order_ids = false;

        $ids = is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : [];

        $this->vendor_order_ids = empty( $ids ) ? [ 0 ] : $ids;

        return $this->vendor_order_ids;
    }
}

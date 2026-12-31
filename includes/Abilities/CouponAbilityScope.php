<?php

namespace WeDevs\Dokan\Abilities;

use WeDevs\Dokan\Abilities\Support\AbilityArgs;
use WeDevs\Dokan\Abilities\Support\OwnershipGate;
use WeDevs\Dokan\Abilities\Support\RequestContext;
use WeDevs\Dokan\Abilities\Support\VendorPayload;
use WeDevs\Dokan\Contracts\Hookable;

defined( 'ABSPATH' ) || exit;

/**
 * Vendor-scopes the WooCommerce coupon abilities (WooCommerce 11.4 and later).
 *
 * `woocommerce/coupons-query`, `coupon-create` and `coupon-update` act on the whole store and check
 * WooCommerce's own coupon capabilities, which a Vendor never holds. Here a Vendor or Vendor Staff
 * lists, creates and edits only their own store's coupons, with the Dokan coupon capabilities the
 * dashboard checks, and coupon output carries the owning vendor.
 *
 * Dokan Lite has no vendor coupon feature of its own, so the vendor path stays closed until the plugin
 * that provides it (Dokan Pro) opens it through `dokan_ability_vendor_coupons_enabled`; until then
 * WooCommerce's own answer stands and refuses vendors, as before. Store Admins are never scoped.
 *
 * @since DOKAN_SINCE
 */
class CouponAbilityScope implements Hookable {

    /**
     * WooCommerce coupon-list ability names that gain an optional `vendor_id` filter.
     *
     * @var string[]
     */
    private const COUPON_FILTER_ABILITIES = [ 'woocommerce/coupons-query' ];

    /**
     * WooCommerce coupon abilities whose output is enriched with the owning vendor.
     *
     * @var string[]
     */
    private const COUPON_OUTPUT_ABILITIES = [
        'woocommerce/coupons-query',
        'woocommerce/coupon-create',
        'woocommerce/coupon-update',
    ];

    /**
     * The WooCommerce coupon abilities a Vendor may run; one added later stays with the Store Admin until it is named here.
     *
     * @var string[]
     */
    private const VENDOR_COUPON_ABILITIES = [
        'woocommerce/coupons-query',
        'woocommerce/coupon-create',
        'woocommerce/coupon-update',
    ];

    /**
     * Vendor the coupon list in progress is limited to; 0 for no limit.
     *
     * @var int
     */
    private int $forced_query_author = 0;

    /**
     * Whether the coupon list was registered without a callback to wrap, so its rows cannot be limited to a vendor.
     *
     * @var bool
     */
    private bool $list_unscoped = false;

    /**
     * Coupon abilities registered without an execute callback: WooCommerce builds its write
     * abilities from their own class and attaches the callback after registration, so their output
     * is enriched on WordPress 7.1's result filter instead of a wrapped callback.
     *
     * @var string[]
     */
    private array $unwrapped_abilities = [];

    /**
     * Register hooks.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_hooks(): void {
        RequestContext::register_detection_hooks();

        // Per-object permission: a coupon is private to the vendor who owns it.
        add_filter( 'woocommerce_rest_check_permissions', [ $this, 'scope_coupon_permissions' ], 99, 4 );

        // The coupon list is a plain WP_Query; limit it to the vendor while coupons-query runs.
        add_action( 'pre_get_posts', [ $this, 'scope_coupons_query' ] );

        add_filter( 'wp_register_ability_args', [ $this, 'extend_coupon_abilities' ], AbilityArgs::SCOPE_PRIORITY, 2 );

        // WordPress 7.1 also filters the permission result: the same rule and explanation, a second time.
        add_filter( 'wp_ability_permission_result', [ $this, 'limit_vendor_coupon_abilities' ], AbilityArgs::RULE_RESULT_PRIORITY, 2 );
        add_filter( 'wp_ability_permission_result', [ $this, 'explain_vendor_denial' ], AbilityArgs::EXPLAIN_RESULT_PRIORITY, 2 );
        add_filter( 'wp_ability_execute_result', [ $this, 'enrich_unwrapped_result' ], 10, 2 );

        // A coupon Vendor Staff creates belongs to the store; early, so later listeners read the store as its owner.
        add_action( 'woocommerce_new_coupon', [ $this, 'assign_vendor_as_coupon_author' ], 5 );
    }

    /**
     * Whether vendors may manage their own coupons through the abilities.
     *
     * @since DOKAN_SINCE
     *
     * @return bool
     */
    public static function vendor_coupons_enabled(): bool {
        /**
         * Filters whether vendors may manage their own coupons through the WooCommerce coupon abilities.
         *
         * Off in Dokan Lite, which has no vendor coupon feature; the plugin that provides one turns it on.
         *
         * @since DOKAN_SINCE
         *
         * @param bool $enabled Whether the vendor coupon rules apply.
         */
        return (bool) apply_filters( 'dokan_ability_vendor_coupons_enabled', false );
    }

    /**
     * Keep coupons private to the owning vendor on per-object WooCommerce REST permission checks.
     *
     * Governs `wc_rest_check_post_permissions()` for coupons inside a Vendor's Ability Context.
     * Writes go through {@see OwnershipGate}; a read is granted for the vendor's own coupon, or at
     * the collection level, with the capability behind the dashboard's coupon menu (ADR-0007).
     *
     * @since DOKAN_SINCE
     *
     * @param bool   $permission Whether the action is currently permitted.
     * @param string $context    Request context: read, create, edit, delete, batch.
     * @param int    $object_id  Target object ID (0 for collection-level checks).
     * @param string $post_type  Post type being checked.
     *
     * @return bool
     */
    public function scope_coupon_permissions( $permission, $context, $object_id, $post_type ) {
        if ( 'shop_coupon' !== $post_type || ! RequestContext::is_vendor_ability_context() || ! self::vendor_coupons_enabled() ) {
            return $permission;
        }

        $object_id = absint( $object_id );

        if ( OwnershipGate::is_write_context( $context ) ) {
            return OwnershipGate::can_write( 'shop_coupon', $context, $object_id, (bool) $permission );
        }

        if ( 'read' !== $context ) {
            return $permission;
        }

        if ( $object_id > 0 ) {
            return OwnershipGate::owner_of( 'shop_coupon', $object_id ) === dokan_get_current_user_id()
                && OwnershipGate::has_read_capability( 'shop_coupon', 'item' );
        }

        // Collection level: rows are scoped by the query, gated like the dashboard's coupon menu.
        return ! $this->list_unscoped && OwnershipGate::has_read_capability( 'shop_coupon', 'list' );
    }

    /**
     * Limit a coupon query to the vendor the list in progress belongs to.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_Query $query Query about to run.
     *
     * @return void
     */
    public function scope_coupons_query( $query ): void {
        if ( $this->forced_query_author <= 0 || ! $query instanceof \WP_Query || 'shop_coupon' !== $query->get( 'post_type' ) ) {
            return;
        }

        $query->set( 'author', $this->forced_query_author );
    }

    /**
     * Extend WooCommerce's own coupon abilities: a vendor filter on the list, the owning vendor on
     * the output, and a refusal a vendor can act on.
     *
     * @since DOKAN_SINCE
     *
     * @param array  $args Ability registration arguments.
     * @param string $name Ability name.
     *
     * @return array
     */
    public function extend_coupon_abilities( $args, $name ) {
        $name = (string) $name;

        if ( ! is_array( $args ) || 0 !== strpos( $name, 'woocommerce/coupon' ) ) {
            return $args;
        }

        // Works on every WordPress with the Abilities API; the 7.1 result filter repeats it.
        $args = AbilityArgs::wrap_permission(
            $args,
            function ( $result ) use ( $name ) {
                return $this->explain_vendor_denial( $this->limit_vendor_coupon_abilities( $result, $name ), $name );
            }
        );

        $is_filter  = in_array( $name, self::COUPON_FILTER_ABILITIES, true );
        $has_output = in_array( $name, self::COUPON_OUTPUT_ABILITIES, true );

        if ( ! $is_filter && ! $has_output ) {
            return $args;
        }

        $args = $is_filter ? $this->inject_vendor_filter_schema( $args ) : $args;
        $args = $has_output ? $this->inject_vendor_output_schema( $args ) : $args;

        if ( AbilityArgs::has_execute_callback( $args ) ) {
            return AbilityArgs::wrap_execute(
                $args,
                function ( callable $original, $input ) use ( $is_filter ) {
                    return $this->run_coupon_ability( $original, (array) $input, $is_filter );
                }
            );
        }

        // Nothing to wrap: the 7.1 result filter enriches the output.
        if ( $has_output ) {
            $this->unwrapped_abilities[] = $name;
        }

        // A list that cannot be limited to the vendor's store is not opened to vendors.
        $this->list_unscoped = $this->list_unscoped || $is_filter;

        return $args;
    }

    /**
     * Keep every coupon ability but the named ones with the Store Admin.
     *
     * The ownership gate alone would admit a coupon ability WooCommerce adds later, before the
     * vendor coupon rules cover it.
     *
     * @since DOKAN_SINCE
     *
     * @param bool|\WP_Error $result       The permission decided so far.
     * @param string         $ability_name The ability being checked.
     *
     * @return bool|\WP_Error
     */
    public function limit_vendor_coupon_abilities( $result, $ability_name ) {
        $ability_name = (string) $ability_name;

        if ( is_wp_error( $result ) || 0 !== strpos( $ability_name, 'woocommerce/coupon' ) || in_array( $ability_name, self::VENDOR_COUPON_ABILITIES, true ) ) {
            return $result;
        }

        if ( current_user_can( 'manage_woocommerce' ) || ! dokan_is_user_seller( dokan_get_current_user_id() ) ) {
            return $result;
        }

        return new \WP_Error( 'dokan_coupon_ability_store_admin_only', __( 'Only the Store Admin can use this coupon tool.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Enrich the result of a coupon ability that could not be wrapped. Hooked to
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
        return in_array( (string) $ability_name, $this->unwrapped_abilities, true ) ? $this->enrich_coupon_result( $result ) : $result;
    }

    /**
     * Turn a bare refusal of a coupon ability into one that says what a vendor can do about it.
     *
     * @since DOKAN_SINCE
     *
     * @param bool|\WP_Error $result       The permission decided so far.
     * @param string         $ability_name The ability being checked.
     *
     * @return bool|\WP_Error
     */
    public function explain_vendor_denial( $result, $ability_name ) {
        if ( ! OwnershipGate::is_bare_vendor_refusal( $result, (string) $ability_name, 'woocommerce/coupon' ) ) {
            return $result;
        }

        if ( ! self::vendor_coupons_enabled() ) {
            return new \WP_Error( 'dokan_vendor_coupons_unavailable', __( 'Coupons are not available to vendors on this marketplace.', 'dokan-lite' ), [ 'status' => 403 ] );
        }

        return new \WP_Error( 'dokan_coupon_not_in_store', __( 'This coupon is not your store\'s, or your account may not manage coupons.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Author a coupon created by Vendor Staff to their vendor, as the dashboard does.
     *
     * @since DOKAN_SINCE
     *
     * @param int $coupon_id Newly created coupon ID.
     *
     * @return void
     */
    public function assign_vendor_as_coupon_author( $coupon_id ): void {
        if ( ! RequestContext::is_vendor_ability_context() ) {
            return;
        }

        $vendor_id = dokan_get_current_user_id();

        if ( (int) get_post_field( 'post_author', $coupon_id ) === $vendor_id ) {
            return;
        }

        wp_update_post(
            [
                'ID'          => $coupon_id,
                'post_author' => $vendor_id,
            ]
        );
    }

    /**
     * Attach the owning vendor to a single coupon payload.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $coupon Coupon payload.
     *
     * @return mixed
     */
    public function add_vendor_to_coupon( $coupon ) {
        if ( is_array( $coupon ) && isset( $coupon['id'] ) ) {
            $coupon['vendor'] = VendorPayload::for_user( OwnershipGate::owner_of( 'shop_coupon', (int) $coupon['id'] ) );
        }

        return $coupon;
    }

    /**
     * Run a wrapped coupon ability: scope the list to a vendor, enrich the output.
     *
     * @since DOKAN_SINCE
     *
     * @param callable $original  Original ability execute callback.
     * @param array    $input     Ability input.
     * @param bool     $is_filter Whether this is the coupon list.
     *
     * @return mixed
     */
    private function run_coupon_ability( callable $original, array $input, bool $is_filter ) {
        if ( $is_filter ) {
            $this->forced_query_author = $this->query_vendor( $input );

            // WooCommerce rejects fields it does not know; the vendor is applied to the query instead.
            unset( $input['vendor_id'] );
        }

        try {
            $result = call_user_func( $original, $input );
        } finally {
            $this->forced_query_author = 0;
        }

        return $this->enrich_coupon_result( $result );
    }

    /**
     * The vendor a coupon list is limited to: a Vendor always gets their own store; a Store Admin
     * gets the store they asked for, or every store.
     *
     * @since DOKAN_SINCE
     *
     * @param array $input Ability input.
     *
     * @return int Vendor user ID, or 0 for no limit.
     */
    private function query_vendor( array $input ): int {
        if ( RequestContext::is_vendor_ability_context() ) {
            return dokan_get_current_user_id();
        }

        return current_user_can( 'manage_woocommerce' ) && ! empty( $input['vendor_id'] ) ? absint( $input['vendor_id'] ) : 0;
    }

    /**
     * Add the optional `vendor_id` filter property to the coupon list input schema.
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Ability registration arguments.
     *
     * @return array
     */
    private function inject_vendor_filter_schema( array $args ): array {
        if ( ! isset( $args['input_schema']['properties'] ) || ! is_array( $args['input_schema']['properties'] ) ) {
            return $args;
        }

        $args['input_schema']['properties']['vendor_id'] = [
            'type'        => 'integer',
            'minimum'     => 1,
            'description' => __( 'Limit the list to one vendor (store). A vendor always gets their own store\'s coupons, whatever is passed here.', 'dokan-lite' ),
        ];

        return $args;
    }

    /**
     * Declare the owning vendor on the coupon output schemas, so output validation accepts it.
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Ability registration arguments.
     *
     * @return array
     */
    private function inject_vendor_output_schema( array $args ): array {
        if ( ! isset( $args['output_schema']['properties'] ) || ! is_array( $args['output_schema']['properties'] ) ) {
            return $args;
        }

        $vendor_schema = [
            'type'        => 'object',
            'description' => __( 'The vendor (store) the coupon belongs to; the marketplace itself for a coupon the Store Admin created.', 'dokan-lite' ),
            'properties'  => [
                'id'         => [ 'type' => 'integer' ],
                'store_name' => [ 'type' => 'string' ],
            ],
        ];

        $props = &$args['output_schema']['properties'];

        if ( isset( $props['coupons']['items']['properties'] ) && is_array( $props['coupons']['items']['properties'] ) ) {
            $props['coupons']['items']['properties']['vendor'] = $vendor_schema;
        }

        if ( isset( $props['coupon']['properties'] ) && is_array( $props['coupon']['properties'] ) ) {
            $props['coupon']['properties']['vendor'] = $vendor_schema;
        }

        unset( $props );

        return $args;
    }

    /**
     * Enrich a coupon ability result with the owning vendor.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $result Ability result.
     *
     * @return mixed
     */
    private function enrich_coupon_result( $result ) {
        if ( ! is_array( $result ) ) {
            return $result;
        }

        if ( isset( $result['coupons'] ) && is_array( $result['coupons'] ) ) {
            $result['coupons'] = array_map( [ $this, 'add_vendor_to_coupon' ], $result['coupons'] );

            return $result;
        }

        if ( isset( $result['coupon'] ) && is_array( $result['coupon'] ) ) {
            $result['coupon'] = $this->add_vendor_to_coupon( $result['coupon'] );
        }

        return $result;
    }
}

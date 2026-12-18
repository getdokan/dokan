<?php

namespace WeDevs\Dokan\Abilities;

use WeDevs\Dokan\Abilities\Support\AbilityArgs;
use WeDevs\Dokan\Abilities\Support\OwnershipGate;
use WeDevs\Dokan\Abilities\Support\RequestContext;
use WeDevs\Dokan\Abilities\Support\VendorPayload;
use WeDevs\Dokan\Contracts\Hookable;

defined( 'ABSPATH' ) || exit;

/**
 * Vendor-scopes WooCommerce product abilities for multivendor sites.
 *
 * WooCommerce 10.9.0 registers product abilities in two layers, both of which run as the
 * authenticated user and act on the whole store:
 *
 *  - Layer 1 (deprecated REST proxy): `woocommerce/products-*` re-dispatch standard WC REST
 *    requests via `rest_do_request()`.
 *  - Layer 2 (domain abilities): `woocommerce/products-query`, `product-create|update|delete`
 *    call WC CRUD directly.
 *
 * Rather than re-implementing any ability, this class makes BOTH layers vendor-safe through
 * cross-cutting, public seams:
 *
 *  - Per-object permission: `woocommerce_rest_check_permissions` enforces the public / private
 *    boundary — published products are public, unpublished ones are owner / admin only.
 *  - List scoping: the WC product data-store and REST query filters apply the optional `vendor_id`
 *    filter and a published-only guard.
 *  - In-place extension: the product-create abilities gain a `vendor_id` selector, and product
 *    output is enriched with the owning vendor.
 *
 * Everything is gated to (Ability Context && vendor) so normal storefront / admin / REST traffic
 * is untouched, and store admins (manage_woocommerce) stay unscoped.
 *
 * @since 5.0.15
 */
class ProductAbilityScope implements Hookable {

    /**
     * Vendor a product currently being created should be authored to.
     *
     * Set while a product-create ability runs so the `woocommerce_new_product` handler authors
     * the new product to the resolved vendor. `0` means "do not force" (use default behavior).
     *
     * @var int
     */
    private int $forced_product_author = 0;

    /**
     * Author (vendor) to constrain the in-progress product query to. `0` means no constraint.
     *
     * @var int
     */
    private int $forced_query_author = 0;

    /**
     * Whether the in-progress product query must be limited to published products.
     *
     * @var bool
     */
    private bool $force_published_only = false;

    /**
     * Product abilities registered without an execute callback, by name: WooCommerce 11.3's
     * product-create and product-update attach theirs after registration, so their vendor
     * handling rides on WordPress 7.1's input and result filters instead of a wrapped callback.
     *
     * @var array<string, array{create:bool,output:bool}>
     */
    private array $unwrapped_abilities = [];

    /**
     * The product the save in progress holds for review, by object id; 0 when none.
     *
     * @var int
     */
    private int $held_product = 0;

    /**
     * WooCommerce product-create ability names this class extends in place.
     *
     * @var string[]
     */
    private const PRODUCT_CREATE_ABILITIES = [ 'woocommerce/products-create', 'woocommerce/product-create' ];

    /**
     * WooCommerce product-delete ability names whose `force` flag is withheld below Store Admin.
     *
     * @var string[]
     */
    private const PRODUCT_DELETE_ABILITIES = [ 'woocommerce/product-delete', 'woocommerce/products-delete' ];

    /**
     * Name prefix of WooCommerce's product review abilities (11.4), which stay with the Store
     * Admin: WooCommerce checks a review marketplace-wide, not by the store whose product it is on.
     *
     * @var string
     */
    private const REVIEW_ABILITY_PREFIX = 'woocommerce/product-review';

    /**
     * WooCommerce product-list ability names that gain an optional `vendor_id` filter.
     *
     * Both layers are named: `/woocommerce/mcp` exposes only the Layer 1 (REST proxy) abilities,
     * while Layer 2 is reached through the abilities REST API and third-party MCP servers. Naming
     * one layer only would leave the filter inert on whichever surface a client happens to use.
     *
     * @var string[]
     */
    private const PRODUCT_FILTER_ABILITIES = [
        'woocommerce/products-query', // Layer 2.
        'woocommerce/products-list',  // Layer 1.
    ];

    /**
     * WooCommerce product abilities whose output is enriched with the owning vendor.
     *
     * @var string[]
     */
    private const PRODUCT_OUTPUT_ABILITIES = [
        // Layer 2.
        'woocommerce/products-query',
        'woocommerce/product-create',
        'woocommerce/product-update',
        // Layer 1.
        'woocommerce/products-list',
        'woocommerce/products-get',
        'woocommerce/products-create',
        'woocommerce/products-update',
    ];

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

        // Per-object permission: published products are public; unpublished products are
        // restricted to their owner (and store admins).
        add_filter( 'woocommerce_rest_check_permissions', [ $this, 'scope_product_permissions' ], 99, 4 );

        // Product list scoping: applies the optional vendor_id filter and the published-only guard.
        add_filter( 'woocommerce_product_data_store_cpt_get_products_query', [ $this, 'scope_products_query' ], 99 );
        add_filter( 'woocommerce_rest_product_object_query', [ $this, 'scope_rest_products_query' ], 99 );

        // Extend WooCommerce's own product abilities in place: vendor selector on create, the
        // owning vendor on product output, and a refusal a vendor can act on.
        add_filter( 'wp_register_ability_args', [ $this, 'extend_product_abilities' ], AbilityArgs::SCOPE_PRIORITY, 2 );

        // WordPress 7.1 also filters the permission result: the same decisions, a second time.
        add_filter( 'wp_ability_permission_result', [ $this, 'keep_product_reviews_to_store_admin' ], AbilityArgs::RULE_RESULT_PRIORITY, 2 );
        add_filter( 'wp_ability_permission_result', [ $this, 'explain_vendor_denial' ], AbilityArgs::EXPLAIN_RESULT_PRIORITY, 2 );

        // The abilities that cannot be wrapped (see $unwrapped_abilities) are handled on WordPress
        // 7.1's input and result filters.
        add_filter( 'wp_ability_normalize_input', [ $this, 'normalize_unwrapped_input' ], 10, 2 );
        add_filter( 'wp_ability_normalize_input', [ $this, 'send_vendor_delete_to_trash' ], 10, 2 );
        add_filter( 'wp_ability_execute_result', [ $this, 'enrich_unwrapped_result' ], 10, 2 );
        add_action( 'wp_after_execute_ability', [ $this, 'release_forced_author' ] );

        // Ensure ability-created products are authored to the vendor (matters for vendor staff).
        add_action( 'woocommerce_new_product', [ $this, 'assign_vendor_as_product_author' ], 99 );

        // A vendor without direct publishing gets the marketplace's review, whichever ability saves the product.
        add_action( 'woocommerce_before_product_object_save', [ $this, 'hold_for_review' ] );
        add_action( 'woocommerce_after_product_object_save', [ $this, 'announce_held_product' ] );
    }

    /**
     * Enforce the public / private boundary on per-object WooCommerce product permission checks.
     *
     * Governs `wc_rest_check_post_permissions()` for products. Published products are public (any
     * caller may read one by ID); unpublished products are readable only by their owner or a store
     * admin. A Vendor or Vendor Staff may list products with the dashboard's product-list capability.
     *
     * Writes go through {@see OwnershipGate}. Native capabilities happen to deny cross-vendor
     * product writes today, but the equivalent order check does not — so ownership is asserted
     * rather than delegated, and the gate additionally grants vendor staff the writes their
     * `dokan_*` capabilities allow but `edit_others_products` refuses. See ADR-0006 and ADR-0007.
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
    public function scope_product_permissions( $permission, $context, $object_id, $post_type ) {
        if ( 'product' !== $post_type || ! RequestContext::is_ability_context() ) {
            return $permission;
        }

        return $this->scope_product_permission( $permission, $context, absint( $object_id ) );
    }

    /**
     * Permission for one product or the product list: a published product is readable by any
     * signed-in caller; otherwise owner or admin only.
     *
     * @since 5.0.15
     * @since 5.3.4 An anonymous caller keeps WooCommerce's own answer.
     * @since DOKAN_SINCE A Vendor or Vendor Staff may list products with the dashboard's product-list capability.
     *
     * @param bool   $permission Incoming permission.
     * @param string $context    Request context.
     * @param int    $object_id  Product ID (0 for collection-level checks).
     *
     * @return bool
     */
    private function scope_product_permission( $permission, $context, $object_id ) {
        if ( OwnershipGate::is_write_context( $context ) ) {
            return OwnershipGate::can_write( 'product', $context, $object_id, $permission );
        }

        if ( 'read' !== $context ) {
            return $permission;
        }

        // Staff lack WooCommerce's read_private_products, so the dashboard's product-list capability opens the list; the query scope limits its rows (ADR-0007).
        if ( $object_id <= 0 ) {
            return $permission || ( dokan_is_user_seller( dokan_get_current_user_id() ) && OwnershipGate::has_read_capability( 'product', 'list' ) );
        }

        // Every MCP transport authenticates before a tool runs, so an anonymous caller is never granted here.
        if ( ! is_user_logged_in() ) {
            return $permission;
        }

        if ( current_user_can( 'manage_woocommerce' ) || 'publish' === get_post_status( $object_id ) ) {
            return true;
        }

        // Unpublished: own scope plus the capability behind the dashboard's product list —
        // the only surface where unpublished products show (ADR-0007 applies to reads too).
        return dokan_is_product_author( $object_id ) && OwnershipGate::has_read_capability( 'product', 'item' );
    }

    /**
     * Apply the active product-query scope (vendor_id filter + published-only guard).
     *
     * Both the data-store and REST product query filters route through here. The scope is only
     * set while a `products-query` ability runs, so other product queries are untouched.
     *
     * @since 5.0.15
     *
     * @param mixed $query Query args.
     *
     * @return mixed
     */
    private function apply_product_query_scope( $query ) {
        if ( ! is_array( $query ) ) {
            return $query;
        }

        if ( $this->forced_query_author > 0 ) {
            $query['author'] = $this->forced_query_author;
        }

        if ( $this->force_published_only ) {
            $query['post_status'] = 'publish';
        }

        return $query;
    }

    /**
     * Scope a Layer 2 (CRUD) product query.
     *
     * @since 5.0.15
     *
     * @param array $query WP_Query args built by the product data store.
     *
     * @return array
     */
    public function scope_products_query( $query ) {
        return $this->apply_product_query_scope( $query );
    }

    /**
     * Scope a Layer 1 (REST proxy) product query.
     *
     * @since 5.0.15
     *
     * @param array $args WP_Query args for the products REST controller.
     *
     * @return array
     */
    public function scope_rest_products_query( $args ) {
        return $this->apply_product_query_scope( $args );
    }

    /**
     * Author an ability-created product to the resolved vendor.
     *
     * WooCommerce authors new products to `get_current_user_id()`, which is correct for a
     * vendor but not for vendor staff (who act on behalf of their parent vendor) or for an
     * admin who selected a specific vendor. A forced author (set while a product-create ability
     * runs) takes precedence; otherwise vendor/staff get their own store. Only writes when the
     * author differs, so the common case is a no-op.
     *
     * @since 5.0.15
     *
     * @param int $product_id Newly created product ID.
     *
     * @return void
     */
    public function assign_vendor_as_product_author( $product_id ) {
        if ( $this->forced_product_author > 0 ) {
            $vendor_id = $this->forced_product_author;
        } elseif ( RequestContext::is_vendor_ability_context() ) {
            $vendor_id = dokan_get_current_user_id();
        } else {
            return;
        }

        if ( (int) get_post_field( 'post_author', $product_id ) === $vendor_id ) {
            return;
        }

        wp_update_post(
            [
                'ID'          => $product_id,
                'post_author' => $vendor_id,
            ]
        );
    }

    /**
     * Keep a Vendor's product from going live unreviewed.
     *
     * Inside an Ability Context, a product a Vendor or Vendor Staff creates, or moves to a live
     * status, takes the marketplace's new-product status unless the Vendor publishes directly.
     * A product that is already live stays live when it is edited, as on a REST edit that names
     * no status. A Store Admin is left alone.
     *
     * @since DOKAN_SINCE
     *
     * @param \WC_Data $product Product about to be saved.
     *
     * @return void
     */
    public function hold_for_review( $product ): void {
        if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || ! RequestContext::is_vendor_ability_context() ) {
            return;
        }

        // WooCommerce publishes a product that names no status.
        $status       = $product->get_status() ? $product->get_status() : 'publish';
        $goes_live    = in_array( $status, [ 'publish', 'future' ], true );
        $status_moved = 0 === $product->get_id() || array_key_exists( 'status', $product->get_changes() );

        if ( ! $goes_live || ! $status_moved ) {
            return;
        }

        // A disabled vendor always gets pending, as on the REST API.
        $vendor_id = dokan_get_current_user_id();
        $allowed   = dokan_is_seller_enabled( $vendor_id ) ? dokan_get_default_product_status( $vendor_id ) : 'pending';

        if ( 'publish' === $allowed ) {
            return;
        }

        $product->set_status( $allowed );

        // The pending-review email sends while this flag is "no", and once per product, as from the dashboard.
        if ( ! $product->get_meta( '_dokan_new_product_email_sent' ) ) {
            $product->update_meta_data( '_dokan_new_product_email_sent', 'no' );
        }

        $this->held_product = spl_object_id( $product );
    }

    /**
     * Tell the Store Admin a product is waiting for review, once it is stored.
     *
     * The dashboard and the REST API announce it through `dokan_new_product_added`, which carries
     * their form data; an ability has none, so the email is triggered by itself.
     *
     * @since DOKAN_SINCE
     *
     * @param \WC_Data $product Product that was just saved.
     *
     * @return void
     */
    public function announce_held_product( $product ): void {
        if ( ! $product instanceof \WC_Product || spl_object_id( $product ) !== $this->held_product ) {
            return;
        }

        // Cleared first: the email saves the product again.
        $this->held_product = 0;

        $emails = WC()->mailer()->get_emails();

        if ( isset( $emails['Dokan_Email_New_Product_Pending'] ) ) {
            $emails['Dokan_Email_New_Product_Pending']->trigger( $product->get_id() );
        }
    }

    /**
     * Extend WooCommerce's own product abilities with a vendor selector, filter and output.
     *
     * Adds an optional `vendor_id` to the input schema and wraps the execute callback so the
     * created product is authored to the chosen vendor, the list query honors the vendor filter,
     * and the output carries the owning vendor. The ability id and registration are left intact,
     * so other consumers keep working; only behavior is augmented.
     *
     * @since 5.0.15
     *
     * @param array  $args Ability registration arguments.
     * @param string $name Ability name.
     *
     * @return array
     */
    public function extend_product_abilities( $args, $name ) {
        $name       = (string) $name;
        $is_delete  = in_array( $name, self::PRODUCT_DELETE_ABILITIES, true );
        $is_create  = in_array( $name, self::PRODUCT_CREATE_ABILITIES, true );
        $is_filter  = in_array( $name, self::PRODUCT_FILTER_ABILITIES, true );
        $has_output = in_array( $name, self::PRODUCT_OUTPUT_ABILITIES, true );
        $is_review  = 0 === strpos( $name, self::REVIEW_ABILITY_PREFIX );

        if ( ! is_array( $args ) || ! ( $is_delete || $is_create || $is_filter || $has_output || $is_review ) ) {
            return $args;
        }

        // Works on every WordPress with the Abilities API; the 7.1 result filter repeats it.
        $args = AbilityArgs::wrap_permission(
            $args,
            function ( $result ) use ( $name ) {
                return $this->explain_vendor_denial( $this->keep_product_reviews_to_store_admin( $result, $name ), $name );
            }
        );

        if ( $is_review ) {
            return $args;
        }

        if ( $is_delete ) {
            return $this->restrict_delete_to_trash( $args );
        }

        $args = $is_create ? $this->inject_vendor_id_schema( $args ) : $args;
        $args = $is_filter ? $this->inject_vendor_filter_schema( $args ) : $args;
        $args = $has_output ? $this->inject_vendor_output_schema( $args ) : $args;

        if ( AbilityArgs::has_execute_callback( $args ) ) {
            return AbilityArgs::wrap_execute(
                $args,
                function ( callable $original, $input ) use ( $is_create, $is_filter, $has_output ) {
                    return $this->run_product_ability( $original, (array) $input, $is_create, $is_filter, $has_output );
                }
            );
        }

        // Nothing to wrap: the 7.1 input and result filters take over. A list filter cannot be applied that way.
        if ( $is_filter ) {
            $args = $this->keep_unscoped_list_to_store_admin( $args );
        }

        if ( $is_create || $has_output ) {
            $this->unwrapped_abilities[ $name ] = [
                'create' => $is_create,
                'output' => $has_output,
            ];
        }

        return $args;
    }

    /**
     * Resolve the vendor for a product-create ability that could not be wrapped, and keep
     * `vendor_id` away from WooCommerce, which rejects fields it does not know.
     *
     * Hooked to `wp_ability_normalize_input` (WordPress 7.1), which runs before validation and
     * the permission check; a `WP_Error` returned here halts the ability.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed  $input        Ability input.
     * @param string $ability_name Ability name.
     *
     * @return mixed
     */
    public function normalize_unwrapped_input( $input, $ability_name ) {
        $name = (string) $ability_name;

        if ( ! isset( $this->unwrapped_abilities[ $name ] ) || ! is_array( $input ) ) {
            return $input;
        }

        if ( ! $this->unwrapped_abilities[ $name ]['create'] ) {
            return $input;
        }

        $vendor_id = $this->resolve_create_vendor( $input );

        if ( is_wp_error( $vendor_id ) ) {
            return $vendor_id;
        }

        $this->forced_product_author = $vendor_id;
        unset( $input['vendor_id'] );

        return $input;
    }

    /**
     * Enrich the result of a product ability that could not be wrapped.
     *
     * Hooked to `wp_ability_execute_result` (WordPress 7.1), which fires for an error result too,
     * so the forced author is released either way.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed  $result       Ability result.
     * @param string $ability_name Ability name.
     *
     * @return mixed
     */
    public function enrich_unwrapped_result( $result, $ability_name ) {
        $name = (string) $ability_name;

        if ( ! isset( $this->unwrapped_abilities[ $name ] ) ) {
            return $result;
        }

        $this->forced_product_author = 0;

        return $this->unwrapped_abilities[ $name ]['output'] ? $this->enrich_product_result( $result ) : $result;
    }

    /**
     * Release the forced author once an ability has run. Hooked to `wp_after_execute_ability`.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function release_forced_author(): void {
        $this->forced_product_author = 0;
    }

    /**
     * Turn a bare refusal of a product ability into one that says what a vendor can do about it.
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
        if ( ! OwnershipGate::is_bare_vendor_refusal( $result, (string) $ability_name, 'woocommerce/product' ) ) {
            return $result;
        }

        return new \WP_Error( 'dokan_product_not_in_store', __( 'This product is not in your store, or your account may not manage products.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Keep product deletion below Store Admin to the trash.
     *
     * A permanent delete takes a listing's order history and reviews with it. The dashboard lets
     * a vendor do that with a click they can see; an assistant acting on a sentence should not, so
     * the MCP exposure review asked for trash only. Store admins keep `force`.
     *
     * WooCommerce 11.4 registers the ability without a callback to wrap: there `force` is reset on
     * WordPress 7.1's input filter ({@see send_vendor_delete_to_trash()}), and before WordPress 7.1,
     * which has no such filter, a permanent delete is refused.
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Ability registration arguments.
     *
     * @return array
     */
    protected function restrict_delete_to_trash( array $args ): array {
        if ( ! AbilityArgs::has_execute_callback( $args ) ) {
            return AbilityArgs::wrap_permission(
                $args,
                function ( $result, $input ) {
                    if ( true !== $result || $this->resets_delete_input() || empty( ( (array) $input )['force'] ) || current_user_can( 'manage_woocommerce' ) ) {
                        return $result;
                    }

                    return new \WP_Error( 'dokan_product_delete_trash_only', __( 'A vendor can only move a product to the trash. Send the request again without force.', 'dokan-lite' ), [ 'status' => 403 ] );
                }
            );
        }

        return AbilityArgs::wrap_execute(
            $args,
            static function ( callable $original, $input ) {
                $input = (array) $input;

                if ( RequestContext::is_ability_context() && ! current_user_can( 'manage_woocommerce' ) ) {
                    $input['force'] = false;
                }

                return call_user_func( $original, $input );
            }
        );
    }

    /**
     * Refuse a product list that could not be wrapped to a Vendor or Vendor Staff.
     *
     * The vendor filter and the published-only guard are set by the wrapped execute callback
     * ({@see prepare_product_query_scope()}). With no callback to wrap, neither can be applied,
     * so the list stays with the Store Admin. A caller who is no vendor keeps WooCommerce's answer.
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Ability registration arguments.
     *
     * @return array
     */
    protected function keep_unscoped_list_to_store_admin( array $args ): array {
        return AbilityArgs::wrap_permission(
            $args,
            static function ( $result ) {
                if ( true !== $result || current_user_can( 'manage_woocommerce' ) || ! dokan_is_user_seller( dokan_get_current_user_id() ) ) {
                    return $result;
                }

                return new \WP_Error( 'dokan_product_list_store_admin_only', __( 'Listing products with this tool is not available to a vendor on this version of WooCommerce.', 'dokan-lite' ), [ 'status' => 403 ] );
            }
        );
    }

    /**
     * Whether WordPress runs `wp_ability_normalize_input` (7.1 and later), where a delete's
     * `force` is reset.
     *
     * @since DOKAN_SINCE
     *
     * @return bool
     */
    protected function resets_delete_input(): bool {
        return is_wp_version_compatible( '7.1' );
    }

    /**
     * Send a product delete below Store Admin to the trash where the ability's callback could not
     * be wrapped (WooCommerce 11.4). Hooked to `wp_ability_normalize_input` (WordPress 7.1), which
     * runs before validation and the permission check.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed  $input        Ability input.
     * @param string $ability_name Ability name.
     *
     * @return mixed
     */
    public function send_vendor_delete_to_trash( $input, $ability_name ) {
        if ( ( ! is_array( $input ) && ! is_object( $input ) ) || ! in_array( (string) $ability_name, self::PRODUCT_DELETE_ABILITIES, true ) || current_user_can( 'manage_woocommerce' ) ) {
            return $input;
        }

        $input          = (array) $input;
        $input['force'] = false;

        return $input;
    }

    /**
     * Refuse WooCommerce's product review abilities to a Vendor or Vendor Staff, with the reason.
     * A Store Admin, and a caller who is no vendor, keeps WooCommerce's answer. The rule does not
     * wait for an Ability Context: the Abilities REST API checks permission before one starts.
     *
     * @since DOKAN_SINCE
     *
     * @param bool|\WP_Error $result       The permission decided so far.
     * @param string         $ability_name The ability being checked.
     *
     * @return bool|\WP_Error
     */
    public function keep_product_reviews_to_store_admin( $result, $ability_name ) {
        if ( is_wp_error( $result ) || 0 !== strpos( (string) $ability_name, self::REVIEW_ABILITY_PREFIX ) ) {
            return $result;
        }

        if ( current_user_can( 'manage_woocommerce' ) || ! dokan_is_user_seller( dokan_get_current_user_id() ) ) {
            return $result;
        }

        return new \WP_Error( 'dokan_product_review_store_admin_only', __( 'Only the Store Admin can use the product review tools.', 'dokan-lite' ), [ 'status' => 403 ] );
    }

    /**
     * Add the optional `vendor_id` filter property to a product-list input schema.
     *
     * @since 5.0.15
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
            'description' => __( 'Limit the list to one vendor (store). A vendor passing their own id also gets their unpublished products; for any other store, and without this filter, only published products are returned.', 'dokan-lite' ),
        ];

        if ( isset( $args['input_schema']['properties']['status'] ) && is_array( $args['input_schema']['properties']['status'] ) ) {
            $args['input_schema']['properties']['status']['description'] = trim( ( $args['input_schema']['properties']['status']['description'] ?? '' ) . ' ' . __( 'A vendor only gets unpublished products of their own store, by also passing their own vendor_id.', 'dokan-lite' ) );
        }

        return $args;
    }

    /**
     * Add the `vendor_id` property to a product-create input schema.
     *
     * Handles both a flat object schema (Layer 1) and a `oneOf` branch schema (Layer 2), where
     * each branch declares `additionalProperties: false` and so must list the field itself.
     *
     * @since 5.0.15
     *
     * @param array $args Ability registration arguments.
     *
     * @return array
     */
    private function inject_vendor_id_schema( array $args ): array {
        if ( ! isset( $args['input_schema'] ) || ! is_array( $args['input_schema'] ) ) {
            return $args;
        }

        $field = [
            'type'        => 'integer',
            'minimum'     => 1,
            'description' => __( 'Vendor (store) the product belongs to. Admins and shop managers must set this when creating over MCP; vendors may omit it to use their own store.', 'dokan-lite' ),
        ];

        if ( isset( $args['input_schema']['oneOf'] ) && is_array( $args['input_schema']['oneOf'] ) ) {
            foreach ( $args['input_schema']['oneOf'] as &$branch ) {
                if ( is_array( $branch ) && isset( $branch['properties'] ) && is_array( $branch['properties'] ) ) {
                    $branch['properties']['vendor_id'] = $field;
                }
            }
            unset( $branch );
        } elseif ( isset( $args['input_schema']['properties'] ) && is_array( $args['input_schema']['properties'] ) ) {
            $args['input_schema']['properties']['vendor_id'] = $field;
        }

        return $args;
    }

    /**
     * Run a wrapped product ability: assign the vendor on create, enrich the vendor on output.
     *
     * @since 5.0.15
     *
     * @param callable $original   Original ability execute callback.
     * @param array    $input      Ability input.
     * @param bool     $is_create  Whether this is a product-create ability.
     * @param bool     $is_filter  Whether this is a product-list ability that accepts a vendor filter.
     * @param bool     $has_output Whether this ability's product output should be enriched.
     *
     * @return mixed
     */
    private function run_product_ability( callable $original, array $input, bool $is_create, bool $is_filter, bool $has_output ) {
        if ( $is_create ) {
            $vendor_id = $this->resolve_create_vendor( $input );

            if ( is_wp_error( $vendor_id ) ) {
                return $vendor_id;
            }

            $this->forced_product_author = $vendor_id;

            // WooCommerce rejects fields it does not know; the vendor is applied on save instead.
            unset( $input['vendor_id'] );
        }

        if ( $is_filter ) {
            $this->prepare_product_query_scope( $input );
        }

        try {
            $result = call_user_func( $original, $input );
        } finally {
            $this->forced_product_author = 0;
            $this->forced_query_author   = 0;
            $this->force_published_only  = false;
        }

        return $has_output ? $this->enrich_product_result( $result ) : $result;
    }

    /**
     * Decide the product-query scope for the current caller and `vendor_id` filter.
     *
     * Published products are public; a caller only sees unpublished products for their own store
     * (vendors/staff) or when they are a store admin.
     *
     * @since 5.0.15
     *
     * @param array $input Ability input.
     *
     * @return void
     */
    private function prepare_product_query_scope( array $input ): void {
        $caller        = dokan_get_current_user_id();
        $is_admin      = current_user_can( 'manage_woocommerce' );
        $vendor_filter = empty( $input['vendor_id'] ) ? 0 : absint( $input['vendor_id'] );

        $this->forced_query_author = $vendor_filter;

        $views_own = $vendor_filter > 0 && $vendor_filter === $caller && dokan_is_user_seller( $caller )
            && OwnershipGate::has_read_capability( 'product', 'list' );

        // Limit to published products unless the caller is a store admin or browsing their own
        // store while holding the capability behind the dashboard's product list.
        $this->force_published_only = ! $is_admin && ! $views_own;
    }

    /**
     * Add the `vendor` property to a product ability's output schema.
     *
     * @since 5.0.15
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
            'description' => __( 'The vendor (store) the product belongs to.', 'dokan-lite' ),
            'properties'  => [
                'id'         => [ 'type' => 'integer' ],
                'store_name' => [ 'type' => 'string' ],
            ],
        ];

        $props = &$args['output_schema']['properties'];

        // Collection of products: Layer 2 returns `products`, the Layer 1 REST proxy wraps rows
        // in `data`.
        foreach ( [ 'products', 'data' ] as $collection ) {
            if ( isset( $props[ $collection ]['items']['properties'] ) && is_array( $props[ $collection ]['items']['properties'] ) ) {
                $props[ $collection ]['items']['properties']['vendor'] = $vendor_schema;
                $props[ $collection ]['items']['required']             = array_values(
                    array_unique( array_merge( $props[ $collection ]['items']['required'] ?? [], [ 'vendor' ] ) )
                );
            }
        }

        // Single product entity: Layer 2 wraps it in `product`, Layer 1 returns the product itself.
        if ( isset( $props['product']['properties'] ) && is_array( $props['product']['properties'] ) ) {
            $props['product']['properties']['vendor'] = $vendor_schema;
        } elseif ( isset( $props['id'] ) ) {
            $props['vendor'] = $vendor_schema;
        }

        unset( $props );

        return $args;
    }

    /**
     * Enrich a product ability result with the owning vendor.
     *
     * @since 5.0.15
     *
     * @param mixed $result Ability result.
     *
     * @return mixed
     */
    private function enrich_product_result( $result ) {
        if ( ! is_array( $result ) ) {
            return $result;
        }

        // Collections: Layer 2 returns `products`, the Layer 1 REST proxy wraps rows in `data`.
        foreach ( [ 'products', 'data' ] as $collection ) {
            if ( isset( $result[ $collection ] ) && is_array( $result[ $collection ] ) ) {
                $result[ $collection ] = array_map( [ $this, 'add_vendor_to_product' ], $result[ $collection ] );

                return $result;
            }
        }

        // Layer 2 single entity.
        if ( isset( $result['product'] ) && is_array( $result['product'] ) ) {
            $result['product'] = $this->add_vendor_to_product( $result['product'] );

            return $result;
        }

        // Layer 1 single entity: the product payload itself.
        if ( isset( $result['id'] ) ) {
            return $this->add_vendor_to_product( $result );
        }

        return $result;
    }

    /**
     * Attach the owning vendor to a single product payload.
     *
     * @since 5.0.15
     *
     * @param mixed $product Product payload.
     *
     * @return mixed
     */
    public function add_vendor_to_product( $product ) {
        if ( is_array( $product ) && isset( $product['id'] ) ) {
            $product['vendor'] = $this->vendor_payload( (int) $product['id'] );
        }

        return $product;
    }

    /**
     * Build the vendor payload for a product.
     *
     * @since 5.0.15
     *
     * @param int $product_id Product ID.
     *
     * @return array
     */
    private function vendor_payload( int $product_id ): array {
        $author = (int) get_post_field( 'post_author', $product_id );

        return VendorPayload::for_user( $author );
    }

    /**
     * Resolve which vendor a created product should belong to.
     *
     * Admins/shop managers must supply a valid `vendor_id` (required over MCP; left to
     * WooCommerce's default otherwise to stay backward compatible). Vendors and staff are forced
     * to their own store. Returns `0` to apply WooCommerce's default authorship.
     *
     * @since 5.0.15
     *
     * @param array $input Ability input.
     *
     * @return int|\WP_Error
     */
    private function resolve_create_vendor( array $input ) {
        if ( current_user_can( 'manage_woocommerce' ) ) {
            $vendor_id = isset( $input['vendor_id'] ) ? absint( $input['vendor_id'] ) : 0;

            if ( $vendor_id > 0 ) {
                if ( ! dokan_is_user_seller( $vendor_id ) ) {
                    return new \WP_Error(
                        'dokan_ability_invalid_vendor',
                        __( 'The selected vendor_id is not a valid vendor.', 'dokan-lite' ),
                        [ 'status' => 400 ]
                    );
                }

                return $vendor_id;
            }

            // An admin who also runs a store defaults to their own store when no vendor is given.
            $self = dokan_get_current_user_id();
            if ( dokan_is_seller_enabled( $self ) ) {
                return $self;
            }

            // A pure admin / shop manager must select a vendor when creating over MCP.
            if ( RequestContext::is_ability_context() ) {
                return new \WP_Error(
                    'dokan_ability_vendor_required',
                    __( 'Please select a vendor: vendor_id is required when creating a product as an admin or shop manager.', 'dokan-lite' ),
                    [ 'status' => 400 ]
                );
            }

            return 0;
        }

        $self = dokan_get_current_user_id();

        return dokan_is_user_seller( $self ) ? $self : 0;
    }
}

<?php

namespace WeDevs\Dokan\Test\Orders;

use WeDevs\Dokan\Test\DokanTestCase;
use WPAjaxDieStopException;

/**
 * A vendor must not run WooCommerce's order AJAX against another vendor's order.
 *
 * WooCommerce's core download-permission, order-note and order-item AJAX handlers authorize on edit_shop_orders
 * alone, which every vendor holds, so a vendor could reach another vendor's orders, notes and items.
 *
 * @group orders
 * @group security
 */
class OrderDownloadNoteAjaxOwnershipTest extends DokanTestCase {

    /**
     * WooCommerce's order-item actions that name their order in order_id.
     */
    const ORDER_ITEM_ACTIONS = [
        'load_order_items',
        'save_order_items',
        'calc_line_taxes',
        'add_order_item',
        'add_order_fee',
        'add_order_shipping',
        'add_order_tax',
        'add_coupon_discount',
        'remove_order_coupon',
        'remove_order_item',
        'refund_line_items',
    ];

    /**
     * Whether the guard stops the request for the given user, action and POST payload.
     */
    protected function is_denied( int $user_id, string $action, array $post ): bool {
        wp_set_current_user( $user_id );

        // The guard reads the running action from the current-filter stack and the target from $_POST.
        $GLOBALS['wp_current_filter'][] = $action; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Popped again below; do_action() would also run WooCommerce's handler.
        $_POST                          = $post;

        $die = static function () {
            return static function () {
                throw new WPAjaxDieStopException( 'denied' );
            };
        };
        add_filter( 'wp_die_handler', $die );
        add_filter( 'wp_die_ajax_handler', $die );

        try {
            dokan()->order_controller->hooks->block_order_ajax_on_foreign_orders();

            return false;
        } catch ( WPAjaxDieStopException $e ) {
            return true;
        } finally {
            remove_filter( 'wp_die_handler', $die );
            remove_filter( 'wp_die_ajax_handler', $die );
            array_pop( $GLOBALS['wp_current_filter'] );
            $_POST = [];
        }
    }

    /**
     * A product authored by the given vendor.
     */
    protected function create_product( int $vendor_id ): int {
        return self::factory()->post->create( [ 'post_type' => 'product', 'post_author' => $vendor_id ] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
    }

    /**
     * A download-permission row on the given order and product.
     */
    protected function create_permission( int $order_id, int $product_id ): int {
        $permission = new \WC_Customer_Download();
        $permission->set_order_id( $order_id );
        $permission->set_product_id( $product_id );
        $permission->set_download_id( wp_generate_uuid4() );
        $permission->set_user_email( 'customer@example.test' );

        return $permission->save();
    }

    public function test_a_vendor_cannot_grant_on_a_foreign_order_or_for_a_foreign_product(): void {
        $owner_order     = $this->create_single_vendor_order( $this->seller_id1 );
        $owner_product   = $this->create_product( $this->seller_id1 );
        $foreign_product = $this->create_product( $this->seller_id2 );
        $action          = 'wp_ajax_woocommerce_grant_access_to_download';

        // Another vendor cannot grant on this order at all.
        $this->assertTrue( $this->is_denied( $this->seller_id2, $action, [ 'order_id' => $owner_order, 'product_ids' => [ $owner_product ], 'loop' => 0 ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

        // Nor with a product of their own.
        $this->assertTrue( $this->is_denied( $this->seller_id2, $action, [ 'order_id' => $owner_order, 'product_ids' => [ $foreign_product ], 'loop' => 0 ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

        // The owner cannot slip a foreign product into their own order.
        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'order_id' => $owner_order, 'product_ids' => [ $owner_product, $foreign_product ], 'loop' => 0 ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

        // The owner may grant their own product on their own order.
        $this->assertFalse( $this->is_denied( $this->seller_id1, $action, [ 'order_id' => $owner_order, 'product_ids' => [ $owner_product ], 'loop' => 0 ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
    }

    public function test_a_vendor_cannot_revoke_a_foreign_permission(): void {
        $owner_order   = $this->create_single_vendor_order( $this->seller_id1 );
        $foreign_order = $this->create_single_vendor_order( $this->seller_id2 );
        $owner_product = $this->create_product( $this->seller_id1 );
        $owner_perm    = $this->create_permission( $owner_order, $owner_product );
        $foreign_perm  = $this->create_permission( $foreign_order, $owner_product );
        $action        = 'wp_ajax_woocommerce_revoke_access_to_download';

        // The posted order_id is the attacker's own; the guard must resolve ownership from the permission.
        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'permission_id' => $foreign_perm, 'order_id' => $owner_order, 'product_id' => $owner_product, 'download_id' => 'x' ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

        $this->assertFalse( $this->is_denied( $this->seller_id1, $action, [ 'permission_id' => $owner_perm, 'order_id' => $owner_order, 'product_id' => $owner_product, 'download_id' => 'x' ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

        // A permission id that has no row must be denied, not fatal (WC_Customer_Download throws on it).
        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'permission_id' => 999999, 'order_id' => $owner_order, 'product_id' => $owner_product, 'download_id' => 'x' ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
    }

    public function test_a_vendor_cannot_add_a_note_to_a_foreign_order(): void {
        $owner_order = $this->create_single_vendor_order( $this->seller_id1 );
        $action      = 'wp_ajax_woocommerce_add_order_note';

        $this->assertTrue( $this->is_denied( $this->seller_id2, $action, [ 'post_id' => $owner_order, 'note' => 'x', 'note_type' => 'private' ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
        $this->assertFalse( $this->is_denied( $this->seller_id1, $action, [ 'post_id' => $owner_order, 'note' => 'x', 'note_type' => 'private' ] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
    }

    public function test_a_vendor_cannot_delete_a_foreign_note_or_any_other_comment(): void {
        $owner_order   = $this->create_single_vendor_order( $this->seller_id1 );
        $owner_note    = wc_get_order( $owner_order )->add_order_note( 'owner note', 0, false );
        $plain_comment = self::factory()->comment->create();
        $action        = 'wp_ajax_woocommerce_delete_order_note';

        $this->assertTrue( $this->is_denied( $this->seller_id2, $action, [ 'note_id' => $owner_note ] ) );
        // A bare comment id that is not an order note must never be deletable through this handler.
        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'note_id' => $plain_comment ] ) );
        $this->assertFalse( $this->is_denied( $this->seller_id1, $action, [ 'note_id' => $owner_note ] ) );
    }

    public function test_store_admins_and_parent_vendor_staff_pass(): void {
        $owner_order   = $this->create_single_vendor_order( $this->seller_id1 );
        $foreign_order = $this->create_single_vendor_order( $this->seller_id2 );
        $owner_product = $this->create_product( $this->seller_id1 );
        $admin_id      = $this->factory()->user->create( [ 'role' => 'administrator' ] );
        $staff_id      = $this->create_vendor_staff( $this->seller_id1 );
        $grant         = 'wp_ajax_woocommerce_grant_access_to_download';
        $own_payload   = [ 'order_id' => $owner_order, 'product_ids' => [ $owner_product ], 'loop' => 0 ]; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
        $foreign       = [ 'order_id' => $foreign_order, 'product_ids' => [], 'loop' => 0 ]; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

        // A store admin bypasses the guard, even on another vendor's order.
        $this->assertFalse( $this->is_denied( $admin_id, $grant, $foreign ) );

        // Staff act for their parent vendor, so they pass on the parent's order and are denied elsewhere.
        $this->assertFalse( $this->is_denied( $staff_id, $grant, $own_payload ) );
        $this->assertTrue( $this->is_denied( $staff_id, $grant, $foreign ) );
    }

    public function test_a_vendor_cannot_run_order_item_actions_on_a_foreign_order(): void {
        $owner_order = $this->create_single_vendor_order( $this->seller_id1 );

        foreach ( self::ORDER_ITEM_ACTIONS as $action ) {
            $this->assertTrue( $this->is_denied( $this->seller_id2, 'wp_ajax_woocommerce_' . $action, [ 'order_id' => $owner_order ] ), $action );
            $this->assertFalse( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_' . $action, [ 'order_id' => $owner_order ] ), $action );
        }
    }

    public function test_a_vendor_cannot_reach_a_foreign_item_row_through_their_own_order(): void {
        $owner_order   = $this->create_single_vendor_order( $this->seller_id1 );
        $foreign_order = $this->create_single_vendor_order( $this->seller_id2 );
        $owner_row     = array_key_first( wc_get_order( $owner_order )->get_items() );
        $foreign_row   = array_key_first( wc_get_order( $foreign_order )->get_items() );

        // The item panel rides along as one serialized string, and WooCommerce saves each row in it by id.
        foreach ( [ 'save_order_items', 'calc_line_taxes', 'add_order_item', 'remove_order_item' ] as $action ) {
            foreach ( [ 'order_item_id', 'shipping_method_id' ] as $field ) {
                $with_foreign_row = [
                    'order_id' => $owner_order,
                    'items'    => http_build_query( [ $field => [ $owner_row, $foreign_row ] ] ),
                ];
                $own_rows_only    = [
                    'order_id' => $owner_order,
                    'items'    => http_build_query( [ $field => [ $owner_row ] ] ),
                ];

                $this->assertTrue( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_' . $action, $with_foreign_row ), "$action $field" );
                $this->assertFalse( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_' . $action, $own_rows_only ), "$action $field" );
            }
        }

        // Removing items names the rows directly, as one id or a list.
        foreach ( [ $foreign_row, [ $owner_row, $foreign_row ] ] as $foreign_rows ) {
            $remove_foreign = [
                'order_id'       => $owner_order,
                'order_item_ids' => $foreign_rows,
            ];

            $this->assertTrue( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_remove_order_item', $remove_foreign ) );
        }

        $remove_own = [
            'order_id'       => $owner_order,
            'order_item_ids' => [ $owner_row ],
        ];
        $this->assertFalse( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_remove_order_item', $remove_own ) );

        $foreign_rate = [
            'order_id' => $owner_order,
            'rate_id'  => $foreign_row,
        ];
        $own_rate     = [
            'order_id' => $owner_order,
            'rate_id'  => $owner_row,
        ];

        // rate_id names an order row when a tax is removed, but a tax rate when one is added.
        $this->assertTrue( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_remove_order_tax', $foreign_rate ) );
        $this->assertFalse( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_remove_order_tax', $own_rate ) );
        $this->assertFalse( $this->is_denied( $this->seller_id1, 'wp_ajax_woocommerce_add_order_tax', $foreign_rate ) );
    }

    public function test_a_vendor_cannot_delete_a_foreign_refund(): void {
        $owner_order    = $this->create_single_vendor_order( $this->seller_id1 );
        $foreign_order  = $this->create_single_vendor_order( $this->seller_id2 );
        $owner_refund   = wc_create_refund( [ 'order_id' => $owner_order, 'amount' => 1 ] )->get_id(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
        $foreign_refund = wc_create_refund( [ 'order_id' => $foreign_order, 'amount' => 1 ] )->get_id(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
        $action         = 'wp_ajax_woocommerce_delete_refund';

        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'refund_id' => $foreign_refund ] ) );
        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'refund_id' => [ $owner_refund, $foreign_refund ] ] ) );
        // An id that is not a refund has no order to own.
        $this->assertTrue( $this->is_denied( $this->seller_id1, $action, [ 'refund_id' => $owner_order ] ) );
        $this->assertFalse( $this->is_denied( $this->seller_id1, $action, [ 'refund_id' => $owner_refund ] ) );
    }

    public function test_the_guard_runs_before_woocommerce_on_every_guarded_action(): void {
        $actions = array_merge(
            self::ORDER_ITEM_ACTIONS,
            [ 'grant_access_to_download', 'revoke_access_to_download', 'add_order_note', 'delete_order_note', 'remove_order_tax', 'delete_refund' ]
        );

        foreach ( $actions as $action ) {
            $this->assertSame( 1, has_action( 'wp_ajax_woocommerce_' . $action, [ dokan()->order_controller->hooks, 'block_order_ajax_on_foreign_orders' ] ), $action );
        }
    }

    public function tear_down() {
        wp_set_current_user( 0 );
        parent::tear_down();
    }
}

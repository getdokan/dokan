<?php

namespace WeDevs\Dokan\Test\Orders;

use WeDevs\Dokan\Test\DokanTestCase;
use WPAjaxDieStopException;

/**
 * Vendors must not reach WooCommerce's order editor AJAX.
 *
 * Those handlers authorize on edit_shop_orders alone, which every vendor holds, so a vendor could act on
 * another vendor's orders. Vendors work through Dokan's own handlers; the editor stays with store admins.
 *
 * @group orders
 * @group security
 */
class WooCommerceOrderEditorAjaxTest extends DokanTestCase {

    /**
     * Whether the guard stops a request from the given user.
     */
    protected function is_denied( int $user_id ): bool {
        wp_set_current_user( $user_id );

        $die = static function () {
            return static function () {
                throw new WPAjaxDieStopException( 'denied' );
            };
        };
        add_filter( 'wp_die_handler', $die );
        add_filter( 'wp_die_ajax_handler', $die );

        try {
            dokan()->order_controller->hooks->block_vendor_order_editor_ajax();

            return false;
        } catch ( WPAjaxDieStopException $e ) {
            return true;
        } finally {
            remove_filter( 'wp_die_handler', $die );
            remove_filter( 'wp_die_ajax_handler', $die );
        }
    }

    public function test_vendors_and_their_staff_are_refused(): void {
        $this->assertTrue( $this->is_denied( $this->seller_id1 ) );
        $this->assertTrue( $this->is_denied( $this->create_vendor_staff( $this->seller_id1 ) ) );
    }

    public function test_store_admins_pass(): void {
        // WooCommerce opens the order screen for manage_woocommerce even without edit_others_shop_orders.
        $manager_id = $this->factory()->user->create( [ 'role' => 'subscriber' ] );
        get_userdata( $manager_id )->add_cap( 'manage_woocommerce' );

        $this->assertFalse( $this->is_denied( $this->factory()->user->create( [ 'role' => 'administrator' ] ) ) );
        $this->assertFalse( $this->is_denied( $this->factory()->user->create( [ 'role' => 'shop_manager' ] ) ) );
        $this->assertFalse( $this->is_denied( $manager_id ) );
    }

    public function test_the_guard_runs_before_woocommerce_on_every_order_editor_action(): void {
        $actions = [
            'grant_access_to_download',
            'revoke_access_to_download',
            'add_order_note',
            'delete_order_note',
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
            'remove_order_tax',
            'refund_line_items',
            'delete_refund',
        ];

        foreach ( $actions as $action ) {
            $this->assertSame( 1, has_action( 'wp_ajax_woocommerce_' . $action, [ dokan()->order_controller->hooks, 'block_vendor_order_editor_ajax' ] ), $action );
        }
    }
}

<?php

namespace WeDevs\Dokan\Test\Orders;

use WeDevs\Dokan\Test\DokanTestCase;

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
     * WooCommerce's order editor AJAX actions.
     */
    const ORDER_EDITOR_ACTIONS = [
        'woocommerce_grant_access_to_download',
        'woocommerce_revoke_access_to_download',
        'woocommerce_add_order_note',
        'woocommerce_delete_order_note',
        'woocommerce_load_order_items',
        'woocommerce_save_order_items',
        'woocommerce_calc_line_taxes',
        'woocommerce_add_order_item',
        'woocommerce_add_order_fee',
        'woocommerce_add_order_shipping',
        'woocommerce_add_order_tax',
        'woocommerce_add_coupon_discount',
        'woocommerce_remove_order_coupon',
        'woocommerce_remove_order_item',
        'woocommerce_remove_order_tax',
        'woocommerce_refund_line_items',
        'woocommerce_delete_refund',
    ];

    /**
     * Whether the user holds edit_shop_orders while the given action is requested.
     */
    protected function can_edit_orders( int $user_id, string $action, bool $ajax = true ): bool {
        wp_set_current_user( $user_id );
        $_REQUEST['action'] = $action;

        if ( $ajax ) {
            add_filter( 'wp_doing_ajax', '__return_true' );
        }

        try {
            return current_user_can( 'edit_shop_orders' );
        } finally {
            remove_filter( 'wp_doing_ajax', '__return_true' );
            unset( $_REQUEST['action'] );
        }
    }

    public function test_vendors_and_their_staff_lose_the_capability_on_every_order_editor_action(): void {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );
        get_userdata( $staff_id )->add_cap( 'edit_shop_orders' ); // Dokan Pro grants staff this capability.

        foreach ( self::ORDER_EDITOR_ACTIONS as $action ) {
            $this->assertFalse( $this->can_edit_orders( $this->seller_id1, $action ), $action );
            $this->assertFalse( $this->can_edit_orders( $staff_id, $action ), $action );
        }
    }

    public function test_vendors_keep_the_capability_everywhere_else(): void {
        // WooCommerce's customer search on the vendor's Create Booking page checks the same capability.
        $this->assertTrue( $this->can_edit_orders( $this->seller_id1, 'woocommerce_json_search_customers' ) );
        $this->assertTrue( $this->can_edit_orders( $this->seller_id1, 'woocommerce_add_order_note', false ) );
    }

    public function test_the_action_list_is_filterable(): void {
        $add_action = static function ( array $actions ): array {
            return array_merge( $actions, [ 'woocommerce_json_search_customers' ] );
        };
        add_filter( 'dokan_order_editor_ajax_actions', $add_action );

        try {
            $this->assertFalse( $this->can_edit_orders( $this->seller_id1, 'woocommerce_json_search_customers' ) );
        } finally {
            remove_filter( 'dokan_order_editor_ajax_actions', $add_action );
        }

        $this->assertTrue( $this->can_edit_orders( $this->seller_id1, 'woocommerce_json_search_customers' ) );
    }

    public function test_store_admins_keep_the_capability(): void {
        // WooCommerce opens the order screen for manage_woocommerce even without edit_others_shop_orders.
        $manager = get_userdata( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $manager->add_cap( 'manage_woocommerce' );
        $manager->add_cap( 'edit_shop_orders' );

        foreach ( [ $this->factory()->user->create( [ 'role' => 'administrator' ] ), $this->factory()->user->create( [ 'role' => 'shop_manager' ] ), $manager->ID ] as $user_id ) {
            $this->assertTrue( $this->can_edit_orders( $user_id, 'woocommerce_add_order_note' ) );
        }
    }
}

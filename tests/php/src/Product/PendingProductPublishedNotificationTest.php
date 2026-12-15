<?php

namespace WeDevs\Dokan\Test\Product;

use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The Vendor is notified when someone else moves their product from pending to publish.
 *
 * @group product
 */
class PendingProductPublishedNotificationTest extends DokanTestCase {

    /**
     * Create a pending product owned by the first vendor.
     */
    protected function create_pending_product( string $post_type = 'product' ): int {
        return self::factory()->post->create(
            [
                'post_type'   => $post_type,
                'post_status' => 'pending',
                'post_author' => $this->seller_id1,
            ]
        );
    }

    /**
     * Publish the post as the given user and return how many notifications fired.
     */
    protected function publish_as( int $post_id, int $user_id ): int {
        wp_set_current_user( $user_id );
        $before = did_action( 'dokan_pending_product_published_notification' );

        wp_update_post(
            [
                'ID'          => $post_id,
                'post_status' => 'publish',
            ]
        );

        return did_action( 'dokan_pending_product_published_notification' ) - $before;
    }

    public function test_store_admin_publish_notifies_the_vendor_outside_wp_admin(): void {
        $admin_id = $this->factory()->user->create( [ 'role' => 'administrator' ] );

        $this->assertFalse( is_admin() );
        $this->assertSame( 1, $this->publish_as( $this->create_pending_product(), $admin_id ) );
    }

    public function test_vendor_publishing_own_product_is_not_notified(): void {
        $this->assertSame( 0, $this->publish_as( $this->create_pending_product(), $this->seller_id1 ) );
    }

    public function test_vendor_staff_publishing_their_vendors_product_is_not_notified(): void {
        $staff_id = $this->create_vendor_staff( $this->seller_id1 );

        $this->assertSame( 0, $this->publish_as( $this->create_pending_product(), $staff_id ) );
    }

    public function test_another_vendor_publishing_is_notified(): void {
        $this->assertSame( 1, $this->publish_as( $this->create_pending_product(), $this->seller_id2 ) );
    }

    public function test_status_revert_skips_only_the_product_being_reverted(): void {
        $reverted = $this->create_pending_product();
        $other    = $this->create_pending_product();

        // Before-save without its after-save, as when the revert save throws.
        do_action( 'dokan_product_status_revert_before_save', wc_get_product( $reverted ), 'publish' );

        $this->assertSame( 0, $this->publish_as( $reverted, 0 ) );
        $this->assertSame( 1, $this->publish_as( $other, 0 ) );

        do_action( 'dokan_product_status_revert_after_save', wc_get_product( $reverted ), 'publish' );
    }

    public function test_vendor_reenable_job_restores_products_without_notifying(): void {
        $product_id = self::factory()->post->create(
            [
                'post_type'   => 'product',
                'post_status' => 'publish',
                'post_author' => $this->seller_id1,
            ]
        );
        $job        = dokan()->bg_process->change_vendor_product_status;

        // Run the real disable and re-enable batches as the background queue would, with no user.
        wp_set_current_user( 0 );
        $job->process_background_task(
            [
                'products'  => [ $product_id ],
                'task_type' => 'change_status',
                'status'    => null,
            ]
        );
        $this->assertSame( 'pending', get_post_status( $product_id ) );

        $before = did_action( 'dokan_pending_product_published_notification' );
        $job->process_background_task(
            [
                'products'  => [ $product_id ],
                'task_type' => 'revert',
            ]
        );

        $this->assertSame( 'publish', get_post_status( $product_id ) );
        $this->assertSame( 0, did_action( 'dokan_pending_product_published_notification' ) - $before );
    }

    public function test_revert_end_restores_the_notification(): void {
        $product_id = $this->create_pending_product();
        $product    = wc_get_product( $product_id );

        do_action( 'dokan_product_status_revert_before_save', $product, 'publish' );
        do_action( 'dokan_product_status_revert_after_save', $product, 'publish' );

        $this->assertSame( 1, $this->publish_as( $product_id, 0 ) );
    }

    public function test_other_post_types_are_ignored(): void {
        $admin_id = $this->factory()->user->create( [ 'role' => 'administrator' ] );

        $this->assertSame( 0, $this->publish_as( $this->create_pending_product( 'post' ), $admin_id ) );
    }
}

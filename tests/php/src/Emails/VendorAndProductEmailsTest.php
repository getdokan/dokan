<?php

namespace WeDevs\Dokan\Test\Emails;

use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;

/**
 * @group emails
 */
class VendorAndProductEmailsTest extends DokanTestCase {

    /**
     * Captured emails.
     *
     * @var array
     */
    private $mails = [];

    public function set_up() {
        parent::set_up();

        WC()->mailer();
        add_filter( 'pre_wp_mail', [ $this, 'capture_mail' ], 10, 2 );
    }

    public function capture_mail( $sent, $mail ) {
        $this->mails[] = $mail;

        return true;
    }

    private function take_mails( string $subject_part ): array {
        $found = array_filter(
            $this->mails,
            static function ( $mail ) use ( $subject_part ) {
                return false !== strpos( $mail['subject'], $subject_part );
            }
        );
        $this->mails = [];

        return array_values( $found );
    }

    private function create_vendor_product( string $status ): int {
        return $this->factory()->product->set_seller_id( $this->seller_id1 )->create(
            [
                'regular_price' => '10',
                'price'         => '10',
                'status'        => $status,
            ]
        );
    }

    private function create_review( int $approved ): int {
        return wp_insert_comment(
            [
                'comment_post_ID'  => $this->create_vendor_product( 'publish' ),
                'comment_content'  => 'Nice',
                'comment_type'     => 'review',
                'comment_approved' => $approved,
            ]
        );
    }

    /**
     * @dataProvider editor_statuses
     */
    public function test_admin_is_emailed_once_for_a_product_made_in_the_editor( string $publishing, string $status, string $subject ): void {
        $vendor = get_user_by( 'id', $this->seller_id1 );
        $vendor->add_cap( 'dokan_edit_product' );
        update_user_meta( $this->seller_id1, 'dokan_publishing', $publishing );
        wp_set_current_user( $this->seller_id1 );

        // The editor opens on an auto-draft of its own.
        rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/dokan/v3/products/init/fields' ) );
        $ids = get_posts(
            [
                'post_type'   => 'product',
                'post_status' => 'auto-draft',
                'fields'      => 'ids',
            ]
        );
        $this->assertCount( 1, $ids );

        $sent = [];
        foreach ( [ 'draft', $status, $status ] as $save_as ) {
            $request = new WP_REST_Request( 'PUT', '/dokan/v3/products/' . $ids[0] );
            $request->set_body_params(
                [
                    'name'          => 'Editor product',
                    'regular_price' => '10',
                    'status'        => $save_as,
                ]
            );
            $this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
            $sent[] = count( $this->take_mails( $subject ) );
        }

        $this->assertSame( [ 0, 1, 0 ], $sent );
    }

    public function editor_statuses(): array {
        return [
            'direct publishing' => [ 'yes', 'publish', 'A New product is added' ],
            'needs review'      => [ 'no', 'pending', 'A New product is pending' ],
        ];
    }

    public function test_vendor_is_emailed_when_a_pending_product_is_published_through_rest(): void {
        $product_id = $this->create_vendor_product( 'pending' );
        wp_set_current_user( $this->admin_id );
        $this->mails = [];

        $request = new WP_REST_Request( 'PUT', '/wc/v3/products/' . $product_id );
        $request->set_body_params( [ 'status' => 'publish' ] );
        rest_get_server()->dispatch( $request );

        $this->assertSame( 'publish', get_post_status( $product_id ) );
        $this->assertCount( 1, $this->take_mails( 'is now published' ) );
    }

    public function test_restoring_the_products_of_a_re_enabled_vendor_sends_no_email(): void {
        $product_id = $this->create_vendor_product( 'pending' );
        $this->mails = [];

        $restore = static function () use ( $product_id ) {
            $product = wc_get_product( $product_id );
            $product->set_status( 'publish' );
            $product->save();
        };
        remove_all_actions( 'dokan_product_status_changer_async' );
        add_action( 'dokan_product_status_changer_async', $restore );
        do_action( 'dokan_product_status_changer_async', [] ); // phpcs:ignore WordPress.NamingConventions.ValidHookName

        $this->assertSame( 'publish', get_post_status( $product_id ) );
        $this->assertCount( 0, $this->take_mails( 'is now published' ) );
    }

    /**
     * @dataProvider approvals
     */
    public function test_a_held_review_alerts_the_vendor_once_when_approved( callable $approve ): void {
        $review_id   = $this->create_review( 0 );
        $this->mails = [];

        do_action( 'comment_post', $review_id, 0, get_comment( $review_id, ARRAY_A ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $this->assertCount( 0, $this->take_mails( 'Review Alert' ), 'A held review is not announced.' );

        $approve( $review_id );
        $this->assertCount( 1, $this->take_mails( 'Review Alert' ) );

        wp_set_comment_status( $review_id, 'hold' );
        $approve( $review_id );
        wp_trash_comment( $review_id );
        wp_untrash_comment( $review_id );
        $this->assertCount( 0, $this->take_mails( 'Review Alert' ), 'The same review is not announced again.' );
    }

    public function approvals(): array {
        return [
            'Approve button'      => [
                static function ( $id ) {
                    wp_set_comment_status( $id, 'approve' );
                },
            ],
            'Edit Comment screen' => [
                static function ( $id ) {
                    wp_update_comment(
                        [
                            'comment_ID'       => $id,
                            'comment_approved' => 1,
                        ]
                    );
                },
            ],
        ];
    }

    public function test_a_review_marked_as_spam_is_announced_only_if_it_is_approved(): void {
        $review_id   = $this->create_review( 0 );
        $this->mails = [];

        wp_set_comment_status( $review_id, 'spam' );
        $this->assertCount( 0, $this->take_mails( 'Review Alert' ) );

        wp_set_comment_status( $review_id, 'approve' );
        $this->assertCount( 1, $this->take_mails( 'Review Alert' ) );
    }

    public function test_customer_note_email_replies_to_the_vendors_only(): void {
        $product_1 = $this->create_vendor_product( 'publish' );
        $product_2 = $this->factory()->product->set_seller_id( $this->seller_id2 )->create();

        $order = wc_create_order();
        $order->set_billing_email( 'buyer@example.com' );
        foreach ( [ $product_1, $product_1, $product_2 ] as $product_id ) {
            $order->add_product( wc_get_product( $product_id ), 1 );
        }
        $order->save();
        $this->mails = [];

        $order->add_order_note( 'Hello', 1 );

        $this->assertCount( 1, $this->mails );
        $headers = $this->mails[0]['headers'];
        $email_1 = get_userdata( $this->seller_id1 )->user_email;
        $email_2 = get_userdata( $this->seller_id2 )->user_email;
        $this->assertSame( 1, preg_match_all( '/^reply-to:/im', $headers ) );
        $this->assertStringContainsString( "Reply-to: <$email_1>, <$email_2>\r\n", $headers );
    }

    /**
     * @dataProvider new_product_templates
     */
    public function test_new_product_emails_link_to_the_full_site_address( string $template ): void {
        add_filter(
            'home_url',
            static function () {
                return 'https://example.com:8443/shop';
            }
        );

        $email = WC()->mailer()->get_emails()[ $template ];
        $html  = wc_get_template_html(
            $email->template_html,
            [
                'email_heading'      => 'Heading',
                'additional_content' => '',
                'email'              => $email,
                'data'               => array_merge( $email->placeholders, [ '{site_title}' => 'Site' ] ),
            ],
            'dokan/',
            DOKAN_DIR . '/templates/'
        );

        $this->assertStringContainsString( 'href="https://example.com:8443/shop"', $html );
    }

    public function new_product_templates(): array {
        return [ [ 'Dokan_Email_New_Product' ], [ 'Dokan_Email_New_Product_Pending' ] ];
    }
}

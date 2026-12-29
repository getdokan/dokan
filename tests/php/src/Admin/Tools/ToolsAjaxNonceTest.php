<?php

namespace WeDevs\Dokan\Test\Admin\Tools;

use WeDevs\Dokan\Ajax;
use WeDevs\Dokan\Test\DokanAjaxTestCase;
use WPAjaxDieContinueException;

/**
 * Covers the nonce check of the state-changing Tools AJAX actions.
 *
 * @since DOKAN_SINCE
 *
 * @group ajax
 * @group tools
 *
 * @covers \WeDevs\Dokan\Ajax::create_pages
 * @covers \WeDevs\Dokan\Ajax::clear_caches
 */
class ToolsAjaxNonceTest extends DokanAjaxTestCase {

    public function setUp(): void {
        parent::setUp();

        $ajax = new Ajax();
        add_action( 'wp_ajax_create_pages', [ $ajax, 'create_pages' ] );
        add_action( 'wp_ajax_dokan_clear_caches', [ $ajax, 'clear_caches' ] );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        get_user_by( 'id', get_current_user_id() )->add_cap( 'manage_woocommerce' );
        wp_set_current_user( get_current_user_id() );
    }

    private function request( string $action, array $post ): array {
        $_POST                = $post;
        $this->_last_response = '';

        try {
            $this->_handleAjax( $action );
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e ); // wp_send_json_*() ends the request here.
        }

        return (array) json_decode( $this->_last_response, true );
    }

    public function data_rejected_requests(): array {
        return [
            'create pages, no nonce'    => [ 'create_pages', [] ],
            'create pages, wrong nonce' => [ 'create_pages', [ 'nonce' => 'wrong' ] ],
            'clear caches, no nonce'    => [ 'dokan_clear_caches', [] ],
            'clear caches, wrong nonce' => [ 'dokan_clear_caches', [ 'nonce' => 'wrong' ] ],
        ];
    }

    /**
     * @dataProvider data_rejected_requests
     */
    public function test_a_request_without_a_valid_nonce_is_rejected( string $action, array $post ) {
        $pages  = wp_count_posts( 'page' )->publish;
        $option = get_option( 'dokan_pages' );

        $response = $this->request( $action, $post );

        $this->assertFalse( $response['success'] );
        $this->assertSame( 'Nonce verification failed', $response['data'] );
        $this->assertSame( $pages, wp_count_posts( 'page' )->publish );
        $this->assertSame( $option, get_option( 'dokan_pages' ) );
    }

    public function test_create_pages_accepts_the_admin_nonce() {
        $response = $this->request( 'create_pages', [ 'nonce' => wp_create_nonce( 'dokan_admin' ) ] );

        $this->assertTrue( $response['success'] );
        $this->assertSame( 'publish', get_post_status( (int) dokan_get_option( 'dashboard', 'dokan_pages' ) ) );
    }

    public function test_create_pages_still_requires_the_capability() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'customer' ] ) );

        $response = $this->request( 'create_pages', [ 'nonce' => wp_create_nonce( 'dokan_admin' ) ] );

        $this->assertFalse( $response['success'] );
        $this->assertStringContainsString( 'permission', $response['data'] );
    }
}

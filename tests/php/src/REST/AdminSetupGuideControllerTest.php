<?php

namespace WeDevs\Dokan\Test\REST;

use WeDevs\Dokan\Admin\Settings\Repository\SettingsRepository;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_REST_Request;
use WP_REST_Server;

/**
 * @group rest-api
 * @group onboarding
 */
class AdminSetupGuideControllerTest extends DokanTestCase {

    /**
     * @var WP_REST_Server
     */
    protected $server;

    /**
     * @var string
     */
    protected $route = '/dokan/v1/admin/setup-guide';

    /**
     * Setup test environment.
     *
     * @return void
     */
    public function set_up(): void {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        $this->server   = $wp_rest_server;
        do_action( 'rest_api_init' );

        $admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
        get_user_by( 'id', $admin_id )->add_cap( 'manage_woocommerce' );
        wp_set_current_user( $admin_id );
    }

    /**
     * A step POST saves flat values into the single dokan_admin_settings option,
     * normalizing plugin-ui dot-path keys to the canonical leaf id.
     *
     * @return void
     */
    public function test_post_step_saves_flat_canonical_values(): void {
        $request = new WP_REST_Request( 'POST', $this->route . '/basic' );
        $request->set_body_params(
            [
                'values' => [
                    // dot-path key (plugin-ui internal tree state)
                    'basic.basic_section.shipping_fee_recipient' => 'admin',
                    // plain canonical id
                    'product_tax_fee_recipient'                  => 'admin',
                    // not part of this step — must be ignored
                    'minimum_withdraw_limit'                     => '999',
                ],
            ]
        );

        $response = $this->server->dispatch( $request );
        $this->assertSame( 200, $response->get_status() );

        $stored = get_option( SettingsRepository::OPTION_KEY, [] );
        $this->assertSame( 'admin', $stored['shipping_fee_recipient'] );
        $this->assertSame( 'admin', $stored['product_tax_fee_recipient'] );
        // Whitelisted out — a basic-step POST cannot touch a withdraw field.
        $this->assertNotSame( '999', $stored['minimum_withdraw_limit'] ?? null );
    }

    /**
     * An unknown step id returns 404.
     *
     * @return void
     */
    public function test_post_unknown_step_returns_404(): void {
        $request = new WP_REST_Request( 'POST', $this->route . '/does-not-exist' );
        $request->set_body_params( [ 'values' => [] ] );

        $response = $this->server->dispatch( $request );
        $this->assertSame( 404, $response->get_status() );
    }

    /**
     * A step GET returns the page subtree the Onboarding component renders:
     * the step page, its section, then the step's fields.
     *
     * @return void
     */
    public function test_get_step_returns_page_subtree(): void {
        $response = $this->server->dispatch( new WP_REST_Request( 'GET', $this->route . '/withdraw' ) );
        $this->assertSame( 200, $response->get_status() );

        $data = $response->get_data();
        $this->assertTrue( wp_is_numeric_array( $data ) );
        $this->assertSame( 'page', $data[0]['type'] );
        $this->assertSame( 'withdraw', $data[0]['id'] );
        $this->assertSame( 'section', $data[1]['type'] );
        $this->assertContains( 'minimum_withdraw_limit', wp_list_pluck( $data, 'id' ) );
    }

    /**
     * A step POST responds with the step's fields carrying the saved values.
     *
     * @return void
     */
    public function test_post_step_responds_with_saved_values(): void {
        // Prime the per-request registry cache with the values before the save.
        $this->server->dispatch( new WP_REST_Request( 'GET', $this->route . '/basic' ) );

        $request = new WP_REST_Request( 'POST', $this->route . '/basic' );
        $request->set_body_params( [ 'values' => [ 'shipping_fee_recipient' => 'admin' ] ] );

        $fields = wp_list_pluck( $this->server->dispatch( $request )->get_data(), 'value', 'id' );
        $this->assertSame( 'admin', $fields['shipping_fee_recipient'] );

        $request->set_body_params( [ 'values' => [ 'shipping_fee_recipient' => 'seller' ] ] );

        $fields = wp_list_pluck( $this->server->dispatch( $request )->get_data(), 'value', 'id' );
        $this->assertSame( 'seller', $fields['shipping_fee_recipient'] );
    }

    /**
     * A value the settings route refuses is refused here too: nothing is stored and the step stays open.
     *
     * @dataProvider refused_values
     *
     * @param string $step  Step id.
     * @param string $field Field id.
     * @param mixed  $good  Value saved first.
     * @param mixed  $bad   Value to refuse.
     */
    public function test_post_step_refuses_invalid_values( string $step, string $field, $good, $bad ): void {
        ( new SettingsRepository() )->update( [ $field => $good ] );

        $request = new WP_REST_Request( 'POST', $this->route . '/' . $step );
        $request->set_body_params( [ 'values' => [ $field => $bad ] ] );
        $response = $this->server->dispatch( $request );

        $this->assertSame( 400, $response->get_status() );
        $this->assertArrayHasKey( $field, $response->get_data()['data']['errors'] );
        $this->assertSame( $good, ( new SettingsRepository() )->get( $field ) );
        $this->assertFalse( (bool) get_option( "dokan_admin_onboarding_setup_step_{$step}_completed" ) );
    }

    public function refused_values(): array {
        $commission = [
            'admin_percentage' => 10,
            'additional_fee'   => 5,
        ];
        $category   = [
            'all'   => [
                'percentage' => 10,
                'flat'       => 5,
            ],
            'items' => [],
        ];

        return [
            'negative withdraw limit'    => [ 'withdraw', 'minimum_withdraw_limit', 50, -5 ],
            'infinite withdraw limit'    => [ 'withdraw', 'minimum_withdraw_limit', 50, '1e999' ],
            'percentage above 100'       => [ 'commission', 'admin_commission', $commission, array_merge( $commission, [ 'admin_percentage' => 150 ] ) ],
            'negative fee'               => [ 'commission', 'admin_commission', $commission, array_merge( $commission, [ 'additional_fee' => -5 ] ) ],
            'category percentage of 150' => [ 'commission', 'commission_category_based_values', $category, array_merge( $category, [ 'items' => [ '15' => [ 'percentage' => 150, 'flat' => 5 ] ] ] ) ],
        ];
    }

    /**
     * The withdraw step carries the rule the screen uses to stop a negative limit before it is sent.
     *
     * @return void
     */
    public function test_withdraw_step_carries_the_negative_limit_rule(): void {
        $fields = $this->server->dispatch( new WP_REST_Request( 'GET', $this->route . '/withdraw' ) )->get_data();
        $limit  = current( wp_list_filter( $fields, [ 'id' => 'minimum_withdraw_limit' ] ) );

        $this->assertSame( 'min_value', $limit['validations'][0]['rules'] );
        $this->assertSame( 0, $limit['validations'][0]['params']['min'] );
        $this->assertSame( "Minimum Withdraw Limit can't be negative value.", $limit['validations'][0]['message'] );
    }

    /**
     * The values a step loads with can be saved back unchanged.
     *
     * @dataProvider step_ids
     *
     * @param string $step Step id.
     */
    public function test_post_step_accepts_the_values_it_loaded_with( string $step ): void {
        // A commission is required, so a site without one can't save that step.
        ( new SettingsRepository() )->update(
            [
                'commission_type'  => 'fixed',
                'admin_commission' => [
                    'admin_percentage' => 10,
                    'additional_fee'   => 5,
                ],
            ]
        );

        $fields = $this->server->dispatch( new WP_REST_Request( 'GET', $this->route . '/' . $step ) )->get_data();
        $values = [];
        foreach ( $fields as $field ) {
            if ( 'field' === $field['type'] && isset( $field['value'] ) ) {
                $values[ $field['id'] ] = $field['value'];
            }
        }
        $this->assertNotEmpty( $values );

        $request = new WP_REST_Request( 'POST', $this->route . '/' . $step );
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( [ 'values' => $values ] ) );

        $response = $this->server->dispatch( $request );
        $this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
        $this->assertTrue( (bool) get_option( "dokan_admin_onboarding_setup_step_{$step}_completed" ) );
    }

    public function step_ids(): array {
        return [ [ 'basic' ], [ 'commission' ], [ 'withdraw' ], [ 'appearance' ] ];
    }

    public function test_setup_completed_stores_the_value_it_was_sent(): void {
        foreach ( [ true, false ] as $completed ) {
            $request = new WP_REST_Request( 'POST', $this->route );
            $request->set_body_params( [ 'setup_completed' => $completed ] );

            $this->assertSame( $completed, $this->server->dispatch( $request )->get_data()['success'] );
            $this->assertSame( $completed, (bool) get_option( 'dokan_admin_setup_guide_steps_completed' ) );
        }
    }

    /**
     * @dataProvider redirect_requests
     *
     * @param string      $role     User role.
     * @param bool        $ajax     Whether it is an AJAX request.
     * @param string|null $expected Redirect target, or null for none.
     */
    public function test_activation_redirect_is_kept_for_the_administrator( string $role, bool $ajax, ?string $expected ): void {
        wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
        set_transient( '_dokan_setup_page_redirect', true, 30 );
        add_filter( 'wp_doing_ajax', $ajax ? '__return_true' : '__return_false' );

        // The function ends the request after redirecting, so stop it at the redirect.
        $target = null;
        $stop   = static function ( $location ) {
            throw new \RuntimeException( esc_url_raw( $location ) );
        };
        add_filter( 'wp_redirect', $stop );
        try {
            dokan_redirect_to_admin_setup_wizard();
        } catch ( \RuntimeException $e ) {
            $target = $e->getMessage();
        }

        $this->assertSame( $expected ? admin_url( $expected ) : null, $target );
        $this->assertSame( ! $expected, (bool) get_transient( '_dokan_setup_page_redirect' ) );
    }

    public function redirect_requests(): array {
        return [
            'administrator'         => [ 'administrator', false, 'admin.php?page=dokan-setup' ],
            'administrator, AJAX'   => [ 'administrator', true, null ],
            'shop manager'          => [ 'shop_manager', false, null ],
            'customer'              => [ 'customer', false, null ],
        ];
    }
}

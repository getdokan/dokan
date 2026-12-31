<?php

namespace WeDevs\Dokan\Test\CJDropshipping;

use WeDevs\Dokan\CJDropshipping\Data\LinkRepository;
use WeDevs\Dokan\CJDropshipping\Data\Schema;
use WeDevs\Dokan\CJDropshipping\Data\VariantRepository;
use WeDevs\Dokan\CJDropshipping\Security\Credentials;
use WeDevs\Dokan\CJDropshipping\Security\Crypto;
use WeDevs\Dokan\CJDropshipping\Settings;
use WeDevs\Dokan\CJDropshipping\Shipping\Checkout;
use WeDevs\Dokan\CJDropshipping\Shipping\Method;
use WeDevs\Dokan\CJDropshipping\Shipping\Quote;
use WeDevs\Dokan\CJDropshipping\Status;
use WeDevs\Dokan\Test\DokanTestCase;
use WP_Error;

/**
 * CJ shipping quotes and checkout rules.
 *
 * @since DOKAN_SINCE
 *
 * @group cj-dropshipping
 */
class CheckoutTest extends DokanTestCase {

    // Origin country => [ price, days ] CJ returns; missing origin = can't ship.
    protected array $routes = [];

    protected array $requests = [];

    protected string $error_code = '';

    protected array $fees = [];

    public function set_up() {
        parent::set_up();

        Schema::install();
        update_option(
            Settings::OPTION, [
				'enabled'      => 'on',
				'stock_source' => 'all',
			]
        );
        update_option(
            Status::OPTION, [
				'state'        => Status::CONNECTED,
				'active_since' => time(),
			]
        );
        update_option(
            Credentials::OPTION, [
				'access_token'   => Crypto::encrypt( 'fake_access_token_1' ),
				'access_expires' => time() + 100 * DAY_IN_SECONDS,
			]
        );

        $variants = new VariantRepository();
        foreach ( [ 'VA', 'VB' ] as $vid ) {
            $variants->save(
                $vid, [
					'pid'      => 'P1',
					'sku'      => 'CJ-' . $vid,
					'cost_usd' => 2,
					'weight_g' => 100,
					'props'    => [ 'COMMON' ],
				]
            );
        }

        $this->routes     = [
            'CN' => [ 6.64, '4-6' ],
            'US' => [ 4.20, '3-7' ],
        ];
        $this->requests   = [];
        $this->error_code = '';
        $this->fees       = [];

        add_filter( 'dokan_cj_requests_per_second', fn() => 1000 );
        add_filter( 'pre_http_request', [ $this, 'fake_cj' ], 10, 3 );
    }

    public function fake_cj( $pre, $args, $url ) {
        if ( false === strpos( $url, 'cjdropshipping.com' ) ) {
            return $pre;
        }

        $body             = json_decode( $args['body'], true );
        $this->requests[] = $body;
        $rows             = [];

        if ( $this->error_code ) {
            return [
                'headers'  => [],
                'body'     => wp_json_encode(
                    [
						'code'    => (int) $this->error_code,
						'message' => 'x',
					]
                ),
                'response' => [ 'code' => 200 ],
                'cookies'  => [],
            ];
        }

        foreach ( $body['reqDTOS'] as $dto ) {
            $origin = $dto['srcAreaCode'];

            if ( ! isset( $this->routes[ $origin ] ) ) {
                continue;
            }

            [ $price, $days ] = $this->routes[ $origin ];
            $rows[]           = [
				'srcArea'         => [ 'shortCode' => $origin ],
				'option'          => [ 'enName' => 'Cheap but slow' ],
				'arrivalTime'     => '20-40',
				'totalPostageFee' => $price - 1,
			];
            $rows[]           = [
                'srcArea'                => [ 'shortCode' => $origin ],
                'option'                 => [ 'enName' => 'Recommended ' . $origin ],
                'arrivalTime'            => $days,
                'totalPostageFee'        => $price,
                'taxesFee'               => $this->fees[ $origin ] ?? 0,
                'compositeRecommendSort' => 1,
                'allRuleTips'            => 'BR' === $dto['destAreaCode'] ? [
					[
						'type'          => 'dutyNo',
						'interceptType' => '0',
					],
				] : [],
            ];
        }

        return [
            'headers'  => [],
            'body'     => wp_json_encode(
                [
					'code' => 200,
					'data' => $rows,
				]
            ),
            'response' => [ 'code' => 200 ],
            'cookies'  => [],
        ];
    }

    protected function stock( string $vid, array $countries ): void {
        $rows = [];
        foreach ( $countries as $country => $units ) {
            $rows[ $country ] = [
				'cj'      => $units,
				'factory' => 0,
			];
        }
        ( new VariantRepository() )->save_stock( $vid, $rows );
    }

    protected function items( array $quantities ): array {
        $items = [];
        foreach ( $quantities as $vid => $quantity ) {
            $items[] = [
				'vid'      => $vid,
				'quantity' => $quantity,
				'name'     => 'Item ' . $vid,
			];
        }

        return $items;
    }

    public function test_picks_recommended_route_from_fastest_warehouse_with_stock() {
        $this->stock(
            'VA', [
				'CN' => 100,
				'US' => 10,
			]
        );

        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'fastest' ] ) );
        $quote = ( new Quote() )->get( $this->items( [ 'VA' => 2 ] ), 'MX', '01000' );

        $this->assertCount( 1, $quote['groups'] );
        $this->assertSame( 'CN', $quote['groups'][0]['warehouse'], 'CN 4-6 beats US 3-7 on the slowest day' );
        $this->assertSame( 'Recommended CN', $quote['groups'][0]['method'] );
        $this->assertEquals( 6.64, $quote['price_usd'] );
        $this->assertSame( [ 4, 6 ], $quote['days'] );
        $this->assertTrue( $quote['cross_border'] );
        $this->assertCount( 2, $this->requests[0]['reqDTOS'], 'Both warehouses quoted in one call' );
    }

    public function test_cheapest_is_the_default_and_admin_can_pick_the_fastest() {
        $this->stock(
            'VA', [
				'CN' => 100,
				'US' => 10,
			]
        );

        // Cheapest (default): US at $4.20 beats CN at $6.64.
        $this->assertSame( 'cheapest', Settings::warehouse_choice() );
        $cheapest = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '01000' );
        $this->assertSame( 'US', $cheapest['groups'][0]['warehouse'] );
        $this->assertEquals( 4.20, $cheapest['price_usd'] );
        $this->assertArrayNotHasKey( 'faster', $cheapest, 'Only "Buyer chooses" offers a second plan' );

        // Fastest: CN arrives by day 6, US by day 7; the changed setting isn't served from the saved price.
        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'fastest' ] ) );
        $fastest = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '01000' );
        $this->assertSame( 'CN', $fastest['groups'][0]['warehouse'] );

        // Same days: the cheaper one wins.
        $this->routes['US'] = [ 4.20, '4-6' ];
        $tie_fast           = ( new Quote() )->get( $this->items( [ 'VA' => 2 ] ), 'MX', '01000' );
        $this->assertSame( 'US', $tie_fast['groups'][0]['warehouse'] );

        // Same price: the faster one wins.
        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'cheapest' ] ) );
        $this->routes['US'] = [ 6.64, '3-7' ];
        $this->routes['CN'] = [ 6.64, '4-6' ];
        $tie_cheap          = ( new Quote() )->get( $this->items( [ 'VA' => 3 ] ), 'MX', '01000' );
        $this->assertSame( 'CN', $tie_cheap['groups'][0]['warehouse'] );

        // Anything else stored counts as cheapest.
        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'nearest' ] ) );
        $this->assertSame( 'cheapest', Settings::warehouse_choice() );
    }

    public function test_buyer_choice_offers_cheapest_first_and_faster_only_from_another_warehouse() {
        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'buyer' ] ) );
        $this->assertSame( 'buyer', Settings::warehouse_choice() );
        $this->stock(
            'VA', [
				'CN' => 100,
				'US' => 10,
			]
        );

        // US $4.20 by day 7 is the default; CN $6.64 by day 6 is the faster option.
        $quote = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '01000' );
        $this->assertSame( 'US', $quote['groups'][0]['warehouse'] );
        $this->assertEquals( 4.20, $quote['price_usd'] );
        $this->assertSame( 'CN', $quote['faster']['groups'][0]['warehouse'] );
        $this->assertSame( 'Recommended CN', $quote['faster']['groups'][0]['method'] );
        $this->assertEquals( 6.64, $quote['faster']['price_usd'] );
        $this->assertSame( [ 4, 6 ], $quote['faster']['days'] );
        $this->assertCount( 1, $this->requests, 'Both plans come from one CJ call' );

        // The cheapest warehouse is also the fastest: one plan.
        $this->routes['CN'] = [ 3.00, '4-6' ];
        $same               = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '02000' );
        $this->assertSame( 'CN', $same['groups'][0]['warehouse'] );
        $this->assertArrayNotHasKey( 'faster', $same );

        // Only one warehouse has the item: one plan.
        $this->stock( 'VB', [ 'CN' => 100 ] );
        $this->assertArrayNotHasKey( 'faster', ( new Quote() )->get( $this->items( [ 'VB' => 1 ] ), 'MX', '01000' ) );
    }

    public function test_buyer_gets_two_rates_and_the_order_keeps_the_warehouse_they_picked() {
        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'buyer' ] ) );
        $this->stock(
            'VA', [
				'CN' => 100,
				'US' => 10,
			]
        );
        $product = $this->factory()->product->create_and_get( [ 'regular_price' => 9 ] );
        ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'VA', 'P1' );
        $package = [
            'seller_id'            => $this->seller_id1,
            Checkout::PACKAGE_KEY  => true,
            'contents'             => [
                'k' => [
					'product_id'   => $product->get_id(),
					'variation_id' => 0,
					'quantity'     => 1,
					'line_total'   => 9,
					'data'         => $product,
				],
            ],
            'destination'          => [
				'country'  => 'MX',
				'postcode' => '03000',
			],
        ];

        $method = new Method();
        $method->calculate_shipping( $package );
        $standard = Method::ID . ':' . $this->seller_id1;
        $faster   = $standard . Method::FASTER;

        $this->assertSame( [ $standard, $faster ], array_keys( $method->rates ), 'Cheapest first, so it is selected by default' );
        $this->assertSame( 'Standard shipping', $method->rates[ $standard ]->get_label() );
        $this->assertSame( '3–7 days', $method->rates[ $standard ]->get_delivery_time() );
        $this->assertSame( 'Faster shipping', $method->rates[ $faster ]->get_label() );
        $this->assertSame( '4–6 days', $method->rates[ $faster ]->get_delivery_time() );
        $this->assertTrue( Method::is_faster( $faster ) );
        $this->assertFalse( Method::is_faster( $standard ) );
        $this->assertFalse( Method::is_faster( 'flat_rate:1:faster' ) );

        // The order's CJ route follows the rate in the buyer's session.
        WC()->initialize_session();
        $picks = [
            $faster   => 'CN',
            $standard => 'US',
            ''        => 'US',
        ];
        foreach ( $picks as $chosen => $warehouse ) {
            WC()->session->set( 'chosen_shipping_methods', [ 0 => $chosen ] );
            $item = new \WC_Order_Item_Shipping();
            ( new Checkout() )->add_shipping_item_meta( $item, 0, $package );
            $this->assertSame( $warehouse, $item->get_meta( '_dokan_cj_groups' )[0]['warehouse'], "rate '$chosen'" );
            $this->assertSame( $warehouse, Checkout::quote_for_rate( $package, $chosen )['groups'][0]['warehouse'] );
        }
    }

    public function test_cart_no_single_warehouse_can_fill_is_split_and_summed() {
        $this->stock( 'VA', [ 'CN' => 100 ] );
        $this->stock( 'VB', [ 'US' => 100 ] );

        $quote = ( new Quote() )->get( $this->items( [ 'VA' => 1, 'VB' => 1 ] ), 'MX' ); // phpcs:ignore

        $this->assertCount( 2, $quote['groups'] );
        $this->assertEquals( 6.64 + 4.20, $quote['price_usd'] );
        $this->assertSame( [ 4, 7 ], $quote['days'], 'Slower warehouse range' );
    }

    public function test_blocked_country_no_stock_and_unreachable_name_the_items_never_cj() {
        $this->stock( 'VA', [ 'CN' => 1 ] );

        $blocked = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'DE' );
        $this->assertSame( 'dokan_cj_blocked', $blocked->get_error_code() );
        $this->assertStringContainsString( 'Item VA', $blocked->get_error_message() );
        $this->assertStringContainsString( 'Remove this item to continue.', $blocked->get_error_message() );
        $this->assertStringNotContainsString( 'CJ', $blocked->get_error_message() );

        $this->assertSame( 'dokan_cj_no_stock', ( new Quote() )->get( $this->items( [ 'VA' => 5 ] ), 'MX' )->get_error_code() );

        $this->routes = [];
        $unreachable  = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'AQ' );
        $this->assertSame( 'dokan_cj_unreachable', $unreachable->get_error_code() );
        $this->assertStringContainsString( 'Remove this item to continue.', $unreachable->get_error_message() );

        // The cached error is rebuilt from the item ids, so it reads the same as a fresh one.
        $cached = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'AQ' );
        $this->assertSame( $unreachable->get_error_message(), $cached->get_error_message() );
    }

    public function test_quote_is_cached_and_falls_back_when_cj_is_unavailable() {
        $this->stock( 'VA', [ 'CN' => 100 ] );

        $first = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '1' );
        ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '1' );
        $this->assertCount( 1, $this->requests );

        // Cache gone, CJ out of points: the last quote (under 24h) is used.
        delete_transient( 'dokan_cj_quote_' . md5( wp_json_encode( [ 'MX', '1', [ 'VA' => 1 ], [ 'single' => [ 'CN' ] ], false, 'cheapest' ] ) ) );
        $this->error_code = '16900500';
        $this->assertEquals( $first, ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '1' ) );

        // A new address with CJ down: the buyer is asked to try again.
        $error = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX', '2' );
        $this->assertInstanceOf( WP_Error::class, $error );
        $this->assertSame( 'dokan_cj_unavailable', $error->get_error_code() );
    }

    public function test_route_required_fields_are_reported() {
        $this->stock( 'VA', [ 'CN' => 100 ] );

        $quote = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'BR' );

        $this->assertSame( [ 'dutyNo' ], $quote['required'] );
    }

    public function test_split_packages_moves_cj_items_and_rates_are_cj_only() {
        $normal  = $this->factory()->product->create_and_get( [ 'regular_price' => 5 ] );
        $cj      = $this->factory()->product->create_and_get( [ 'regular_price' => 9 ] );
        ( new LinkRepository() )->link( $cj->get_id(), $cj->get_id(), $this->seller_id1, 'VA', 'P1' );
        $package = [
            'seller_id'   => $this->seller_id1,
            'contents'    => [
                'a' => [
					'product_id'   => $normal->get_id(),
					'variation_id' => 0,
					'quantity'     => 1,
					'line_total'   => 5,
					'data'         => $normal,
				],
                'b' => [
					'product_id'   => $cj->get_id(),
					'variation_id' => 0,
					'quantity'     => 1,
					'line_total'   => 9,
					'data'         => $cj,
				],
            ],
            'destination' => [
				'country'  => 'MX',
				'postcode' => '',
			],
        ];

        $split = ( new Checkout() )->split_packages( [ $package ] );

        $this->assertCount( 2, $split );
        $this->assertSame( [ 'a' ], array_keys( $split[0]['contents'] ) );
        $this->assertEquals( 5, $split[0]['contents_cost'] );
        $this->assertTrue( $split[1][ Checkout::PACKAGE_KEY ] );
        $this->assertEquals( 9, $split[1]['contents_cost'] );

        $rates = [
            'flat_rate:1'          => new \WC_Shipping_Rate( 'flat_rate:1', 'Flat', 3, [], 'flat_rate' ),
            Method::ID . ':1'      => new \WC_Shipping_Rate( Method::ID . ':1', 'Standard shipping', 7, [], Method::ID ),
        ];
        $this->assertSame( [ Method::ID . ':1' ], array_keys( ( new Checkout() )->only_cj_rates( $rates, $split[1] ) ) );
        $this->assertCount( 2, ( new Checkout() )->only_cj_rates( $rates, $split[0] ) );
        $this->assertTrue( ( new Checkout() )->skip_pickup( false, $split[1] ) );
    }

    public function test_shipping_goes_to_vendor_on_orders_with_cj_items() {
        $order = wc_create_order();
        $item  = new \WC_Order_Item_Product();
        $item->set_name( 'CJ thing' );
        $item->add_meta_data( '_dokan_cj_vid', 'VA', true );
        $order->add_item( $item );
        $order->save();

        $plain = wc_create_order();

        $checkout = new Checkout();
        $this->assertSame( 'seller', $checkout->vendor_gets_shipping( 'admin', $order->get_id() ) );
        $this->assertSame( 'admin', $checkout->vendor_gets_shipping( 'admin', $plain->get_id() ) );
    }

    public function test_cod_is_hidden_on_the_pay_page_of_an_order_with_cj_items() {
        global $wp;

        $order = wc_create_order();
        $item  = new \WC_Order_Item_Product();
        $item->set_name( 'CJ thing' );
        $item->add_meta_data( '_dokan_cj_vid', 'VA', true );
        $order->add_item( $item );
        $order->save();
        $plain = wc_create_order();

        add_filter( 'woocommerce_is_checkout', '__return_true' );
        $gateways = [
            'cod'  => 'Cash on delivery',
            'bacs' => 'Bank transfer',
        ];
        $checkout = new Checkout();

        $wp->query_vars['order-pay'] = $order->get_id();
        $this->assertSame( [ 'bacs' ], array_keys( $checkout->hide_cod( $gateways ) ) );

        $wp->query_vars['order-pay'] = $plain->get_id();
        $this->assertSame( [ 'cod', 'bacs' ], array_keys( $checkout->hide_cod( $gateways ) ) );

        unset( $wp->query_vars['order-pay'] );
        remove_filter( 'woocommerce_is_checkout', '__return_true' );
    }

    public function test_label_names_warehouse_country_only_when_admin_allows_and_one_group() {
        $quote = [
            'groups' => [ [ 'warehouse' => 'CN' ] ],
        ];

        $this->assertSame( 'Standard shipping', Method::label( $quote ) );

        update_option(
            Settings::OPTION, [
				'enabled'                => 'on',
				'show_warehouse_country' => 'on',
			]
        );
        $this->assertSame( 'Ships from China', Method::label( $quote ) );

        $quote['groups'][] = [ 'warehouse' => 'US' ];
        $this->assertSame( 'Standard shipping', Method::label( $quote ) );
    }

    public function test_cache_key_includes_quantities_and_unreachable_is_cached() {
        $this->stock( 'VA', [ 'CN' => 100 ] );

        ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX' );
        ( new Quote() )->get( $this->items( [ 'VA' => 3 ] ), 'MX' );
        $this->assertCount( 2, $this->requests, 'A different quantity is a different quote' );

        $this->routes = [];
        ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'AQ' );
        ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'AQ' );
        $this->assertCount( 3, $this->requests, 'An unreachable route is not asked again' );
    }

    public function test_numeric_cj_ids_stay_strings_in_groups() {
        ( new VariantRepository() )->save(
            '1234567890', [
				'pid'      => 'P2',
				'sku'      => 'CJ-NUM',
				'cost_usd' => 2,
				'weight_g' => 100,
			]
        );
        $this->stock( '1234567890', [ 'CN' => 10 ] );

        $quote = ( new Quote() )->get( $this->items( [ '1234567890' => 1 ] ), 'MX' );

        $this->assertSame( [ '1234567890' ], $quote['groups'][0]['vids'] );
    }

    public function test_rate_shows_delivery_time_and_notes_but_no_warehouse() {
        $this->stock( 'VA', [ 'CN' => 100 ] );
        $product = $this->factory()->product->create_and_get( [ 'regular_price' => 9 ] );
        ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'VA', 'P1' );

        $method  = new Method();
        $package = [
            'seller_id'            => $this->seller_id1,
            Checkout::PACKAGE_KEY  => true,
            'contents'             => [
                'k' => [
					'product_id'   => $product->get_id(),
					'variation_id' => 0,
					'quantity'     => 1,
					'line_total'   => 9,
					'data'         => $product,
				],
            ],
            'destination'          => [
				'country'  => 'MX',
				'postcode' => '',
			],
        ];
        $method->calculate_shipping( $package );
        $rate = current( $method->rates );

        $this->assertSame( 'Standard shipping', $rate->get_label() );
        $this->assertSame( '4–6 days', $rate->get_delivery_time() );
        $this->assertSame( 'Import duties may apply.', $rate->get_description() );
        $this->assertStringNotContainsString( 'China', $rate->get_description() . $rate->get_label() );
    }

    protected function cj_package( array $coupons = [] ): array {
        // One vendor product per CJ variant: the link table is unique on vendor + variant.
        static $product = null;

        if ( ! $product || ! get_post( $product->get_id() ) ) {
            $product = $this->factory()->product->create_and_get( [ 'regular_price' => 9 ] );
            ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'VA', 'P1' );
        }

        return [
            'seller_id'           => $this->seller_id1,
            Checkout::PACKAGE_KEY => true,
            'applied_coupons'     => $coupons,
            'contents'            => [
                'k' => [
					'product_id'   => $product->get_id(),
					'variation_id' => 0,
					'quantity'     => 1,
					'line_total'   => 9,
					'data'         => $product,
				],
            ],
            'destination'         => [
				'country'  => 'MX',
				'postcode' => '',
			],
        ];
    }

    protected function rates( array $package ): array {
        $method = new Method();
        $method->calculate_shipping( $package );

        return $method->rates;
    }

    public function test_quote_with_import_fees_says_so_instead_of_duties_may_apply() {
        $this->stock( 'VA', [ 'CN' => 100 ] );
        $this->fees = [ 'CN' => 1.2 ];

        $rate = current( $this->rates( $this->cj_package() ) );

        $this->assertEqualsWithDelta( Settings::to_store_currency( 6.64 ), (float) $rate->get_cost(), 0.01, 'The total already includes the fees' );
        $this->assertSame( 'Includes import fees.', $rate->get_description() );

        // A split shipment where one parcel still owes duties shows only the duties note.
        $mixed = [
			'groups'       => [ [ 'vids' => [ 'VA' ] ], [ 'vids' => [ 'VB' ] ] ],
			'cross_border' => true,
			'import_fees'  => true,
			'duties_owed'  => true,
		];
        $this->assertSame( 'May arrive in separate parcels. Import duties may apply.', Method::notes( $mixed ) );
    }

    public function test_only_the_vendors_own_free_shipping_coupon_makes_cj_shipping_free() {
        $this->stock( 'VA', [ 'CN' => 100 ] );
        $coupon = static function ( int $author, array $meta = [] ): string {
            $code = 'cj-free-' . wp_generate_password( 6, false );
            $id   = wp_insert_post(
                [
					'post_type'   => 'shop_coupon',
					'post_status' => 'publish',
					'post_title'  => $code,
					'post_author' => $author,
				]
            );
            update_post_meta( $id, 'free_shipping', 'yes' );
            foreach ( $meta as $key => $value ) {
                update_post_meta( $id, $key, $value );
            }

            return $code;
        };

        $own   = $coupon( $this->seller_id1 );
        $other = $coupon( $this->seller_id2 );
        $admin = $coupon( $this->admin_id );
        $given = $coupon( $this->seller_id1, [ 'admin_coupons_enabled_for_vendor' => 'yes' ] );
        // Pro saves 'no' when the admin edits a vendor's coupon in WP admin; it stays the vendor's.
        $edited = $coupon(
            $this->seller_id1, [
				'admin_coupons_enabled_for_vendor' => 'no',
				'is_admin_coupon'                  => 'no',
			]
        );

        $this->assertEquals( 0, current( $this->rates( $this->cj_package( [ $own ] ) ) )->get_cost() );
        $this->assertEquals( 0, current( $this->rates( $this->cj_package( [ $edited ] ) ) )->get_cost() );
        $this->assertGreaterThan( 0, current( $this->rates( $this->cj_package( [ $other ] ) ) )->get_cost() );
        $this->assertGreaterThan( 0, current( $this->rates( $this->cj_package( [ $admin ] ) ) )->get_cost() );
        $this->assertGreaterThan( 0, current( $this->rates( $this->cj_package( [ $given ] ) ) )->get_cost() );
    }

    public function test_free_shipping_coupon_leaves_only_the_extra_for_faster_shipping() {
        $this->stock(
            'VA', [
				'CN' => 100,
				'US' => 10,
			]
        );
        $this->routes = [
            'CN' => [ 7.14, '4-6' ],
            'US' => [ 4.20, '3-7' ],
        ];
        update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), [ 'warehouse_choice' => 'buyer' ] ) );

        $id = wp_insert_post(
            [
				'post_type'   => 'shop_coupon',
				'post_status' => 'publish',
				'post_title'  => 'cj-free-faster',
				'post_author' => $this->seller_id1,
			]
        );
        update_post_meta( $id, 'free_shipping', 'yes' );

        $rates = array_values( $this->rates( $this->cj_package( [ 'cj-free-faster' ] ) ) );

        $this->assertCount( 2, $rates );
        $this->assertEquals( 0, $rates[0]->get_cost() );
        $this->assertEqualsWithDelta( Settings::to_store_currency( 7.14 - 4.20 ), (float) $rates[1]->get_cost(), 0.01 );
    }

    public function test_missing_address_is_not_reported_as_a_cart_problem() {
        $this->assertSame( 'dokan_cj_no_address', ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), '' )->get_error_code() );

        $product = $this->factory()->product->create_and_get( [ 'regular_price' => 9 ] );
        ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'VA', 'P1' );

        WC()->shipping()->packages = [
            [
                'seller_id'           => $this->seller_id1,
                Checkout::PACKAGE_KEY => true,
                'rates'               => [],
                'contents'            => [
                    'k' => [
                        'product_id'   => $product->get_id(),
                        'variation_id' => 0,
                        'quantity'     => 1,
                        'data'         => $product,
                    ],
                ],
                'destination'         => [
                    'country'  => '',
                    'postcode' => '',
                ],
            ],
        ];

        $this->assertSame( [], Checkout::missing_rate_messages() );

        WC()->shipping()->packages[0]['destination']['country'] = 'DE';
        $this->assertCount( 1, Checkout::missing_rate_messages(), 'A real block is still reported' );
    }

    public function test_blocked_cart_notice_waits_for_the_checkout_refresh() {
        $product = $this->factory()->product->create_and_get( [ 'regular_price' => 9 ] );
        ( new LinkRepository() )->link( $product->get_id(), $product->get_id(), $this->seller_id1, 'VA', 'P1' );
        WC()->cart->set_cart_contents(
            [
                'k' => [
                    'product_id'   => $product->get_id(),
                    'variation_id' => 0,
                    'quantity'     => 1,
                    'data'         => $product,
                ],
            ]
        );
        WC()->shipping()->packages = [
            [
                'seller_id'           => $this->seller_id1,
                Checkout::PACKAGE_KEY => true,
                'rates'               => [],
                'contents'            => WC()->cart->get_cart(),
                'destination'         => [
                    'country'  => 'DE',
                    'postcode' => '10115',
                ],
            ],
        ];
        wc_clear_notices();

        // A plain checkout page load: no notice, or WooCommerce hides the form.
        add_filter( 'woocommerce_is_checkout', '__return_true' );
        ( new Checkout() )->explain_missing_rates();
        $this->assertSame( 0, wc_notice_count( 'error' ) );

        add_filter( 'wp_doing_ajax', '__return_true' );
        ( new Checkout() )->explain_missing_rates();
        remove_filter( 'wp_doing_ajax', '__return_true' );
        remove_filter( 'woocommerce_is_checkout', '__return_true' );
        $this->assertSame( 1, wc_notice_count( 'error' ) );

        wc_clear_notices();
        WC()->cart->empty_cart();
    }

    public function test_cj_items_cannot_be_ordered_when_woocommerce_skips_shipping() {
        $cj    = $this->factory()->product->create_and_get( [ 'regular_price' => 9, 'name' => 'Walnut Case' ] );
        $plain = $this->factory()->product->create_and_get( [ 'regular_price' => 5 ] );
        ( new LinkRepository() )->link( $cj->get_id(), $cj->get_id(), $this->seller_id1, 'VA', 'P1' );
        $line = static fn( $product ) => [
            'product_id'   => $product->get_id(),
            'variation_id' => 0,
            'quantity'     => 1,
            'data'         => $product,
        ];

        // Like a store with no shipping method: WooCommerce says the cart needs no shipping.
        update_option( 'woocommerce_ship_to_countries', 'disabled' );

        WC()->cart->set_cart_contents( [ 'p' => $line( $plain ) ] );
        $this->assertFalse( Checkout::shipping_skipped(), 'Carts without CJ items are left alone' );

        WC()->cart->set_cart_contents( [ 'p' => $line( $plain ), 'c' => $line( $cj ) ] );
        $this->assertTrue( Checkout::shipping_skipped() );
        $message = "Walnut Case can't be shipped right now. Remove this item to continue.";
        $this->assertSame( [ 'dokan_cj_skipped' => $message ], Checkout::missing_rate_messages() );

        $errors = new WP_Error();
        ( new Checkout() )->validate( [], $errors );
        $this->assertSame( [ $message ], $errors->get_error_messages( 'dokan_cj_shipping' ) );

        try {
            ( new Checkout() )->validate_store_api( wc_create_order(), new \WP_REST_Request() );
            $this->fail( 'The block checkout must refuse the order' );
        } catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e ) {
            $this->assertSame( 'dokan_cj_shipping', $e->getErrorCode() );
        }

        update_option( 'woocommerce_ship_to_countries', '' );
        WC()->cart->empty_cart();
    }

    public function test_cj_item_left_out_of_every_package_cannot_be_ordered() {
        $cj    = $this->factory()->product->create_and_get( [ 'regular_price' => 9, 'name' => 'Walnut Case' ] );
        $plain = $this->factory()->product->create_and_get( [ 'regular_price' => 5, 'name' => 'Mug' ] );
        ( new LinkRepository() )->link( $cj->get_id(), $cj->get_id(), $this->seller_id1, 'VA', 'P1' );
        $line = static fn( $product ) => [
            'product_id'   => $product->get_id(),
            'variation_id' => 0,
            'quantity'     => 1,
            'data'         => $product,
        ];

        // Shipping is set up, so the cart needs shipping.
        $zone = new \WC_Shipping_Zone();
        $zone->set_zone_name( 'Everywhere' );
        $zone->save();
        $zone->add_shipping_method( 'flat_rate' );
        \WC_Cache_Helper::get_transient_version( 'shipping', true );

        WC()->cart->set_cart_contents( [ 'p' => $line( $plain ), 'c' => $line( $cj ) ] );
        $this->assertTrue( WC()->cart->needs_shipping() );

        // Like Pro's "This product does not need shipping": only the mug is packed.
        WC()->shipping()->packages = [ [ 'contents' => [ 'p' => $line( $plain ) ] ] ];
        $this->assertTrue( Checkout::shipping_skipped() );
        $this->assertSame( "Walnut Case can't be shipped right now. Remove this item to continue.", Checkout::shipping_skipped_message(), 'Names only the left-out CJ item' );

        WC()->shipping()->packages[] = [ Checkout::PACKAGE_KEY => true, 'contents' => [ 'c' => $line( $cj ) ] ];
        $this->assertFalse( Checkout::shipping_skipped(), 'Packed CJ items are fine' );

        WC()->shipping()->packages = [];
        $this->assertFalse( Checkout::shipping_skipped(), 'No packages worked out yet: no guess' );

        WC()->cart->empty_cart();
        $zone->delete();
    }

    public function test_tax_id_label_never_says_optional() {
        $checkout = new Checkout();
        $html     = '<label for="x">Tax ID (needed for customs in some countries)&nbsp;<span class="optional">(optional)</span></label>';

        $this->assertSame( '<label for="x">Tax ID (needed for customs in some countries)</label>', $checkout->tax_id_not_optional( $html, Checkout::TAX_ID_KEY ) );
        $this->assertSame( $html, $checkout->tax_id_not_optional( $html, 'billing_company' ), 'Other fields keep it' );
    }

    public function test_country_or_method_cj_does_not_cover_still_ships_and_tells_the_buyer() {
        $this->stock( 'VA', [ 'CN' => 100 ] );

        $covered = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'MX' );
        $country = ( new Quote() )->get( $this->items( [ 'VA' => 1 ] ), 'KE' );

        $this->assertSame( '', $covered['no_cover'] );
        $this->assertSame( 'country', $country['no_cover'], 'Kenya is on CJ\'s no-dispute list but still ships' );
        $this->assertStringContainsString( 'Returns aren\'t available for this item when shipped to your country.', Method::notes( $country ) );
        $this->assertStringNotContainsString( 'Returns', Method::notes( $covered ) );

        add_filter( 'dokan_cj_no_cover_methods', fn() => [ 'recommended cn' ] );
        $method = ( new Quote() )->get( $this->items( [ 'VA' => 2 ] ), 'MX' );

        $this->assertSame( 'method', $method['no_cover'], 'Method names match whatever their case' );
        $this->assertStringContainsString( 'Returns aren\'t available for this item.', Method::notes( $method ) );
        $this->assertStringNotContainsString( 'your country', Method::notes( $method ) );
        $this->assertStringNotContainsString( 'CJ', Method::notes( $method ) );
    }
}

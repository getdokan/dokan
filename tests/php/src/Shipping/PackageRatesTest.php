<?php

namespace WeDevs\Dokan\Test\Shipping;

use WC_Cache_Helper;
use WC_Shipping_Zone;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * Shipping rates of the per-vendor cart packages.
 *
 * @group shipping
 */
class PackageRatesTest extends DokanTestCase {

    /**
     * First vendor's product, 20.00.
     *
     * @var int
     */
    protected $product_id1;

    /**
     * Second vendor's product, 35.00.
     *
     * @var int
     */
    protected $product_id2;

    /**
     * Set up one zone with a flat rate and free shipping from 50.00.
     *
     * @return void
     */
    public function set_up() {
        parent::set_up();

        $this->product_id1 = $this->create_product( $this->seller_id1, '20' );
        $this->product_id2 = $this->create_product( $this->seller_id2, '35' );

        $zone = new WC_Shipping_Zone();
        $zone->set_zone_name( 'United States' );
        $zone->add_location( 'US', 'country' );
        $zone->save();
        $zone->add_shipping_method( 'flat_rate' );

        $instance_id = $zone->add_shipping_method( 'free_shipping' );
        update_option(
            "woocommerce_free_shipping_{$instance_id}_settings",
            [
                'title'      => 'Free shipping',
                'requires'   => 'min_amount',
                'min_amount' => '50',
            ]
        );

        wc_load_cart();
        WC()->cart->empty_cart();
        WC()->customer->set_shipping_location( 'US', 'NY', '10001', 'New York' );
        WC()->customer->set_calculated_shipping( true );
    }

    /**
     * Empty the cart, it lives in memory and outlasts the DB rollback.
     *
     * @return void
     */
    public function tear_down() {
        WC()->cart->empty_cart();
        WC()->shipping()->reset_shipping();

        parent::tear_down();
    }

    /**
     * Free shipping is judged on the whole cart, so it must reach the first vendor's package too.
     *
     * @return void
     */
    public function test_every_package_offers_free_shipping_when_another_vendors_product_reaches_the_minimum() {
        WC()->cart->add_to_cart( $this->product_id1 );
        $this->assertSame( [ $this->seller_id1 => [ 'flat_rate' ] ], $this->get_rates_by_seller() );

        WC()->cart->add_to_cart( $this->product_id2 );
        $this->assertSame(
            [
                $this->seller_id1 => [ 'flat_rate', 'free_shipping' ],
                $this->seller_id2 => [ 'flat_rate', 'free_shipping' ],
            ],
            $this->get_rates_by_seller()
        );
    }

    /**
     * Free shipping must go away when another vendor's product leaves the cart.
     *
     * @return void
     */
    public function test_free_shipping_is_withdrawn_when_removing_another_vendors_product_drops_below_the_minimum() {
        WC()->cart->add_to_cart( $this->product_id1 );
        $second_item = WC()->cart->add_to_cart( $this->product_id2 );

        // Forget the rates saved while the cart was being filled, so both packages start with free shipping.
        WC_Cache_Helper::get_transient_version( 'shipping', true );
        $this->assertSame( [ 'flat_rate', 'free_shipping' ], $this->get_rates_by_seller()[ $this->seller_id1 ] );

        WC()->cart->remove_cart_item( $second_item );
        $this->assertSame( [ $this->seller_id1 => [ 'flat_rate' ] ], $this->get_rates_by_seller() );
    }

    /**
     * Create a vendor's product.
     *
     * @param int    $seller_id Vendor ID.
     * @param string $price     Price.
     *
     * @return int
     */
    protected function create_product( int $seller_id, string $price ): int {
        return $this->factory()->product->set_seller_id( $seller_id )->create(
            [
                'regular_price' => $price,
                'price'         => $price,
            ]
        );
    }

    /**
     * Recalculate the cart and get the shipping methods offered to each vendor's package.
     *
     * @return array<int, string[]>
     */
    protected function get_rates_by_seller(): array {
        WC()->cart->calculate_totals();

        $rates = [];

        foreach ( WC()->shipping()->get_packages() as $package ) {
            $methods = array_map(
                function ( $rate ) {
                    return $rate->get_method_id();
                },
                array_values( $package['rates'] )
            );
            sort( $methods );

            $rates[ (int) $package['seller_id'] ] = $methods;
        }

        ksort( $rates );

        return $rates;
    }
}

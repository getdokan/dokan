<?php

namespace WeDevs\Dokan\Test\Admin\ProPreview;

use WeDevs\Dokan\Admin\ProPreview\Catalog;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group pro-preview
 *
 * @covers \WeDevs\Dokan\Admin\ProPreview\Catalog
 */
class CatalogTest extends DokanTestCase {

    protected $is_unit_test = true;

    /**
     * Store currency for the test.
     *
     * @var string
     */
    private $currency = 'USD';

    public function set_up() {
        parent::set_up();

        add_filter( 'woocommerce_currency', [ $this, 'get_currency' ] );
    }

    public function tear_down() {
        remove_filter( 'woocommerce_currency', [ $this, 'get_currency' ] );

        parent::tear_down();
    }

    public function get_currency(): string {
        return $this->currency;
    }

    /**
     * @dataProvider get_currencies
     */
    public function test_the_payment_service_that_fits_the_currency_comes_first( string $currency, string $first, string $second ): void {
        $this->currency = $currency;

        $methods = Catalog::payout_methods();
        $payouts = current( wp_list_filter( Catalog::features(), [ 'id' => 'automatic_vendor_payouts' ] ) );

        $this->assertCount( 5, $methods );
        $this->assertSame( [ $first, $second ], [ $methods[0]['name'], $methods[1]['name'] ] );
        $this->assertSame( "Pay vendors automatically through {$first}, {$second} and 3 more.", $payouts['description'] );
    }

    public function get_currencies(): array {
        return [
            'US dollar'      => [ 'USD', 'Stripe', 'PayPal' ],
            'Indian rupee'   => [ 'INR', 'Razorpay', 'Stripe' ],
            'Nigerian naira' => [ 'NGN', 'Paystack', 'Stripe' ],
        ];
    }

    public function test_feature_ids_are_unique(): void {
        $ids = wp_list_pluck( Catalog::features(), 'id' );

        $this->assertSame( $ids, array_unique( $ids ) );
    }

    public function test_every_bundled_file_a_feature_names_exists(): void {
        $images = DOKAN_DIR . '/assets/images/pro-preview/';
        $items  = array_merge( Catalog::features(), array_values( Catalog::menu_items() ) );

        foreach ( $items as $item ) {
            if ( isset( $item['icon'] ) ) {
                $this->assertFileExists( $images . 'icons/' . $item['icon'] . '.svg' );
            }

            if ( isset( $item['animation'] ) ) {
                $this->assertFileExists( $images . 'animations/' . $item['animation'][0] . '.svg' );
            }

            if ( isset( $item['video'] ) ) {
                $this->assertFileExists( $images . 'videos/' . $item['video'][0] . '.webp' );
            }

            if ( isset( $item['picture'] ) ) {
                $this->assertFileExists( $images . 'pictures/' . $item['picture'] . '.svg' );
            }
        }
    }
}

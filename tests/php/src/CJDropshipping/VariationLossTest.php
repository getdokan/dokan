<?php

namespace WeDevs\Dokan\Test\CJDropshipping;

use WeDevs\Dokan\CJDropshipping\Data\LinkRepository;
use WeDevs\Dokan\CJDropshipping\Data\Schema;
use WeDevs\Dokan\CJDropshipping\Data\VariantRepository;
use WeDevs\Dokan\CJDropshipping\Product\Drafts;
use WeDevs\Dokan\CJDropshipping\Product\Hooks;
use WeDevs\Dokan\CJDropshipping\Settings;
use WeDevs\Dokan\CJDropshipping\Sync\Synchronizer;
use WeDevs\Dokan\CJDropshipping\Vendor\Alerts;
use WeDevs\Dokan\Test\DokanTestCase;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * A losing variation is switched off; the parent stays on sale and the list shows how many are off.
 *
 * @since DOKAN_SINCE
 *
 * @group cj-dropshipping
 */
class VariationLossTest extends DokanTestCase {

    public function test_losing_variation_is_switched_off_and_flagged_on_its_parent() {
        Schema::install();
        add_filter( 'dokan_cj_email_vendor_alerts', '__return_false' );
        add_filter( 'woocommerce_currency', fn() => 'USD' );
        update_option( Settings::OPTION, [ 'enabled' => 'on' ] );
        delete_user_meta( $this->seller_id1, Alerts::META );

        $parent = new WC_Product_Variable();
        $parent->set_name( 'CJ case' );
        $parent_id = $parent->save();
        wp_update_post(
            [
                'ID'          => $parent_id,
                'post_author' => $this->seller_id1,
                'post_status' => 'publish',
            ]
        );

        $links    = new LinkRepository();
        $variants = new VariantRepository();
        $ids      = [];

        // V1 sells below CJ's $2 cost; V2 is fine.
        foreach ( [
            'V1' => '1',
            'V2' => '100',
        ] as $vid => $price ) {
            $variation = new WC_Product_Variation();
            $variation->set_parent_id( $parent_id );
            $variation->set_regular_price( $price );
            $variation->set_status( 'publish' );
            $ids[ $vid ] = $variation->save();
            $links->link( $ids[ $vid ], $parent_id, $this->seller_id1, $vid, 'P1' );
            $variants->save(
                $vid, [
					'pid' => 'P1',
					'cost_usd' => 2,
				]
            );
        }

        ( new Synchronizer() )->recheck_losses( 0 );

        $this->assertSame( 'private', get_post_status( $ids['V1'] ) );
        $this->assertSame( 'loss', get_post_meta( $ids['V1'], Drafts::DRAFT_REASON_META, true ) );
        $this->assertSame( 'publish', get_post_status( $ids['V2'] ) );
        $this->assertSame( 'publish', get_post_status( $parent_id ) );
        $this->assertStringContainsString( 'this variation was switched off', Alerts::all( $this->seller_id1 )[ 'loss:' . $parent_id ]['message'] );

        $response = ( new Hooks() )->add_rest_flags( new \WP_REST_Response( [] ), wc_get_product( $parent_id ) );

        $this->assertSame( 1, $response->get_data()['dokan_cj']['variations_off'] );
        $this->assertSame( '', $response->get_data()['dokan_cj']['off_sale_reason'] );
    }
}

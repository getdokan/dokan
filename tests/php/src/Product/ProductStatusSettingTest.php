<?php

namespace WeDevs\Dokan\Test\Product;

use WeDevs\Dokan\Admin\Settings\Schema\SettingsSchema;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The store-wide Product Status and Category Selection settings, moved from Dokan Pro (getdokan/dokan-pro#6507).
 *
 * @since DOKAN_SINCE
 *
 * @group dokan-product-settings
 */
class ProductStatusSettingTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();

        // Seller 1 has no Direct Publishing; seller 2 has it.
        update_user_meta( $this->seller_id1, 'dokan_publishing', 'no' );
        update_user_meta( $this->seller_id2, 'dokan_publishing', 'yes' );
    }

    public function test_default_status_follows_the_setting_unless_the_vendor_has_direct_publishing() {
        // Never saved: products of a vendor without Direct Publishing wait for review, as before.
        $this->assertSame( 'pending', dokan_get_default_product_status( $this->seller_id1 ) );
        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id2 ) );

        $this->set_product_status_setting( 'publish' );

        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id1 ) );
        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id2 ) );

        $this->set_product_status_setting( 'pending' );

        $this->assertSame( 'pending', dokan_get_default_product_status( $this->seller_id1 ) );
        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id2 ) );
    }

    public function test_a_vendor_is_offered_published_only_when_their_products_go_live_without_review() {
        $product_id = $this->factory()->post->create(
            [
                'post_type'   => 'product',
                'post_status' => 'draft',
                'post_author' => $this->seller_id1,
            ]
        );

        wp_set_object_terms( $product_id, 'simple', 'product_type' );
        wp_set_current_user( $this->seller_id1 );

        $this->assertSame( [ 'draft', 'pending' ], array_keys( dokan_get_available_post_status( $product_id ) ) );

        $this->set_product_status_setting( 'publish' );

        $this->assertEqualsCanonicalizing( [ 'draft', 'publish' ], array_keys( dokan_get_available_post_status( $product_id ) ) );
    }

    public function test_each_setting_has_one_field_when_dokan_pro_registers_it_too() {
        $pro_fields = static function ( $elements ) {
            foreach ( [ 'product_status', 'vendor_product_category_selection_mode' ] as $id ) {
                $elements[] = [
                    'id'         => $id,
                    'type'       => 'field',
                    'variant'    => 'radio_capsule',
                    'section_id' => 'vendor_capabilities',
                    'title'      => 'Field registered by Dokan Pro',
                ];
            }

            return $elements;
        };

        add_filter( 'dokan_get_admin_settings_schema', $pro_fields );

        $fields = array_filter(
            SettingsSchema::get_schema(),
            static function ( $element ) {
                return 'field' === ( $element['type'] ?? '' ) && in_array( $element['id'] ?? '', [ 'product_status', 'vendor_product_category_selection_mode' ], true );
            }
        );

        remove_filter( 'dokan_get_admin_settings_schema', $pro_fields );

        $this->assertCount( 2, $fields );
        $this->assertNotContains( 'Field registered by Dokan Pro', array_column( $fields, 'title' ) );
        $this->assertSame(
            [
                'product_status'                         => [
                    'option' => 'dokan_selling',
                    'field'  => 'product_status',
                ],
                'vendor_product_category_selection_mode' => [
                    'option' => 'dokan_selling',
                    'field'  => 'product_category_style',
                ],
            ],
            array_column( $fields, 'legacy_key', 'id' )
        );
    }

    /**
     * Set the store-wide Product Status setting.
     *
     * @param string $status Either 'publish' or 'pending'.
     *
     * @return void
     */
    private function set_product_status_setting( string $status ): void {
        $settings                   = get_option( 'dokan_selling', [] );
        $settings['product_status'] = $status;

        update_option( 'dokan_selling', $settings );
    }
}

<?php

namespace WeDevs\Dokan\Test\Product;

use WeDevs\Dokan\Admin\Settings;
use WeDevs\Dokan\Admin\Settings\Schema\DuplicateFieldRemover;
use WeDevs\Dokan\Admin\Settings\Schema\SettingsSchema;
use WeDevs\Dokan\ProductCategory\Helper;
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

        $this->set_selling_option( 'product_status', 'publish' );

        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id1 ) );
        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id2 ) );

        $this->set_selling_option( 'product_status', 'pending' );

        $this->assertSame( 'pending', dokan_get_default_product_status( $this->seller_id1 ) );
        $this->assertSame( 'publish', dokan_get_default_product_status( $this->seller_id2 ) );
    }

    public function test_a_later_filter_still_decides_the_default_status() {
        $this->set_selling_option( 'product_status', 'publish' );

        // An add-on that holds every product for review must keep working with the setting at Published.
        add_filter( 'dokan_get_default_product_status', [ $this, 'hold_for_review' ], 20 );

        $this->assertSame( 'pending', dokan_get_default_product_status( $this->seller_id1 ) );

        remove_filter( 'dokan_get_default_product_status', [ $this, 'hold_for_review' ], 20 );
    }

    public function test_a_product_from_the_quick_create_form_takes_the_status_the_setting_gives() {
        wp_set_current_user( $this->seller_id1 );

        $this->assertSame( 'pending', get_post_status( $this->quick_create_product() ) );

        $this->set_selling_option( 'product_status', 'publish' );

        $this->assertSame( 'publish', get_post_status( $this->quick_create_product() ) );
    }

    public function test_a_vendor_is_offered_published_only_when_their_products_go_live_without_review() {
        $product_id = $this->create_product( $this->seller_id1, 'draft' );

        wp_set_current_user( $this->seller_id1 );

        $this->assertEqualsCanonicalizing( [ 'draft', 'pending' ], array_keys( dokan_get_available_post_status( $product_id ) ) );

        $this->set_selling_option( 'product_status', 'publish' );

        $this->assertEqualsCanonicalizing( [ 'draft', 'publish' ], array_keys( dokan_get_available_post_status( $product_id ) ) );
    }

    public function test_a_product_waiting_for_review_can_stay_there_or_be_published() {
        $product_id = $this->create_product( $this->seller_id1, 'pending' );

        wp_set_current_user( $this->seller_id1 );
        $this->set_selling_option( 'product_status', 'publish' );

        $this->assertEqualsCanonicalizing( [ 'draft', 'pending', 'publish' ], array_keys( dokan_get_available_post_status( $product_id ) ) );
    }

    public function test_a_vendor_with_direct_publishing_is_offered_published_at_either_setting() {
        $product_id = $this->create_product( $this->seller_id2, 'draft' );

        wp_set_current_user( $this->seller_id2 );

        $this->assertEqualsCanonicalizing( [ 'draft', 'publish' ], array_keys( dokan_get_available_post_status( $product_id ) ) );

        $this->set_selling_option( 'product_status', 'publish' );

        $this->assertEqualsCanonicalizing( [ 'draft', 'publish' ], array_keys( dokan_get_available_post_status( $product_id ) ) );
    }

    public function test_the_vendor_who_owns_the_product_decides_the_offered_statuses() {
        // Vendor staff edit their vendor's products, so the product's vendor counts, not the logged-in user.
        $product_id = $this->create_product( $this->seller_id2, 'draft' );

        wp_set_current_user( $this->seller_id1 );

        $this->assertEqualsCanonicalizing( [ 'draft', 'publish' ], array_keys( dokan_get_available_post_status( $product_id ) ) );
    }

    public function test_offered_statuses_stay_as_they_are_without_a_product() {
        wp_set_current_user( $this->seller_id1 );
        $this->set_selling_option( 'product_status', 'publish' );

        $this->assertEqualsCanonicalizing( [ 'draft', 'pending' ], array_keys( dokan_get_available_post_status() ) );
    }

    public function test_category_selection_follows_the_setting() {
        // Never saved: one category per product, as before.
        $this->assertTrue( Helper::product_category_selection_is_single() );
        $this->assertStringNotContainsString( 'dokan-single-cat-add-btn', $this->render_category_picker() );

        $this->set_selling_option( 'product_category_style', 'multiple' );

        // The "+ Add new category" button must show without Dokan Pro.
        $this->assertFalse( Helper::product_category_selection_is_single() );
        $this->assertStringContainsString( 'dokan-single-cat-add-btn', $this->render_category_picker() );
    }

    public function test_both_settings_are_on_the_legacy_settings_screen() {
        $fields = ( new Settings() )->get_settings_fields()['dokan_selling'];

        $this->assertSame( 'pending', $fields['product_status']['default'] );
        $this->assertSame( [ 'publish', 'pending' ], array_keys( $fields['product_status']['options'] ) );
        $this->assertSame( 'single', $fields['product_category_style']['default'] );
        $this->assertSame( [ 'single', 'multiple' ], array_keys( $fields['product_category_style']['options'] ) );
    }

    public function test_each_setting_has_one_field_without_dokan_pro() {
        $this->assertCount( 2, $this->get_setting_fields() );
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

        $fields = $this->get_setting_fields();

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

    public function test_only_a_repeated_copy_of_the_two_fields_is_removed() {
        $elements = [
            [
                'id'    => 'product_status',
                'type'  => 'field',
                'title' => 'First',
            ],
            // A section may share a field's id, and other repeated ids are not this class's business.
            [
                'id'   => 'product_status',
                'type' => 'section',
            ],
            [
                'id'   => 'another_field',
                'type' => 'field',
            ],
            [
                'id'   => 'another_field',
                'type' => 'field',
            ],
            [
                'id'    => 'product_status',
                'type'  => 'field',
                'title' => 'Second',
            ],
        ];

        $this->assertSame(
            array_slice( $elements, 0, 4 ),
            ( new DuplicateFieldRemover() )->remove_duplicate_fields( $elements )
        );
    }

    /**
     * Filter callback of an add-on that sends every product to review.
     *
     * @return string
     */
    public function hold_for_review(): string {
        return 'pending';
    }

    /**
     * Set one option of the Selling Options section.
     *
     * @param string $key   Option key inside `dokan_selling`.
     * @param string $value Value to store.
     *
     * @return void
     */
    private function set_selling_option( string $key, string $value ): void {
        $settings         = get_option( 'dokan_selling', [] );
        $settings[ $key ] = $value;

        update_option( 'dokan_selling', $settings );
    }

    /**
     * Create a product owned by a vendor.
     *
     * @param int    $vendor_id Vendor who owns the product.
     * @param string $status    Product status.
     *
     * @return int
     */
    private function create_product( int $vendor_id, string $status ): int {
        return $this->factory()->product->set_seller_id( $vendor_id )->create( [ 'status' => $status ] );
    }

    /**
     * Create a product the way the quick-create form does, without sending a status.
     *
     * @return int
     */
    private function quick_create_product(): int {
        return (int) dokan_save_product(
            [
                'post_title'         => 'Quick create',
                'chosen_product_cat' => [ $this->factory()->term->create( [ 'taxonomy' => 'product_cat' ] ) ],
            ]
        );
    }

    /**
     * Render the category picker of the classic product form.
     *
     * @return string
     */
    private function render_category_picker(): string {
        ob_start();
        dokan_get_template_part( 'products/dokan-category-header-ui', '', array_merge( Helper::get_saved_products_category(), [ 'from' => 'new_product' ] ) );

        return ob_get_clean();
    }

    /**
     * Get the Product Status and Category Selection fields from the settings schema.
     *
     * @return array
     */
    private function get_setting_fields(): array {
        return array_filter(
            SettingsSchema::get_schema(),
            static function ( $element ) {
                return 'field' === ( $element['type'] ?? '' ) && in_array( $element['id'] ?? '', [ 'product_status', 'vendor_product_category_selection_mode' ], true );
            }
        );
    }
}

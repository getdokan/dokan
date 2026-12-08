<?php
/**
 * Dokan Dashboard Product Attribute and Variation Template
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 *
 * @var int   $post_id              Product ID.
 * @var array $attribute_taxonomies Attribute taxonomies the Store Admin has predefined.
 *
 * @package dokan
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="dokan-attribute-variation-options dokan-edit-row dokan-clearfix hide_if_external">
    <div class="dokan-section-heading" data-togglehandler="dokan_attribute_variation_options">
        <h2><i class="far fa-list-alt" aria-hidden="true"></i> <?php esc_html_e( 'Attribute', 'dokan-lite' ); ?><span class="show_if_variable show_if_variable-subscription"><?php esc_html_e( ' and Variation', 'dokan-lite' ); ?></span></h2>
        <p class="show_if_variable show_if_variable-subscription"><?php esc_html_e( 'Manage attributes and variations for this variable product.', 'dokan-lite' ); ?></p>
        <p class="show_if_simple show_if_subscription show_if_grouped"><?php esc_html_e( 'Manage attributes for this simple product.', 'dokan-lite' ); ?></p>

        <a href="#" class="dokan-section-toggle">
            <i class="fas fa-sort-down fa-flip-vertical" aria-hidden="true"></i>
        </a>

        <div class="dokan-clearfix"></div>
    </div>
    <div class="dokan-section-content">
        <div class="dokan-product-attribute-wrapper show_if_simple show_if_subscription show_if_variable show_if_subscription show_if_variable-subscription show_if_grouped">

            <ul class="dokan-attribute-option-list">
                <?php
                global $wc_product_attributes;

                // Keep only array rows: the meta is vendor-writable, and anything else is not an attribute.
                $attributes = array_filter( (array) get_post_meta( $post_id, '_product_attributes', true ), 'is_array' );

                if ( ! empty( $attributes ) ) {
                    $attribute_keys  = array_keys( $attributes );
                    $attribute_total = count( $attribute_keys );

                    for ( $i = 0; $i < $attribute_total; $i++ ) {
                        $attribute     = $attributes[ $attribute_keys[ $i ] ];
                        $position      = empty( $attribute['position'] ) ? 0 : absint( $attribute['position'] );
                        $taxonomy_name = '';
                        $metabox_class = [];

                        if ( ! empty( $attribute['is_taxonomy'] ) ) {
                            $taxonomy_name = $attribute['name'];

                            if ( ! taxonomy_exists( $taxonomy_name ) ) {
                                continue;
                            }

                            $attribute_taxonomy = $wc_product_attributes[ $taxonomy_name ];
                            $metabox_class[]    = 'taxonomy';
                            $metabox_class[]    = $taxonomy_name;
                            $attribute_label    = wc_attribute_label( $taxonomy_name );
                        } else {
                            $attribute_taxonomy = null;
                            $attribute_label    = apply_filters( 'woocommerce_attribute_label', $attribute['name'], $attribute['name'], false ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                        }

                        dokan_get_template_part(
                            'products/edit/html-product-attribute', '', [
                                'thepostid'          => $post_id,
                                'taxonomy'           => $taxonomy_name,
                                'attribute_taxonomy' => $attribute_taxonomy,
                                'attribute_label'    => $attribute_label,
                                'attribute'          => $attribute,
                                'metabox_class'      => $metabox_class,
                                'position'           => $position,
                                'i'                  => $i,
                            ]
                        );
                    }
                }
                ?>
            </ul>

            <div class="dokan-attribute-type">
                <select name="predefined_attribute" id="predefined_attribute" class="dokan-w5 dokan-form-control dokan_attribute_taxonomy" data-predefined_attr='<?php echo esc_attr( wp_json_encode( $attribute_taxonomies ) ); ?>'>
                    <option value=""><?php esc_html_e( 'Custom Attribute', 'dokan-lite' ); ?></option>
                    <?php
                    if ( ! empty( $attribute_taxonomies ) ) {
                        foreach ( $attribute_taxonomies as $attribute_taxonomy ) {
                            echo '<option value="' . esc_attr( wc_attribute_taxonomy_name( $attribute_taxonomy->attribute_name ) ) . '">' . esc_html( wc_attribute_label( 'pa_' . $attribute_taxonomy->attribute_name ) ) . '</option>';
                        }
                    }
                    ?>
                </select>
                <a href="#" class="dokan-btn dokan-btn-default add_new_attribute"><?php esc_html_e( 'Add attribute', 'dokan-lite' ); ?></a>
                <a href="#" class="dokan-btn dokan-btn-default dokan-btn-theme dokan-save-attribute"><?php esc_html_e( 'Save attribute', 'dokan-lite' ); ?></a>
                <span class="dokan-spinner dokan-attribute-spinner dokan-hide"></span>
            </div>
        </div>

        <div class="dokan-product-variation-wrapper show_if_variable show_if_variable-subscription">
            <?php dokan_product_output_variations(); ?>
        </div>
    </div>
</div>

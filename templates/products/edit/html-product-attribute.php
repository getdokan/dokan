<?php
/**
 * Dokan Dashboard Product Attribute Row Template
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 *
 * @var int           $thepostid          Product ID, 0 for a row that is not saved yet.
 * @var string        $taxonomy           Attribute taxonomy, empty for a custom attribute.
 * @var stdClass|null $attribute_taxonomy Attribute taxonomy data, null for a custom attribute.
 * @var string        $attribute_label    Attribute label.
 * @var array         $attribute          Attribute data.
 * @var string[]      $metabox_class      CSS classes of the row.
 * @var int           $position           Attribute position.
 * @var int           $i                  Row index.
 *
 * @package dokan
 */

defined( 'ABSPATH' ) || exit;
?>
<li class="product-attribute-list <?php echo esc_attr( implode( ' ', $metabox_class ) ); ?>" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
    <div class="dokan-product-attribute-heading">
        <span><i class="fas fa-bars" aria-hidden="true"></i>&nbsp;&nbsp;<strong><?php echo ! empty( $attribute_label ) ? esc_html( $attribute_label ) : esc_html__( 'Attribute Name', 'dokan-lite' ); ?></strong></span>
        <a href="#" class="dokan-product-remove-attribute"><?php esc_html_e( 'Remove', 'dokan-lite' ); ?></a>
        <a href="#" class="dokan-product-toggle-attribute">
            <i class="fas fa-sort-down fa-flip-horizontal" aria-hidden="true"></i>
        </a>
    </div>

    <div class="dokan-product-attribute-item dokan-clearfix dokan-hide">
        <div class="content-half-part">
            <label class="form-label" for=""><?php esc_html_e( 'Name', 'dokan-lite' ); ?></label>
            <?php if ( $attribute['is_taxonomy'] ) : ?>
                <strong><?php echo esc_html( $attribute_label ); ?></strong>
                <input type="hidden" name="attribute_names[<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $taxonomy ); ?>" />
            <?php else : ?>
                <input type="text" class="attribute_name dokan-form-control dokan-product-attribute-name" name="attribute_names[<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $attribute['name'] ); ?>">
            <?php endif; ?>

            <input type="hidden" name="attribute_position[<?php echo esc_attr( $i ); ?>]" class="attribute_position" value="<?php echo esc_attr( $position ); ?>" />
            <input type="hidden" name="attribute_is_taxonomy[<?php echo esc_attr( $i ); ?>]" value="<?php echo $attribute['is_taxonomy'] ? 1 : 0; ?>" />

            <label class="checkbox-item form-label">
                <input type="checkbox" <?php checked( $attribute['is_visible'], 1 ); ?> name="attribute_visibility[<?php echo esc_attr( $i ); ?>]" value="1" /> <?php esc_html_e( 'Visible on the product page', 'dokan-lite' ); ?>
            </label>

            <label class="checkbox-item form-label show_if_variable show_if_variable-subscription">
                <input type="checkbox" <?php checked( $attribute['is_variation'], 1 ); ?> name="attribute_variation[<?php echo esc_attr( $i ); ?>]" value="1" /> <?php esc_html_e( 'Used for variations', 'dokan-lite' ); ?>
            </label>
        </div>

        <div class="content-half-part dokan-attribute-values">
            <label for="" class="form-label"><?php esc_html_e( 'Value(s)', 'dokan-lite' ); ?></label>
            <?php if ( $attribute['is_taxonomy'] ) : ?>
                <?php $attribute_type = 'text' === $attribute_taxonomy->attribute_type ? 'text' : 'select'; ?>
                <?php if ( 'select' === $attribute_type ) : ?>
                    <select multiple="multiple" style="width:100%" data-placeholder="<?php esc_attr_e( 'Select terms', 'dokan-lite' ); ?>" class="dokan_attribute_values dokan-select2" name="attribute_values[<?php echo esc_attr( $i ); ?>][]">
                        <?php
                        /**
                         * Filters the query for the terms a vendor can pick for a predefined attribute.
                         *
                         * @since 2.5.3
                         *
                         * @param array $args Term query arguments.
                         */
                        $term_args = (array) apply_filters(
                            'dokan_product_attribute_terms',
                            [
                                'orderby'    => 'name',
                                'hide_empty' => 0,
                            ]
                        );

                        $all_terms = get_terms( array_merge( $term_args, [ 'taxonomy' => $taxonomy ] ) );

                        if ( $all_terms && ! is_wp_error( $all_terms ) ) {
                            foreach ( $all_terms as $attribute_term ) {
                                echo '<option value="' . esc_attr( $attribute_term->slug ) . '" ' . selected( has_term( absint( $attribute_term->term_id ), $taxonomy, $thepostid ), true, false ) . '>' . esc_html( apply_filters( 'woocommerce_product_attribute_term_name', $attribute_term->name, $attribute_term ) ) . '</option>'; // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                            }
                        }
                        ?>
                    </select>
                    <div class="dokan-pre-defined-attribute-btn-group">
                        <button class="dokan-btn dokan-btn-default plus dokan-select-all-attributes"><?php esc_html_e( 'Select all', 'dokan-lite' ); ?></button>
                        <button class="dokan-btn dokan-btn-default minus dokan-select-no-attributes"><?php esc_html_e( 'Select none', 'dokan-lite' ); ?></button>

                        <?php
                        /**
                         * Fires after the select all/none buttons of a predefined attribute.
                         *
                         * @since DOKAN_SINCE
                         *
                         * @param stdClass $attribute_taxonomy Attribute taxonomy data.
                         * @param int      $i                  Row index.
                         */
                        do_action( 'dokan_product_attribute_terms_buttons', $attribute_taxonomy, $i );
                        ?>
                    </div>
                <?php else : ?>
                    <?php // translators: %s: the delimiter between attribute values ?>
                    <select name="attribute_values[<?php echo esc_attr( $i ); ?>][]" id="" multiple style="width:100%" class="dokan-select2" data-placeholder="<?php echo esc_attr( sprintf( __( 'Enter some text, or some attributes by "%s" separating values.', 'dokan-lite' ), WC_DELIMITER ) ); ?>" data-tags="true" data-allow-clear="true" data-token-separators="['|']">
                        <?php foreach ( (array) wp_get_post_terms( $thepostid, $taxonomy, [ 'fields' => 'names' ] ) as $term_name ) : ?>
                            <option value="<?php echo esc_attr( $term_name ); ?>" selected><?php echo esc_html( $term_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php
                /**
                 * Fires after the values of a predefined attribute.
                 *
                 * @since 2.5.3
                 *
                 * @param stdClass $attribute_taxonomy Attribute taxonomy data.
                 * @param int      $i                  Row index.
                 */
                do_action( 'dokan_product_option_terms', $attribute_taxonomy, $i );
                ?>

            <?php else : ?>
                <?php // translators: %s: the delimiter between attribute values ?>
                <select name="attribute_values[<?php echo esc_attr( $i ); ?>][]" id="" multiple style="width:100%" class="dokan-select2" data-placeholder="<?php echo esc_attr( sprintf( __( 'Enter some text, or some attributes by "%s" separating values.', 'dokan-lite' ), WC_DELIMITER ) ); ?>" data-tags="true" data-allow-clear="true" data-token-separators="['|']" data-values="[ 'Red', 'Green' ]">
                    <?php if ( $attribute['value'] ) : ?>
                        <?php foreach ( explode( WC_DELIMITER, $attribute['value'] ) as $attribute_value ) : ?>
                            <option value="<?php echo esc_attr( $attribute_value ); ?>" selected><?php echo esc_html( $attribute_value ); ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            <?php endif; ?>

        </div>
    </div>
</li>

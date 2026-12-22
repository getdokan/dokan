<?php
/**
 * Dokan Dashboard Product Variation Row Template
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 *
 * @var int     $loop           Position of the variation in the list.
 * @var int     $variation_id   Variation ID.
 * @var WP_Post $variation      Variation post.
 * @var array   $variation_data Variation data.
 * @var array   $parent_data    Data of the variable product.
 *
 * @package dokan
 */

defined( 'ABSPATH' ) || exit;

extract( $variation_data ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

$now          = dokan_current_datetime();
$digital_mode = dokan_get_option( 'global_digital_mode', 'dokan_general', 'sell_both' );
?>

<div class="dokan-product-variation-itmes">
    <h3 class="variation-topbar-heading">

        <strong>#<?php echo esc_html( $variation_id ); ?> </strong>
        <?php
        foreach ( $parent_data['attributes'] as $attribute ) {
            // Only deal with attributes that are variations
            if ( empty( $attribute['is_variation'] ) || 'false' === $attribute['is_variation'] ) {
                continue;
            }

            $attribute_key = 'attribute_' . sanitize_title( $attribute['name'] );

            // Get current value for variation (if set)
            $variation_selected_value = isset( $variation_data[ $attribute_key ] ) ? $variation_data[ $attribute_key ] : '';

            // Name will be something like attribute_pa_color
            echo '<select class="dokan-form-control" name="' . esc_attr( $attribute_key ) . '[' . esc_attr( $loop ) . ']"><option value="">' . esc_html__( 'Any', 'dokan-lite' ) . ' ' . esc_html( wc_attribute_label( $attribute['name'] ) ) . '&hellip;</option>';

            // Get terms for attribute taxonomy or value if its a custom attribute
            if ( ! empty( $attribute['is_taxonomy'] ) ) {
                $post_terms = wp_get_post_terms( $parent_data['id'], $attribute['name'] );

                foreach ( is_wp_error( $post_terms ) ? [] : $post_terms as $post_term ) {
                    $term_slug = is_object( $post_term ) ? $post_term->slug : ( $post_term['slug'] ?? '' );
                    $term_name = is_object( $post_term ) ? $post_term->name : ( $post_term['name'] ?? '' );

                    echo '<option ' . selected( $variation_selected_value, $term_slug, false ) . ' value="' . esc_attr( $term_slug ) . '">' . esc_html( apply_filters( 'woocommerce_variation_option_name', $term_name ) ) . '</option>'; // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
                }
            } else {
                foreach ( wc_get_text_attributes( $attribute['value'] ) as $option ) {
                    $option_selected = sanitize_title( $variation_selected_value ) === $variation_selected_value ? selected( $variation_selected_value, sanitize_title( $option ), false ) : selected( $variation_selected_value, $option, false );

                    echo '<option ' . $option_selected . ' value="' . esc_attr( $option ) . '">' . esc_html( apply_filters( 'woocommerce_variation_option_name', $option ) ) . '</option>'; // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.Security.EscapeOutput.OutputNotEscaped
                }
            }

            echo '</select>';
        }
        ?>

        <input type="hidden" name="variable_post_id[<?php echo esc_attr( $loop ); ?>]" value="<?php echo esc_attr( $variation_id ); ?>" />
        <input type="hidden" class="variation_menu_order" name="variation_menu_order[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $menu_order ) ? absint( $menu_order ) : 0; ?>" />
        <div class="dokan-clearfix"></div>
    </h3>
    <div class="actions">
        <i class="fas fa-bars sort tips" data-title="<?php esc_attr_e( 'Drag and drop, or click to set admin variation order', 'dokan-lite' ); ?>" aria-hidden="true" ></i>
        <i class="fas fa-sort-down fa-flip-horizointal toggle-variation-content" aria-hidden="true"></i>
        <a href="#" class="remove_variation delete" rel="<?php echo esc_attr( $variation_id ); ?>"><?php esc_html_e( 'Remove', 'dokan-lite' ); ?></a>
    </div>

    <div class="dokan-variable-attributes woocommerce_variable_attributes wc-metabox-content" style="display: none;">
        <div class="data">
            <div class="content-half-part thumbnail-checkbox-options">
                <div class="upload_image">
                    <a href="#" class="upload_image_button tips <?php echo ( $_thumbnail_id > 0 ) ? 'dokan-img-remove' : ''; ?>" title="<?php ( $_thumbnail_id > 0 ) ? esc_attr_e( 'Remove this image', 'dokan-lite' ) : esc_attr_e( 'Upload an image', 'dokan-lite' ); ?>" rel="<?php echo esc_attr( $variation_id ); ?>">
                        <img alt="thumbnail" src="<?php echo esc_url( ! empty( $image ) ? $image : wc_placeholder_img_src() ); ?>" width="130px" height="130px"/>
                        <input type="hidden" name="upload_image_id[<?php echo esc_attr( $loop ); ?>]" class="upload_image_id" value="<?php echo esc_attr( $_thumbnail_id ); ?>" />
                    </a>
                </div>
                <div class="dokan-form-group options">
                    <label><input type="checkbox" class="" name="variable_enabled[<?php echo esc_attr( $loop ); ?>]" <?php checked( $variation->post_status, 'publish' ); ?> /> <?php esc_html_e( 'Enabled', 'dokan-lite' ); ?></label>
                    <?php if ( 'sell_physical' !== $digital_mode ) : ?>
                        <?php $digital_default = 'sell_digital' === $digital_mode ? 'yes' : ''; ?>
                        <label><input type="checkbox" class="variable_is_downloadable" name="variable_is_downloadable[<?php echo esc_attr( $loop ); ?>]" <?php checked( ! empty( $_downloadable ) ? $_downloadable : $digital_default, 'yes' ); ?> /> <?php esc_html_e( 'Downloadable', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" title="<?php esc_attr_e( 'Enable this option if access is given to a downloadable file upon purchase of a product', 'dokan-lite' ); ?>"></i></label>
                        <label><input type="checkbox" class="variable_is_virtual" name="variable_is_virtual[<?php echo esc_attr( $loop ); ?>]" <?php checked( ! empty( $_virtual ) ? $_virtual : $digital_default, 'yes' ); ?> /> <?php esc_html_e( 'Virtual', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" title="<?php esc_attr_e( 'Enable this option if a product is not shipped or there is no shipping cost', 'dokan-lite' ); ?>"></i></label>
                    <?php endif; ?>
                    <?php if ( 'yes' === get_option( 'woocommerce_manage_stock' ) ) : ?>
                        <label><input type="checkbox" class="variable_manage_stock" name="variable_manage_stock[<?php echo esc_attr( $loop ); ?>]" <?php checked( isset( $_manage_stock ) ? $_manage_stock : '', 'yes' ); ?> /> <?php esc_html_e( 'Manage stock?', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'Enable this option to enable stock management at variation level', 'dokan-lite' ); ?>"></i></label>
                    <?php endif; ?>

                    <?php
                    /**
                     * Fires after the checkboxes of a variation.
                     *
                     * @since DOKAN_SINCE
                     *
                     * @param int     $loop           Position of the variation in the list.
                     * @param array   $variation_data Variation data.
                     * @param WP_Post $variation      Variation post.
                     */
                    do_action( 'dokan_variation_options', $loop, $variation_data, $variation );
                    ?>

                </div>
                <div class="dokan-clearfix"></div>
            </div>

            <div class="content-half-part">
                <?php if ( wc_product_sku_enabled() ) : ?>
                    <div class="sku">
                        <label><?php esc_html_e( 'SKU', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'Enter a SKU for this variation or leave blank to use the parent product SKU.', 'dokan-lite' ); ?>"></i></label>
                        <input type="text" class="dokan-form-control" size="5" name="variable_sku[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_sku ) ? esc_attr( $_sku ) : ''; ?>" placeholder="<?php echo esc_attr( $parent_data['sku'] ); ?>" />
                    </div>
                <?php else : ?>
                    <input type="hidden" name="variable_sku[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_sku ) ? esc_attr( $_sku ) : ''; ?>" />
                <?php endif; ?>

                <div class="stock-status hide_if_variation_manage_stock">
                    <label><?php esc_html_e( 'Stock status', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'Controls whether or not the product is listed as "in stock" or "out of stock" on the frontend.', 'dokan-lite' ); ?>"></i></label>
                    <select name="variable_stock_status[<?php echo esc_attr( $loop ); ?>]" class="dokan-form-control">
                        <?php
                        foreach ( $parent_data['stock_status_options'] as $key => $value ) {
                            echo '<option value="' . esc_attr( $key === $_stock_status ? '' : $key ) . '" ' . selected( $key === $_stock_status, true, false ) . '>' . esc_html( $value ) . '</option>';
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="dokan-clearfix"></div>
            <div class="variable_pricing show_if_variable show_if_variable-subscription">

                <?php
                /**
                 * Fires before the price fields of a variation.
                 *
                 * @since DOKAN_SINCE
                 *
                 * @param int     $loop           Position of the variation in the list.
                 * @param array   $variation_data Variation data.
                 * @param WP_Post $variation      Variation post.
                 */
                do_action( 'dokan_regular_price_html_on_single_variation', $loop, $variation_data, $variation );
                ?>

                <div class="content-half-part hide_if_variable-subscription" style="padding-right: 16px;">
                    <label><?php echo esc_html__( 'Regular price', 'dokan-lite' ) . ' (' . esc_html( get_woocommerce_currency_symbol() ) . ')'; ?></label>
                    <span class="vendor-earning">( <?php esc_html_e( ' You Earn : ', 'dokan-lite' ); ?><span class="vendor-price"><?php echo wp_kses_post( wc_price( dokan()->commission->get_earning_by_product( $variation->ID ), [ 'decimals' => wc_get_price_decimals() ] ) ); ?></span> )</span>
                    <input type="text" size="5" name="variable_regular_price[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_regular_price ) ? esc_attr( $_regular_price ) : ''; ?>" class="dokan-product-variable wc_input_price dokan-form-control dokan-product-regular-price-variable" placeholder="<?php esc_attr_e( 'Variation price (required)', 'dokan-lite' ); ?>" />
                </div>
                <div class="content-half-part content-width-subscription">
                    <label><?php echo esc_html__( 'Sale price', 'dokan-lite' ) . ' (' . esc_html( get_woocommerce_currency_symbol() ) . ')'; ?> <a href="#" class="sale_schedule"><?php esc_html_e( 'Schedule', 'dokan-lite' ); ?></a><a href="#" class="cancel_sale_schedule" style="display:none"><?php esc_html_e( 'Cancel schedule', 'dokan-lite' ); ?></a></label>
                    <input type="text" size="5" name="variable_sale_price[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_sale_price ) ? esc_attr( $_sale_price ) : ''; ?>" class="wc_input_price dokan-form-control dokan-product-sales-price-variable" />
                </div>
                <div class="dokan-form-group dokan-clearfix product-edit-container">
                    <div class="dokan-product-less-price-alert dokan-hide">
                        <?php esc_html_e( 'Product price can\'t be less than the vendor fee!', 'dokan-lite' ); ?>
                    </div>
                </div>
                <div class="dokan-clearfix"></div>
                <div class="sale_price_dates_fields dokan-form-group" style="display: none">
                    <div class="content-half-part">
                        <label><?php esc_html_e( 'Sale start date', 'dokan-lite' ); ?></label>
                        <input type="text" class="dokan-form-control sale_price_dates_from datepicker" name="variable_sale_price_dates_from[<?php echo esc_attr( $loop ); ?>]" value="<?php echo ! empty( $_sale_price_dates_from ) && is_numeric( $_sale_price_dates_from ) ? esc_attr( $now->setTimestamp( $_sale_price_dates_from )->format( 'Y-m-d' ) ) : ''; ?>" placeholder="<?php echo esc_attr_x( 'From&hellip;', 'placeholder', 'dokan-lite' ); ?> YYYY-MM-DD" maxlength="10" pattern="[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])" />
                    </div>
                    <div class="content-half-part">
                        <label><?php esc_html_e( 'Sale end date', 'dokan-lite' ); ?></label>
                        <input type="text" class="dokan-form-control sale_price_dates_to datepicker" name="variable_sale_price_dates_to[<?php echo esc_attr( $loop ); ?>]" value="<?php echo ! empty( $_sale_price_dates_to ) && is_numeric( $_sale_price_dates_to ) ? esc_attr( $now->setTimestamp( $_sale_price_dates_to )->format( 'Y-m-d' ) ) : ''; ?>" placeholder="<?php echo esc_attr_x( 'To&hellip;', 'placeholder', 'dokan-lite' ); ?> YYYY-MM-DD" maxlength="10" pattern="[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])" />
                    </div>
                    <div class="dokan-clearfix"></div>
                </div>
                <?php
                /**
                 * Fires after the price fields of a variation.
                 *
                 * @since DOKAN_SINCE
                 *
                 * @param int     $loop           Position of the variation in the list.
                 * @param array   $variation_data Variation data.
                 * @param WP_Post $variation      Variation post.
                 */
                do_action( 'dokan_variation_options_pricing', $loop, $variation_data, $variation );
                ?>
            </div>

            <?php
            /**
             * Fires after the pricing section of a variation.
             *
             * @since DOKAN_SINCE
             *
             * @param int     $loop           Position of the variation in the list.
             * @param array   $variation_data Variation data.
             * @param WP_Post $variation      Variation post.
             */
            do_action( 'dokan_product_after_variation_pricing', $loop, $variation_data, $variation );
            ?>

            <?php if ( 'yes' === get_option( 'woocommerce_manage_stock' ) ) : ?>

                <div class="dokan-form-group show_if_variation_manage_stock" style="display: none;">
                    <div class="content-half-part">
                        <label><?php esc_html_e( 'Stock quantity', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'Enter a quantity to enable stock management at variation level, or leave blank to use the parent product\'s options.', 'dokan-lite' ); ?>"></i></label>
                        <input type="number" class="dokan-form-control" size="5" name="variable_stock[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_stock ) ? esc_attr( wc_stock_amount( $_stock ) ) : ''; ?>" step="any" />
                    </div>
                    <div class="content-half-part">
                        <label><?php esc_html_e( 'Allow backorders?', 'dokan-lite' ); ?></label>
                        <select name="variable_backorders[<?php echo esc_attr( $loop ); ?>]" class="dokan-form-control">
                            <?php
                            foreach ( $parent_data['backorder_options'] as $key => $value ) {
                                echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key === $_backorders, true, false ) . '>' . esc_html( $value ) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="dokan-clearfix"></div>
                    <div class="content-half-part">
                        <label for="variable_low_stock_amount[<?php echo esc_attr( $loop ); ?>]"><?php esc_html_e( 'Low stock threshold', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'When variation stock reaches this amount you will be notified by email.', 'dokan-lite' ); ?>"></i></label>
                        <input type="number" class="dokan-form-control" id="variable_low_stock_amount[<?php echo esc_attr( $loop ); ?>]" name="variable_low_stock_amount[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_low_stock_amount ) ? esc_attr( wc_format_localized_decimal( $_low_stock_amount ) ) : ''; ?>" min="0" step="1" />
                    </div>
                    <div class="dokan-clearfix"></div>
                    <?php
                    /**
                     * Fires after the stock fields of a variation.
                     *
                     * @since DOKAN_SINCE
                     *
                     * @param int     $loop           Position of the variation in the list.
                     * @param array   $variation_data Variation data.
                     * @param WP_Post $variation      Variation post.
                     */
                    do_action( 'dokan_variation_options_inventory', $loop, $variation_data, $variation );
                    ?>
                </div>

            <?php endif; ?>

            <?php
            /**
             * Fires where a variation's own shipping and tax fields go.
             *
             * @since DOKAN_SINCE
             *
             * @param int     $loop           Position of the variation in the list.
             * @param array   $variation_data Variation data.
             * @param WP_Post $variation      Variation post.
             * @param array   $parent_data    Data of the variable product.
             */
            do_action( 'dokan_variation_options_shipping_tax', $loop, $variation_data, $variation, $parent_data );
            ?>

            <div>
                <p class="dokan-form-group">
                    <label><?php esc_html_e( 'Variation description', 'dokan-lite' ); ?></label>
                    <textarea class="dokan-form-control" name="variable_description[<?php echo esc_attr( $loop ); ?>]" rows="3" style="width:100%;"><?php echo isset( $variation_data['_variation_description'] ) ? esc_textarea( $variation_data['_variation_description'] ) : ''; ?></textarea>
                </p>
            </div>

            <div class="show_if_variation_downloadable" style="display: none;">
                <div class="dokan-form-group downloadable_files">
                    <label><?php esc_html_e( 'Downloadable files', 'dokan-lite' ); ?></label>
                    <table class="dokan-table dokan-table-striped">
                        <thead>
                            <div>
                                <th><?php esc_html_e( 'Name', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'This is the name of the download shown to the customer.', 'dokan-lite' ); ?>"></i></th>
                                <th colspan="2"><?php esc_html_e( 'File URL', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'This is the URL or absolute path to the file which customers will get access to. URLs entered here should already be encoded.', 'dokan-lite' ); ?>"></i></th>
                                <th>&nbsp;</th>
                            </div>
                        </thead>
                        <tbody>
                            <?php
                            if ( ! empty( $_downloadable_files ) && is_array( $_downloadable_files ) ) {
                                foreach ( $_downloadable_files as $key => $file ) {
                                    if ( ! is_array( $file ) ) {
                                        $file = [
                                            'file' => $file,
                                            'name' => '',
                                        ];
                                    }

                                    dokan_get_template_part(
                                        'products/edit/html-product-variation-download', '', [
                                            'key'          => $key,
                                            'file'         => $file,
                                            'variation_id' => $variation_id,
                                        ]
                                    );
                                }
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <div>
                                <th colspan="4">
                                    <?php
                                    ob_start();
                                    dokan_get_template_part(
                                        'products/edit/html-product-variation-download', '', [
                                            'key'          => '',
                                            'file'         => [
                                                'file' => '',
                                                'name' => '',
                                            ],
                                            'variation_id' => $variation_id,
                                        ]
                                    );
                                    $empty_file_row = ob_get_clean();
                                    ?>
                                    <a href="#" class="dokan-btn dokan-btn-default insert-file-row" data-row="<?php echo esc_attr( $empty_file_row ); ?>">
                                        <?php esc_html_e( 'Add File', 'dokan-lite' ); ?>
                                    </a>
                                </th>
                            </div>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="dokan-form-group show_if_variation_downloadable" style="display: none;">
                <div class="content-half-part">
                    <label><?php esc_html_e( 'Download limit', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'Leave blank for unlimited re-downloads.', 'dokan-lite' ); ?>"></i></label>
                    <input type="text" class="dokan-form-control" name="variable_download_limit[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_download_limit ) ? esc_attr( $_download_limit ) : ''; ?>" placeholder="<?php esc_attr_e( 'Unlimited', 'dokan-lite' ); ?>" />
                </div>
                <div class="content-half-part">
                    <label><?php esc_html_e( 'Download expiry', 'dokan-lite' ); ?> <i class="fas fa-question-circle tips" aria-hidden="true" data-title="<?php esc_attr_e( 'Enter the number of days before a download link expires, or leave blank.', 'dokan-lite' ); ?>"></i></label>
                    <input type="text" class="dokan-form-control" name="variable_download_expiry[<?php echo esc_attr( $loop ); ?>]" value="<?php echo isset( $_download_expiry ) ? esc_attr( $_download_expiry ) : ''; ?>" placeholder="<?php esc_attr_e( 'Never', 'dokan-lite' ); ?>" />
                </div>

                <?php
                /**
                 * Fires after the download fields of a variation.
                 *
                 * @since DOKAN_SINCE
                 *
                 * @param int     $loop           Position of the variation in the list.
                 * @param array   $variation_data Variation data.
                 * @param WP_Post $variation      Variation post.
                 */
                do_action( 'dokan_variation_options_download', $loop, $variation_data, $variation );
                ?>
                <div class="dokan-clearfix"></div>
            </div>

            <?php
            /**
             * Fires after the last field of a variation.
             *
             * @since DOKAN_SINCE
             *
             * @param int     $loop           Position of the variation in the list.
             * @param array   $variation_data Variation data.
             * @param WP_Post $variation      Variation post.
             */
            do_action( 'dokan_product_after_variable_attributes', $loop, $variation_data, $variation );
            ?>
        </div>
    </div>
</div>

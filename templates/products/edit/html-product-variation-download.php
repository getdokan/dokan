<?php
/**
 * Dokan Dashboard Product Variation Downloadable File Row Template
 *
 * @since DOKAN_SINCE Moved from Dokan Pro.
 *
 * @var string $key          File hash, empty for a new row.
 * @var array  $file         File name and URL.
 * @var int    $variation_id Variation ID.
 *
 * @package dokan
 */

defined( 'ABSPATH' ) || exit;
?>
<tr>
    <td class="file_name">
        <input type="text" class="dokan-form-control wc_variation_file_name" placeholder="<?php esc_attr_e( 'File Name', 'dokan-lite' ); ?>" name="_wc_variation_file_names[<?php echo esc_attr( $variation_id ); ?>][]" value="<?php echo esc_attr( $file['name'] ); ?>" />
        <input type="hidden" name="_wc_variation_file_hashes[<?php echo esc_attr( $variation_id ); ?>][]" value="<?php echo esc_attr( $key ); ?>" />
    </td>
    <td class="file_url"><input type="text" class="dokan-form-control wc_variation_file_url" placeholder="<?php echo esc_attr( 'http://' ); ?>" name="_wc_variation_file_urls[<?php echo esc_attr( $variation_id ); ?>][]" value="<?php echo esc_attr( $file['file'] ); ?>" /></td>
    <td class="file_url_choose" width="1%"><a href="#" class="dokan-btn dokan-btn-default upload_file_button" data-choose="<?php esc_attr_e( 'Choose file', 'dokan-lite' ); ?>" data-update="<?php esc_attr_e( 'Insert file URL', 'dokan-lite' ); ?>"><?php echo esc_html( str_replace( ' ', "\xC2\xA0", esc_html__( 'Choose file', 'dokan-lite' ) ) ); ?></a></td>
    <td width="1%"><a href="#" class="dokan-btn dokan-btn-theme dokan-product-delete"><?php esc_html_e( 'Delete', 'dokan-lite' ); ?></a></td>
</tr>

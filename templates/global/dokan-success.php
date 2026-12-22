<?php
/**
 * Dokan Success template
 *
 * @since   2.4
 *
 * @package dokan
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="dokan-alert dokan-alert-success">
    <?php if ( $deleted ) : ?>
        <button type="button" class="dokan-close" data-dismiss="alert">&times;</button>
    <?php endif ?>
    <strong><?php echo wp_kses_post( $message ); ?></strong>
</div>

<?php
/**
 * Dokan Help Text Template
 *
 * @since   2.4
 *
 * @package dokan
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="dokan-page-help">
    <?php echo wp_kses_post( $help_text ); ?>
</div>

<?php

namespace WeDevs\Dokan\Test\REST\Fixtures;

use WC_Product_Simple;

/**
 * Product whose image getter reads the stored thumbnail, like WooCommerce Simple Auctions outside wp-admin.
 */
class StoredThumbnailProduct extends WC_Product_Simple {

    /**
     * Ignore the image set on the object and read the stored thumbnail.
     *
     * @param string $context What the value is for.
     *
     * @return int
     */
    public function get_image_id( $context = 'view' ) {
        return (int) get_post_thumbnail_id( $this->get_id() );
    }
}

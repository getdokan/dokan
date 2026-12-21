<?php
/**
 * Render `dokan/store-banner`.
 *
 * See docs/adr/0009-store-header-blocks-emit-fresh-markup.md for why this block
 * does not reuse `templates/store-header.php`.
 *
 * @since 5.3.7
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

use WeDevs\Dokan\Blocks\Styles;
use WeDevs\Dokan\Blocks\VendorResolver;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

$attributes = wp_parse_args(
    $attributes,
    [
        'height'  => 0,
        'isLink'  => false,
        'focalX'  => 50,
        'focalY'  => 50,
        'overlayColor'   => '',
        'overlayOpacity' => 40,
    ]
);

/*
 * Store pages already carry these, but a block can sit on any page — and blocks
 * placed in a block template are not in post_content, so the content sniff in
 * Blocks\Manager never sees them. Enqueue here rather than relying on it.
 */
wp_enqueue_style( 'dokan-style' );

// Font Awesome is opt-out in Appearance settings; honour that here too.
if ( 'off' === dokan_get_option( 'disable_dokan_fontawesome', 'dokan_appearance', 'off' ) ) {
    wp_enqueue_style( 'dokan-fontawesome' );
}

$resolver = dokan_get_container()->get( VendorResolver::class );
$vendor   = $resolver->resolve( $block->context ?? [], $attributes );

if ( ! $vendor ) {
    return; // Not a store context and not an editor preview — render nothing.
}

$banner_url = $vendor->get_banner();
$height     = absint( $attributes['height'] );
$height     = $height > 0 ? $height : absint( dokan_get_vendor_store_banner_height() );
$width      = absint( dokan_get_vendor_store_banner_width() );

// A vendor with no banner renders nothing on the front end; the editor needs a
// visible frame so the block can still be selected and positioned.
if ( empty( $banner_url ) ) {
    if ( ! $resolver->is_editor_preview() ) {
        return;
    }

    printf(
        '<div %1$s><div class="wp-block-dokan-store-banner__placeholder" style="height:%2$dpx">%3$s</div></div>',
        get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
        (int) $height,
        esc_html__( 'Store banner', 'dokan-lite' )
    );

    return;
}

$banner_id = absint( $vendor->get_banner_id() );
$alt       = $vendor->get_shop_name();

// The banner crops through object-fit: cover; the focal point decides which
// part of the image survives the crop, exactly as on the core Cover block.
$img_style = sprintf(
    'height:%1$dpx;object-position:%2$d%% %3$d%%;',
    $height,
    min( 100, max( 0, absint( $attributes['focalX'] ) ) ),
    min( 100, max( 0, absint( $attributes['focalY'] ) ) )
);

if ( $banner_id ) {
    $image = wp_get_attachment_image(
        $banner_id,
        'full',
        false,
        [
            'class'    => 'wp-block-dokan-store-banner__image',
            'alt'      => $alt,
            'style'    => $img_style,
            'loading'  => 'lazy',
            'decoding' => 'async',
        ]
    );
} else {
    // Marketplace default banner (or the preview stand-in) — a URL with no attachment.
    $image = sprintf(
        '<img class="wp-block-dokan-store-banner__image" src="%1$s" alt="%2$s" width="%3$d" height="%4$d" style="%5$s" loading="lazy" decoding="async">',
        esc_url( $banner_url ),
        esc_attr( $alt ),
        (int) $width,
        (int) $height,
        esc_attr( $img_style )
    );
}

if ( ! empty( $attributes['isLink'] ) ) {
    $image = sprintf(
        '<a class="wp-block-dokan-store-banner__link" href="%1$s">%2$s</a>',
        esc_url( $vendor->get_shop_url() ),
        $image
    );
}

// A tinted layer over the image, so text placed on a busy banner stays readable.
// Nothing is emitted until a colour is picked.
$dokan_overlay       = '';
$dokan_overlay_color = Styles::color( $attributes['overlayColor'] );

if ( '' !== $dokan_overlay_color ) {
    $dokan_overlay = sprintf(
        '<span class="wp-block-dokan-store-banner__overlay" aria-hidden="true" style="background-color:%1$s;opacity:%2$s"></span>',
        esc_attr( $dokan_overlay_color ),
        esc_attr( (string) ( min( 100, max( 0, absint( $attributes['overlayOpacity'] ) ) ) / 100 ) )
    );
}

printf(
    '<figure %1$s>%2$s%3$s</figure>',
    get_block_wrapper_attributes( [ 'class' => '' !== $dokan_overlay ? 'has-overlay' : '' ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
    $image, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
    $dokan_overlay // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
);

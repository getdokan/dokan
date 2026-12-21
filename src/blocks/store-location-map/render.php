<?php
/**
 * Render `dokan/store-location-map`.
 *
 * Reuses the `StoreLocation` widget verbatim, so the markup, the settings it
 * reads and the hooks it fires stay identical to the classic store sidebar.
 * The widget gates on `dokan_is_store_page()` and reads the `author` query var,
 * both of which `VendorResolver::render_in_store_context()` supplies.
 *
 * @since 5.3.7
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

use WeDevs\Dokan\Blocks\VendorResolver;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

$attributes = wp_parse_args(
    $attributes,
    [
        'title'     => '',
        'showTitle' => true,
        'mapHeight' => 0,
    ]
);

// The map height is a custom property; zero means the stylesheet default.
$dokan_map_height = absint( $attributes['mapHeight'] );
$dokan_wrapper    = static function ( $extra_class = '' ) use ( $dokan_map_height ) {
    return get_block_wrapper_attributes(
        [
            'class' => trim( ( $dokan_map_height > 0 ? 'has-map-height ' : '' ) . $extra_class ),
            'style' => $dokan_map_height > 0 ? sprintf( '--dokan-store-map-height:%dpx;', $dokan_map_height ) : '',
        ]
    );
};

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

/*
 * An empty title is a one-way door without this toggle: the widget falls back
 * to its default heading, so there would be no way to render it heading-less.
 * The widgets themselves already suppress the heading for an empty title.
 */
$widget_title = '';

if ( ! empty( $attributes['showTitle'] ) ) {
    $widget_title = '' !== trim( (string) $attributes['title'] )
        ? $attributes['title']
        : __( 'Store Location', 'dokan-lite' );
}

/*
 * The preview vendor has no id, so the widget would bail. The map itself cannot
 * be drawn here either: its Google Maps / Mapbox script is inline in the widget
 * template, and a server-side preview is inserted as markup whose scripts never
 * run. Render the widget with a static map card for the preview's sample
 * location, behind the same marketplace gates the widget checks.
 */
if ( ! $vendor->get_id() ) {
    if ( 'on' !== dokan_get_option( 'store_map', 'dokan_appearance', 'off' ) || ! dokan_has_map_api_key() ) {
        printf(
            '<div %1$s><p class="dokan-info">%2$s</p></div>',
            $dokan_wrapper( 'is-editor-placeholder' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
            esc_html__( 'Map is off or has no API key in Dokan settings. This block won\'t show.', 'dokan-lite' )
        );

        return;
    }

    printf(
        '<div %1$s><aside class="widget dokan-store-widget dokan-store-location">%2$s<div class="location-container"><div class="dokan-store-location-preview"><span class="dokan-store-location-preview__pin fas fa-map-marker-alt" aria-hidden="true"></span><span class="dokan-store-location-preview__label">%3$s</span></div></div></aside></div>',
        $dokan_wrapper(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
        '' !== $widget_title ? '<h3 class="widget-title">' . esc_html( $widget_title ) . '</h3>' : '',
        esc_html( $vendor->get_location_label() )
    );

    return;
}

$widget_output = $resolver->render_in_store_context(
    $vendor,
    function () use ( $widget_title ) {
        the_widget(
            'WeDevs\\Dokan\\Widgets\\StoreLocation',
            [ 'title' => $widget_title ],
            [
                'before_widget' => '<aside class="widget dokan-store-widget %1$s">',
                'after_widget'  => '</aside>',
                'before_title'  => '<h3 class="widget-title">',
                'after_title'   => '</h3>',
            ]
        );
    }
);

if ( '' === trim( $widget_output ) ) {
    return; // Nothing configured for this vendor — the classic sidebar shows nothing either.
}

printf(
    '<div %1$s>%2$s</div>',
    $dokan_wrapper(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
    $widget_output // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped widget templates.
);

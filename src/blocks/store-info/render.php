<?php
/**
 * Render `dokan/store-info`.
 *
 * Reproduces `ul.dokan-store-info` from `templates/store-header.php` as
 * block-scoped markup. See docs/adr/0009-store-header-blocks-emit-fresh-markup.md.
 *
 * Every field carries the same server-side gate the classic template applies.
 * Block attributes are client-supplied, so a toggle may only ever *subtract* a
 * field — never reveal one the marketplace or the vendor has hidden.
 *
 * @since 5.3.7
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

use WeDevs\Dokan\Blocks\PreviewVendor;
use WeDevs\Dokan\Blocks\Styles;
use WeDevs\Dokan\Blocks\VendorResolver;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

$attributes = wp_parse_args(
    $attributes,
    [
        'showAddress'   => true,
        'showPhone'     => true,
        'showEmail'     => true,
        'showRating'    => true,
        'showOpenClose' => true,
        'showIcons'     => true,
        'infoLayout'    => 'list',
        'addressIcon'   => '',
        'phoneIcon'     => '',
        'emailIcon'     => '',
        'ratingIcon'    => '',
        'openCloseIcon' => '',
        'addressLabel'  => '',
        'phoneLabel'    => '',
        'emailLabel'    => '',
        'ratingLabel'   => '',
        'openCloseLabel' => '',
        'openText'      => '',
        'closedText'    => '',
        'iconColor'     => '',
        'iconSize'      => 'medium',
        'boldLabels'    => false,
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

$store_id = $vendor->get_id();
$items    = '';

// Icons are markup this block emits itself, so hiding or swapping them is a plain
// subtraction. The attribute names the line's icon; empty keeps today's, `none` drops it.
$dokan_info_icon = static function ( $attribute, $default_class ) use ( $attributes ) {
    return empty( $attributes['showIcons'] ) ? '' : Styles::icon( $attributes[ $attribute ], $default_class );
};

// A label is shown before the value; empty means none, exactly as today.
$dokan_info_label = static function ( $attribute ) use ( $attributes ) {
    $label = trim( (string) $attributes[ $attribute ] );

    return '' === $label ? '' : '<span class="dokan-store-info-label">' . esc_html( $label ) . '</span>';
};

// Address — admin privacy gate.
if ( ! empty( $attributes['showAddress'] ) && ! dokan_is_vendor_info_hidden( 'address' ) ) {
    // The address is looked up by vendor id, which the editor preview does not
    // have — it carries its sample address instead.
    $store_address = $vendor instanceof PreviewVendor
        ? esc_html( $vendor->get_location_label() )
        : dokan_get_seller_short_address( $store_id, false );

    if ( ! empty( $store_address ) ) {
        $items .= sprintf(
            '<li class="dokan-store-address">%1$s%2$s%3$s</li>',
            $dokan_info_icon( 'addressIcon', 'fas fa-map-marker-alt' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
            $dokan_info_label( 'addressLabel' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
            wp_kses_post( $store_address )
        );
    }
}

// Phone — admin privacy gate.
if ( ! empty( $attributes['showPhone'] ) && ! dokan_is_vendor_info_hidden( 'phone' ) ) {
    $phone = $vendor->get_phone();

    if ( ! empty( $phone ) ) {
        $items .= sprintf(
            '<li class="dokan-store-phone">%1$s%4$s<a href="tel:%2$s">%3$s</a></li>',
            $dokan_info_icon( 'phoneIcon', 'fas fa-mobile-alt' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
            esc_attr( $phone ),
            esc_html( $phone ),
            $dokan_info_label( 'phoneLabel' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
        );
    }
}

// Email — two independent gates: the admin privacy option and the vendor's own setting.
if ( ! empty( $attributes['showEmail'] ) && ! dokan_is_vendor_info_hidden( 'email' ) && $vendor->show_email() ) {
    $email = $vendor->get_email();

    if ( ! empty( $email ) ) {
        $obfuscated_email = antispambot( $email );

        $items .= sprintf(
            '<li class="dokan-store-email">%1$s%4$s<a href="mailto:%2$s">%3$s</a></li>',
            $dokan_info_icon( 'emailIcon', 'far fa-envelope' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
            esc_attr( $obfuscated_email ),
            esc_html( $obfuscated_email ),
            $dokan_info_label( 'emailLabel' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
        );
    }
}

// Rating — the classic header has no server-side gate here, so do not invent one.
if ( ! empty( $attributes['showRating'] ) ) {
    /*
     * Two things here are load-bearing rather than incidental.
     *
     * The rating is read through the resolved vendor, not
     * dokan_get_readable_seller_rating(), which builds a fresh Vendor from the id
     * and would discard the preview stand-in — making the editor query real
     * ratings for user 0 instead of showing dummy data.
     *
     * The `woocommerce` class is what lets wc_get_rating_html() draw stars:
     * WooCommerce scopes them as `.woocommerce .star-rating`, and without that
     * ancestor the element falls back to its own screen-reader text. The classic
     * page inherits the class from store.php's `#dokan-content` wrapper; a block
     * has to carry it. Scoped to this row so no other Woo rule applies.
     */
    $items .= sprintf(
        '<li class="dokan-store-rating woocommerce">%1$s%3$s%2$s</li>',
        $dokan_info_icon( 'ratingIcon', 'fas fa-star' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
        wp_kses_post( $vendor->get_readable_rating( false ) ),
        $dokan_info_label( 'ratingLabel' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
    );
}

// Opening hours — the marketplace appearance option AND the vendor's own toggle.
if (
    ! empty( $attributes['showOpenClose'] )
    && 'on' === dokan_get_option( 'store_open_close', 'dokan_appearance', 'on' )
    && $vendor->is_store_time_enabled()
) {
    // dokan_is_store_open() looks the hours up by vendor id, which the id-less
    // editor preview does not have — preview the open state instead.
    $current_time = dokan_current_datetime();
    $is_open      = $store_id ? dokan_is_store_open( $store_id ) : true;
    // The block's text is the default the vendor's own notice overrides, as today's does.
    $notice = $is_open
        ? $vendor->get_store_open_notice( Styles::text( $attributes['openText'], __( 'Store Open', 'dokan-lite' ) ) )
        : $vendor->get_store_close_notice( Styles::text( $attributes['closedText'], __( 'Store Closed', 'dokan-lite' ) ) );

    ob_start();

    // The weekly hours popover is the classic template verbatim — it is opened by a
    // CSS :hover rule this block's stylesheet reproduces, so there is no script.
    dokan_get_template_part(
        'store-header-times',
        '',
        [
            'dokan_store_times' => $vendor->get_store_time(),
            'today'             => strtolower( $current_time->format( 'l' ) ),
            'dokan_days'        => dokan_get_translated_days(),
            'current_time'      => $current_time,
            'times_heading'     => __( 'Weekly Store Timing', 'dokan-lite' ),
            'closed_status'     => __( 'CLOSED', 'dokan-lite' ),
        ]
    );

    $times = ob_get_clean();

    $items .= sprintf(
        '<li class="dokan-store-open-close">%1$s%5$s<div class="store-open-close-notice"><span class="store-notice">%2$s</span>%3$s%4$s</div></li>',
        $dokan_info_icon( 'openCloseIcon', 'fas fa-shopping-cart' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
        esc_html( $notice ),
        empty( $attributes['showIcons'] ) ? '' : '<span class="fas fa-angle-down"></span>',
        $times, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the template part.
        $dokan_info_label( 'openCloseLabel' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure.
    );
}

/*
 * Extensions add their own rows here — Pro's Germanized module is one. It fires
 * unconditionally, exactly as the classic template does; its listeners apply
 * their own privacy gates. Buffered so an otherwise-empty list can be detected.
 */
ob_start();

/** This action is documented in templates/store-header.php */
do_action( 'dokan_store_header_info_fields', $store_id );

$items .= ob_get_clean();

if ( '' === trim( $items ) ) {
    return; // Every field is hidden — emit nothing rather than an empty list.
}

$dokan_info_classes = [ 'dokan-store-info' ];

if ( 'inline' === $attributes['infoLayout'] ) {
    $dokan_info_classes[] = 'is-inline';
}

if ( ! empty( $attributes['boldLabels'] ) ) {
    $dokan_info_classes[] = 'has-bold-labels';
}

if ( in_array( $attributes['iconSize'], [ 'small', 'large' ], true ) ) {
    $dokan_info_classes[] = 'has-icon-size-' . $attributes['iconSize'];
}

printf(
    '<ul %1$s>%2$s</ul>',
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
    get_block_wrapper_attributes(
        [
            'class' => implode( ' ', $dokan_info_classes ),
            'style' => Styles::custom_properties( [ '--dokan-info-icon-color' => Styles::color( $attributes['iconColor'] ) ] ),
        ]
    ),
    $items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each item is escaped as it is built.
);

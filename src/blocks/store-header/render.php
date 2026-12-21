<?php
/**
 * Render `dokan/store-header`.
 *
 * One block that renders whichever store header layout the marketplace has
 * chosen, so switching layouts is a dropdown rather than deleting blocks and
 * inserting a pattern. It renders the header patterns themselves rather than
 * reimplementing them, so the two can never drift apart.
 *
 * Precedence follows the rule the rest of the blocks use: the Appearance
 * setting supplies the default, and the block attribute overrides it locally.
 *
 * @since 5.3.7
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

use WeDevs\Dokan\Blocks\HeaderLayouts;
use WeDevs\Dokan\Blocks\VendorResolver;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

$attributes = wp_parse_args(
    $attributes,
    [
        'headerLayout' => '',
    ]
);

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

// Not `layout`: WordPress reserves that attribute name for its layout block
// support, which stores an object there. HeaderLayouts resolves an empty
// setting to the classic Appearance option.
$layouts = HeaderLayouts::get_layouts();
$layout  = HeaderLayouts::resolve( (string) $attributes['headerLayout'], $layouts );

/*
 * `dokan_store_header_layouts` is public, so a header pattern could be pointed
 * at one that contains this block. Rendering that would recurse until memory
 * runs out, which is a fatal rather than a broken layout — cheap to prevent.
 */
static $rendering = false;

if ( $rendering ) {
    return;
}

if ( ! isset( $layouts[ $layout ] ) ) {
    return; // Every layout was filtered out.
}

$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $layouts[ $layout ] );

if ( ! $pattern || empty( $pattern['content'] ) ) {
    return; // The pattern was deregistered — render nothing rather than a broken frame.
}

/*
 * The pattern's blocks resolve their own vendor. Block context does not reach
 * blocks parsed from a string, so run the whole thing in store context instead,
 * or every block in the header would resolve its vendor on its own.
 */
$rendering = true;

try {
    $header = $resolver->render_in_store_context(
        $vendor,
        function () use ( $pattern ) {
            echo do_blocks( $pattern['content'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by the block renderer.
        }
    );
} finally {
    // Released even on a throw, or every later header in the request renders nothing.
    $rendering = false;
}

if ( '' === trim( $header ) ) {
    return;
}

printf(
    '<div %1$s>%2$s</div>',
    get_block_wrapper_attributes( [ 'class' => 'is-header-' . $layout ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped attributes.
    $header // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by the block renderer.
);

/**
 * Shared bundle for `@wedevs/plugin-ui`.
 *
 * This package is imported by several entry points (components, frontend, product-editor-utils,
 * dokan-admin-dashboard). Without a shared bundle webpack inlines a full ~3.5MB copy into each
 * one, so the vendor dashboard downloads and parses the same code three times over.
 *
 * Building it once here — and mapping the bare `@wedevs/plugin-ui` specifier to the
 * `window.dokan.pluginUI` global in webpack-dependency-mapping.js — means every consumer shares
 * a single copy, loaded via the `dokan-plugin-ui` script handle.
 *
 * NOTE: the import below deliberately uses a relative path into node_modules rather than the
 * bare specifier. The bare specifier is externalised, so importing it here would make this
 * bundle re-export itself; the package's `exports` map also does not expose `./dist/*`, which
 * rules out a deep package import.
 *
 * @since 5.0.12
 */
import { __ } from '@wordpress/i18n';
import { setStrings } from '../../node_modules/@wedevs/plugin-ui/dist/index.js';

// plugin-ui is shared with other plugins, so it ships its built-in text in English; Dokan hands in its own translations once here, and every Lite and Pro screen shares this copy.
// Optional call: a warm webpack cache can still hold an older plugin-ui without setStrings(), and that must leave the text English rather than break every Dokan screen.
setStrings?.( {
    uploadImage: __( 'Upload Image', 'dokan-lite' ),
    addImages: __( 'Add Images', 'dokan-lite' ),
    change: __( 'Change', 'dokan-lite' ),
    remove: __( 'Remove', 'dokan-lite' ),
    select: __( 'Select', 'dokan-lite' ),
    selectImages: __( 'Select Images', 'dokan-lite' ),
    add: __( 'Add', 'dokan-lite' ),
    startTyping: __( 'Start typing…', 'dokan-lite' ),
    aiAssist: __( 'AI Assist', 'dokan-lite' ),
    paragraph: __( 'Paragraph', 'dokan-lite' ),
    heading1: __( 'Heading 1', 'dokan-lite' ),
    heading2: __( 'Heading 2', 'dokan-lite' ),
    heading3: __( 'Heading 3', 'dokan-lite' ),
    sansSerif: __( 'Sans Serif', 'dokan-lite' ),
    serif: __( 'Serif', 'dokan-lite' ),
    monospace: __( 'Monospace', 'dokan-lite' ),
    bold: __( 'Bold', 'dokan-lite' ),
    italic: __( 'Italic', 'dokan-lite' ),
    underline: __( 'Underline', 'dokan-lite' ),
    strikethrough: __( 'Strikethrough', 'dokan-lite' ),
    link: __( 'Link', 'dokan-lite' ),
    quote: __( 'Quote', 'dokan-lite' ),
    bulletList: __( 'Bullet List', 'dokan-lite' ),
    numberedList: __( 'Numbered List', 'dokan-lite' ),
    alignLeft: __( 'Align Left', 'dokan-lite' ),
    image: __( 'Image', 'dokan-lite' ),
    redo: __( 'Redo', 'dokan-lite' ),
    undo: __( 'Undo', 'dokan-lite' ),
    more: __( 'More', 'dokan-lite' ),
    enterUrl: __( 'Enter URL:', 'dokan-lite' ),
    enterImageUrl: __( 'Enter image URL:', 'dokan-lite' ),
} );

export * from '../../node_modules/@wedevs/plugin-ui/dist/index.js';

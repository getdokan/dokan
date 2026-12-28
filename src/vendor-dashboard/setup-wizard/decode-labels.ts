import { decodeEntities } from '@wordpress/html-entities';
import type { SettingsElement } from '@wedevs/plugin-ui';

const LABEL_KEYS = [ 'title', 'label', 'placeholder', 'declaration', 'note' ];

const decodeNode = ( node: unknown ): unknown => {
    if ( Array.isArray( node ) ) {
        return node.map( decodeNode );
    }

    if ( ! node || 'object' !== typeof node ) {
        return node;
    }

    const { type } = node as { type?: string };

    return Object.fromEntries(
        Object.entries( node ).map( ( [ key, item ] ) => {
            // What the vendor typed stays untouched.
            if ( 'value' === key || 'default' === key ) {
                return [ key, item ];
            }

            // A field's description is printed as HTML, so only headings are decoded.
            const isLabel =
                LABEL_KEYS.includes( key ) ||
                ( 'description' === key &&
                    ( 'page' === type || 'section' === type ) );

            return [
                key,
                isLabel && 'string' === typeof item
                    ? decodeEntities( item )
                    : decodeNode( item ),
            ];
        } )
    );
};

// PHP escapes the labels and React escapes them again, so an apostrophe would show as `&#039;`.
export default function decodeLabels(
    schema: SettingsElement[]
): SettingsElement[] {
    return decodeNode( schema ) as SettingsElement[];
}

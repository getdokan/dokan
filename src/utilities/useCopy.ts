import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { toast } from '@wedevs/plugin-ui';

export const copyText = async ( text: string ): Promise< boolean > => {
    try {
        if ( window.isSecureContext && window.navigator?.clipboard ) {
            await window.navigator.clipboard.writeText( text );
            return true;
        }
    } catch ( error ) {
        // Fall through to the selection-based copy below.
    }

    // The Clipboard API needs HTTPS; a local http site still copies through a selection.
    const area = document.createElement( 'textarea' );
    area.value = text;
    area.setAttribute( 'readonly', '' );
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild( area );
    area.select();

    let copied = false;
    try {
        copied = document.execCommand( 'copy' );
    } catch ( error ) {
        copied = false;
    }
    document.body.removeChild( area );

    return copied;
};

// Copies on click and reports it for two seconds; shared by the token buttons and the in-field icon.
export const useCopy = ( text: string ) => {
    const [ copied, setCopied ] = useState( false );
    const timer = useRef< number >();

    useEffect( () => () => window.clearTimeout( timer.current ), [] );

    const copy = async () => {
        if ( ! ( await copyText( text ) ) ) {
            toast.error(
                __(
                    'Could not copy. Select the text and copy it.',
                    'dokan-lite'
                )
            );
            return;
        }

        setCopied( true );
        window.clearTimeout( timer.current );
        timer.current = window.setTimeout( () => setCopied( false ), 2000 );
    };

    return { copied, copy };
};

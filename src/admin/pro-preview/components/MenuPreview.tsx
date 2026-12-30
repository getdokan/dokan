import { useEffect, useRef, useState } from '@wordpress/element';
import config from '../config';
import PreviewDialog from './PreviewDialog';

const QUERY_ARG = 'dokan_pro_preview';
const MENU_LINKS = `#adminmenu a[href*="${ QUERY_ARG }="]`;

// Pro pages in the Dokan menu. On a Dokan screen the popup opens over the current page; from elsewhere the link loads the dashboard with it open.
const MenuPreview = () => {
    const items = config.menuItems;
    const [ id, setId ] = useState(
        items[ config.openItem ] ? config.openItem : ''
    );
    const [ open, setOpen ] = useState( Boolean( id ) );
    const opener = useRef< HTMLElement | null >( null );

    useEffect( () => {
        // The popup is open now; a reload or a shared address should not open it again.
        if ( window.location.search.includes( QUERY_ARG + '=' ) ) {
            const url = new URL( window.location.href );
            url.searchParams.delete( QUERY_ARG );
            window.history.replaceState( window.history.state, '', url );

            // Dokan's menu script marked the clicked item as the open page, but the page is the dashboard.
            document
                .querySelectorAll( MENU_LINKS )
                .forEach(
                    ( link ) =>
                        link.parentElement?.classList.remove( 'current' )
                );
        }

        const onClick = ( event: MouseEvent ): void => {
            const link = (
                event.target as Element | null
             )?.closest?.< HTMLAnchorElement >( MENU_LINKS );
            if (
                ! link ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.button
            ) {
                return;
            }

            const next = new URL( link.href ).searchParams.get( QUERY_ARG );
            if ( ! next || ! items[ next ] ) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            opener.current = link;

            // On phones the open menu would cover the popup.
            const toggle = document.querySelector< HTMLElement >(
                '.wp-responsive-open #wp-admin-bar-menu-toggle a'
            );
            if ( toggle ) {
                toggle.click();
                opener.current = toggle;
            }

            setId( next );
            setOpen( true );
        };

        document.addEventListener( 'click', onClick, true );

        return () => document.removeEventListener( 'click', onClick, true );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [] );

    const onOpenChange = ( next: boolean ): void => {
        setOpen( next );
        if ( ! next ) {
            window.setTimeout( () => opener.current?.focus(), 200 );
        }
    };

    return id ? (
        <PreviewDialog
            key={ id }
            feature={ items[ id ] }
            open={ open }
            onOpenChange={ onOpenChange }
        />
    ) : null;
};

export default MenuPreview;

import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from '@wedevs/plugin-ui';
import { campaign, linkOnHover, prefersReducedMotion } from './config';

type IconState = { step: number; icon: number };
type SetIconState = ( state: IconState ) => void;
type WatchedRow = {
    node: HTMLElement;
    plays: number;
    inView: boolean;
    update: () => void;
};

// The icons of the running campaign. Only one shows at a time.
const icons = campaign?.icons || [];

const ICON_TIME = 1400;
const ICON_ROUNDS = 4;

// Rows on one page work as a team: each shows its own icon and only one moves at a time, from top to bottom.
const rows: WatchedRow[] = [];
let rowTimer: number | undefined;
let lastRow: WatchedRow | null = null;
// The icon of the row that was clicked, so its popup starts with the same one.
let openedIcon = 0;

export const getOpenedIcon = (): number => openedIcon;

const playNextRow = (): void => {
    // Rows pause while a popup is open.
    if (
        document.hidden ||
        document.querySelector( '.dokan-pro-preview-dialog' )
    ) {
        return;
    }

    const limit =
        rows.length > 1 ? ICON_ROUNDS : icons.length * ICON_ROUNDS + 1;
    const ready = rows.filter( ( row ) => row.inView && row.plays < limit );
    if ( ! ready.length ) {
        window.clearInterval( rowTimer );
        rowTimer = undefined;
        return;
    }

    const next =
        ready.find(
            ( row ) =>
                rows.indexOf( row ) > ( lastRow ? rows.indexOf( lastRow ) : -1 )
        ) || ready[ 0 ];
    next.plays++;
    lastRow = next;
    next.update();
};

const startRows = (): void => {
    if ( ! rowTimer ) {
        rowTimer = window.setInterval( playNextRow, ICON_TIME );
        playNextRow();
    }
};

const orderRows = (): void => {
    rows.sort( ( a, b ) =>
        // eslint-disable-next-line no-bitwise
        a.node.compareDocumentPosition( b.node ) &
        Node.DOCUMENT_POSITION_FOLLOWING
            ? -1
            : 1
    );
    rows.forEach( ( row ) => row.update() );
};

const watchRow = ( node: HTMLElement, setState: SetIconState ) => {
    const preview = node.closest( '.dokan-pro-preview' );
    if ( ! preview ) {
        return undefined;
    }

    const row: WatchedRow = {
        node,
        plays: 0,
        inView: false,
        update: () => undefined,
    };
    const ownIcon = (): number =>
        linkOnHover || rows.length > 1
            ? rows.indexOf( row )
            : Math.max( 0, row.plays - 1 );
    row.update = () => setState( { step: row.plays - 1, icon: ownIcon() } );
    rows.push( row );
    orderRows();

    const remember = (): void => {
        openedIcon = ownIcon();
    };
    preview.addEventListener( 'click', remember );

    const stop = (): void => {
        preview.removeEventListener( 'click', remember );
        rows.splice( rows.indexOf( row ), 1 );
        orderRows();
    };

    // The offer is hidden until hover, so its icon moves once each time it shows.
    if ( linkOnHover ) {
        const play = (): void => {
            row.plays++;
            row.update();
        };
        preview.addEventListener( 'mouseenter', play );
        preview.addEventListener( 'focusin', play );

        return () => {
            preview.removeEventListener( 'mouseenter', play );
            preview.removeEventListener( 'focusin', play );
            stop();
        };
    }

    const observer = new window.IntersectionObserver(
        ( entries ) => {
            row.inView = entries[ entries.length - 1 ].isIntersecting;
            if ( row.inView && ! prefersReducedMotion() ) {
                startRows();
            }
        },
        { threshold: 0.6 }
    );
    observer.observe( node );

    return () => {
        observer.disconnect();
        stop();
    };
};

// A button in a popup or card is alone, so its icons take turns for four rounds once it is in view.
const watchButton = (
    node: HTMLElement,
    setState: SetIconState,
    start: number
) => {
    if ( prefersReducedMotion() ) {
        return undefined;
    }

    const last = icons.length * ICON_ROUNDS;
    let timer: number | undefined;
    const observer = new window.IntersectionObserver(
        ( entries ) => {
            if ( ! entries.some( ( entry ) => entry.isIntersecting ) ) {
                return;
            }
            observer.disconnect();
            let next = 0;
            setState( { step: next, icon: start } );
            timer = window.setInterval( () => {
                next++;
                setState( { step: next, icon: start + next } );
                if ( next >= last ) {
                    window.clearInterval( timer );
                }
            }, ICON_TIME );
        },
        { threshold: 0.6 }
    );

    // The card on a preview page is hidden until hover, so its icons wait for that.
    const page = node.closest( '.dokan-pro-preview-page' );
    const watch = (): void => {
        if ( ! timer ) {
            observer.observe( node );
        }
    };
    if (
        page &&
        window.matchMedia( '(hover: hover)' ).matches &&
        ! page.matches( ':hover, :focus-within' )
    ) {
        page.addEventListener( 'mouseenter', watch );
        page.addEventListener( 'focusin', watch );
    } else {
        watch();
    }

    return () => {
        page?.removeEventListener( 'mouseenter', watch );
        page?.removeEventListener( 'focusin', watch );
        observer.disconnect();
        window.clearInterval( timer );
    };
};

const CampaignIcon = ( {
    row,
    start = 0,
}: {
    row?: boolean;
    start?: number;
} ) => {
    const [ { step, icon }, setState ] = useState< IconState >( {
        step: -1,
        icon: start,
    } );
    const ref = useRef< HTMLSpanElement >( null );

    useEffect( () => {
        if ( ! ref.current ) {
            return undefined;
        }

        return row
            ? watchRow( ref.current, setState )
            : watchButton( ref.current, setState, start );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [] );

    if ( ! icons.length ) {
        return null;
    }

    const shape = icons[ icon % icons.length ];
    const moving = step < 0 ? '' : ' is-moving move-' + shape.move;

    return (
        <span
            className="dokan-pro-preview-campaign-icon"
            ref={ ref }
            aria-hidden
        >
            <svg
                key={ step }
                // Dokan's buttons shrink icons to 16px unless a class name has "size-" in it.
                className={ 'dokan-pro-preview-size-18' + moving }
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth={ 2 }
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                { shape.paths.map( ( d ) => (
                    <path
                        key={ d }
                        d={ d }
                        pathLength={ shape.move === 'ray' ? 1 : undefined }
                    />
                ) ) }
            </svg>
        </span>
    );
};

// A link or button text, with the offer added while a campaign runs.
export const campaignText = ( text: string ): string =>
    campaign
        ? sprintf(
              /* translators: 1: link or button text, 2: offer, for example "40% off" */
              __( '%1$s · %2$s', 'dokan-lite' ),
              text,
              campaign.label
          )
        : text;

// Opens the upgrade page in a new tab. `start` is the campaign icon it begins with.
export const UpgradeButton = ( {
    url,
    start,
}: {
    url: string;
    start?: number;
} ) => {
    const text = campaignText( __( 'Upgrade to Pro', 'dokan-lite' ) );

    return (
        <Button onClick={ () => window.open( url, '_blank', 'noopener' ) }>
            { campaign ? (
                <span className="dokan-pro-preview-campaign-button">
                    <CampaignIcon start={ start } />
                    { text }
                </span>
            ) : (
                text
            ) }
        </Button>
    );
};

export const CampaignNote = () =>
    campaign ? (
        <p className="dokan-pro-preview-campaign-note">{ campaign.note }</p>
    ) : null;

export default CampaignIcon;

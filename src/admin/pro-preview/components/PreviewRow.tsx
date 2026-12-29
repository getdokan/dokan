import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import CampaignIcon, { campaignText } from '../campaign';
import { campaign, linkOnHover } from '../config';
import type { PreviewElement } from '../types';
import { CrownIcon } from './Icons';
import PreviewDialog from './PreviewDialog';

// The link on a row. During a campaign it also shows the offer.
export const RowLink = ( {
    title,
    onClick,
}: {
    title: string;
    onClick: () => void;
} ) => {
    const text = campaignText( __( 'Available in Dokan Pro', 'dokan-lite' ) );

    return (
        <button
            type="button"
            className={
                'dokan-pro-preview-link' +
                ( campaign ? ' has-campaign' : '' ) +
                ( linkOnHover ? ' on-hover' : '' )
            }
            aria-haspopup="dialog"
            aria-label={ `${ text }: ${ title }` }
            onClick={ onClick }
        >
            <span className="dokan-pro-preview-link-offer">
                { campaign && <CampaignIcon row /> }
                <span>
                    { text }
                    <span className="dokan-pro-preview-arrow" aria-hidden>
                        →
                    </span>
                </span>
            </span>
        </button>
    );
};

// The icon moves four times. It starts when the row comes into view, because many rows sit low on the page.
const RowIcon = ( { src }: { src: string } ) => {
    const [ current, setCurrent ] = useState( src );
    const ref = useRef< HTMLImageElement >( null );

    useEffect( () => {
        const node = ref.current;
        if ( ! node ) {
            return undefined;
        }

        const observer = new window.IntersectionObserver(
            ( [ entry ] ) => {
                if ( entry.isIntersecting ) {
                    observer.disconnect();
                    setCurrent( src + '?run=' + Date.now() );
                }
            },
            { threshold: 0.6 }
        );
        observer.observe( node );

        return () => observer.disconnect();
    }, [ src ] );

    return (
        <img
            ref={ ref }
            className="dokan-pro-preview-icon"
            src={ current }
            alt=""
        />
    );
};

// A Pro module, shown as a row in the place its settings have in Dokan Pro.
const PreviewRow = ( { element }: { element: PreviewElement } ) => {
    const [ open, setOpen ] = useState( false );
    const methods = element.methods || [];

    return (
        <div className="dokan-pro-preview" id={ element.id }>
            { element.image_url && <RowIcon src={ element.image_url } /> }
            <div className="dokan-pro-preview-text">
                <span className="dokan-pro-preview-title">
                    { element.title }
                    <CrownIcon />
                </span>
                <span className="dokan-pro-preview-description">
                    { element.description }
                </span>
                { methods.length > 0 && (
                    <span className="dokan-pro-preview-methods">
                        { methods.map( ( method, index ) => (
                            <img
                                key={ method.name }
                                src={ method.logo }
                                alt={ method.name }
                                title={ method.name }
                                style={ {
                                    animationDelay: `${
                                        300 + index * 180
                                    }ms, 2200ms`,
                                } }
                            />
                        ) ) }
                    </span>
                ) }
            </div>
            <RowLink
                title={ element.title }
                onClick={ () => setOpen( true ) }
            />
            <PreviewDialog
                feature={ element }
                open={ open }
                onOpenChange={ setOpen }
            />
        </div>
    );
};

export default PreviewRow;

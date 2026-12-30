import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import CampaignIcon, { campaignText } from '../campaign';
import { campaign, linkOnHover } from '../config';
import type { PreviewElement } from '../types';
import { CrownIcon } from './Icons';

// The title with its crown, and the description.
export const RowText = ( {
    element,
    children,
}: {
    element: PreviewElement;
    children?: ReactNode;
} ) => (
    <div className="dokan-pro-preview-text">
        <span className="dokan-pro-preview-title">
            { element.title }
            <CrownIcon />
        </span>
        <span className="dokan-pro-preview-description">
            { element.description }
        </span>
        { children }
    </div>
);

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

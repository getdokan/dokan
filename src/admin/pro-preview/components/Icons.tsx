import { __, sprintf } from '@wordpress/i18n';
import { Check, Crown, FileText } from 'lucide-react';

export const CrownIcon = () => (
    <Crown
        className="dokan-pro-preview-crown"
        strokeWidth={ 2.2 }
        aria-hidden
    />
);

export const CheckList = ( { items }: { items: string[] } ) => (
    <ul className="dokan-pro-preview-list">
        { items.map( ( item ) => (
            <li key={ item }>
                <Check aria-hidden />
                { item }
            </li>
        ) ) }
    </ul>
);

export const DocsLink = ( { url, title }: { url: string; title: string } ) =>
    url ? (
        <a
            className="dokan-pro-preview-docs"
            title={ __( 'View docs', 'dokan-lite' ) }
            href={ url }
            target="_blank"
            rel="noopener noreferrer"
            aria-label={ sprintf(
                /* translators: %s: feature name */
                __( 'View docs: %s (opens in a new tab)', 'dokan-lite' ),
                title
            ) }
        >
            <FileText aria-hidden />
        </a>
    ) : null;

export const PlanLine = ( { plan }: { plan: string } ) => (
    <p className="dokan-pro-preview-plan">
        <CrownIcon />
        { sprintf(
            /* translators: %s: plan name */
            __( 'Available from the %s plan', 'dokan-lite' ),
            plan
        ) }
    </p>
);

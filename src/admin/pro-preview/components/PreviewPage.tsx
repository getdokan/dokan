import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wedevs/plugin-ui';
import { CampaignNote, UpgradeButtonText } from '../campaign';
import type { PreviewElement } from '../types';
import { CheckList, PlanLine } from './Icons';
import PreviewBackground from './PreviewBackground';
import PreviewMedia from './PreviewMedia';

// Keeps the card in view while the page scrolls. The settings box clips its content, so CSS sticky does not work here.
const useCardInView = () => {
    const ref = useRef< HTMLDivElement >( null );

    useEffect( () => {
        const place = (): void => {
            const page = ref.current;
            const card = page?.querySelector< HTMLElement >(
                '.dokan-pro-preview-card'
            );
            if ( ! page || ! card ) {
                return;
            }
            const max = Math.max(
                0,
                page.offsetHeight - card.offsetHeight - 96
            );
            card.style.top =
                Math.min(
                    max,
                    Math.max( 0, 48 - page.getBoundingClientRect().top )
                ) + 'px';
        };

        place();
        window.addEventListener( 'scroll', place, {
            capture: true,
            passive: true,
        } );
        window.addEventListener( 'resize', place );

        return () => {
            window.removeEventListener( 'scroll', place, { capture: true } );
            window.removeEventListener( 'resize', place );
        };
    }, [] );

    return ref;
};

// A page only Dokan Pro has: its settings as a background, and a card that says what it does.
const PreviewPage = ( { element }: { element: PreviewElement } ) => {
    const ref = useCardInView();
    // The card is hidden until hover, so its animation starts when it shows.
    const [ shown, setShown ] = useState( 0 );
    const titleId = element.id + '-title';

    return (
        <div
            className="dokan-pro-preview-page"
            id={ element.id }
            ref={ ref }
            onMouseEnter={ () => setShown( Date.now() ) }
        >
            <PreviewBackground elements={ element.preview_elements || [] } />
            <section
                className="dokan-pro-preview-card"
                aria-labelledby={ titleId }
            >
                <PreviewMedia feature={ element } restartKey={ shown } />
                <h3 id={ titleId }>{ element.title }</h3>
                <p className="dokan-pro-preview-card-text">
                    { element.description }
                </p>
                <CheckList items={ element.points || [] } />
                <PlanLine plan={ element.plan } />
                <div className="dokan-pro-preview-card-actions">
                    <Button
                        variant="outline"
                        onClick={ () => {
                            window.location.href = element.features_url;
                        } }
                    >
                        { __( 'See all Pro features', 'dokan-lite' ) }
                    </Button>
                    <Button
                        onClick={ () =>
                            window.open(
                                element.upgrade_url,
                                '_blank',
                                'noopener'
                            )
                        }
                    >
                        <UpgradeButtonText
                            text={ __( 'Upgrade to Pro', 'dokan-lite' ) }
                        />
                    </Button>
                </div>
                <CampaignNote />
            </section>
        </div>
    );
};

export default PreviewPage;

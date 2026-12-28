import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wedevs/plugin-ui';
import { ChevronLeft } from 'lucide-react';
import CreatingOverlay from './CreatingOverlay';
import { useStepNav } from './step-nav';

type WizardFooterProps = {
    // Resolves to true when the wizard may move on.
    onNext: () => Promise< boolean >;
    busy?: boolean;
    skippable?: boolean;
};

export default function WizardFooter( {
    onNext,
    busy = false,
    skippable = true,
}: WizardFooterProps ) {
    const { next, previous, goTo } = useStepNav();
    const [ advancing, setAdvancing ] = useState( false );
    const isNextReady = 'ready' === next?.key;

    const advance = () => {
        if ( next ) {
            goTo( next );
        }
    };

    const handleNext = async () => {
        setAdvancing( true );

        try {
            if ( await onNext() ) {
                advance();
            }
        } catch ( error ) {
            // The step shows its own error.
        }

        setAdvancing( false );
    };

    return (
        <>
            { advancing && isNextReady && <CreatingOverlay /> }

            <div className="dokan-vsw-step-footer">
                { previous ? (
                    <Button
                        variant="ghost"
                        className="gap-1 border border-transparent text-gray-500 hover:border-gray-200 hover:bg-gray-50 hover:text-gray-900"
                        disabled={ busy || advancing }
                        onClick={ () => goTo( previous ) }
                    >
                        <ChevronLeft
                            size={ 16 }
                            aria-hidden="true"
                            className="fill-none"
                        />
                        { __( 'Back', 'dokan-lite' ) }
                    </Button>
                ) : (
                    <span />
                ) }

                <span className="inline-flex items-center gap-3">
                    { next && skippable && (
                        <Button
                            variant="ghost"
                            className="border border-transparent text-gray-500 hover:border-gray-200 hover:bg-gray-50 hover:text-gray-900"
                            disabled={ busy || advancing }
                            onClick={ advance }
                        >
                            { __( 'Skip', 'dokan-lite' ) }
                        </Button>
                    ) }
                    <Button
                        onClick={ handleNext }
                        disabled={ busy || advancing }
                        className="px-5"
                    >
                        { __( 'Next', 'dokan-lite' ) }
                    </Button>
                </span>
            </div>
        </>
    );
}

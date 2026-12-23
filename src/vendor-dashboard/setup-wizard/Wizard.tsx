import {
    createPortal,
    useCallback,
    useEffect,
    useMemo,
    useState,
} from '@wordpress/element';
import IntroCard from './IntroCard';
import ReadyCard from './ReadyCard';
import SchemaStep from './SchemaStep';
import ProgressRail from './ProgressRail';
import registerWizardFields from './register-fields';
import { StepNavContext } from './step-nav';
import type { WizardBootstrap, WizardStepKey, WizardStepOrder } from './types';

registerWizardFields();

// Every other step renders from its schema, so add-ons can add steps.
const stepCards: Record<
    string,
    ( props: { payload: never } ) => JSX.Element
> = {
    intro: IntroCard,
    ready: ReadyCard,
};

export default function Wizard( { boot }: { boot: WizardBootstrap } ) {
    const shell = boot.shell;
    const order = useMemo( () => shell?.order ?? [], [ shell ] );

    const [ current, setCurrent ] = useState< WizardStepKey >(
        ( shell?.initialStep as WizardStepKey ) ?? 'intro'
    );

    // React replaces the rail PHP printed.
    const [ railHost ] = useState( () => {
        const host = document.getElementById( 'dokan-vsw-rail-mount' );

        if ( host ) {
            host.innerHTML = '';
        }

        return host;
    } );

    const indexOf = useCallback(
        ( step: WizardStepKey ) => order.findIndex( ( s ) => s.key === step ),
        [ order ]
    );

    // The wizard styles depend on these body classes.
    useEffect( () => {
        const { body } = document;
        const entry = order.find( ( s ) => s.key === current );
        const centred = !! entry?.centred;

        Array.from( body.classList ).forEach( ( name ) => {
            if ( name.startsWith( 'dokan-vsw-step-' ) ) {
                body.classList.remove( name );
            }
        } );

        body.classList.add( `dokan-vsw-step-${ entry?.stepArg ?? current }` );
        body.classList.toggle( 'dokan-vsw-center', centred );
        body.classList.toggle( 'dokan-vsw-form', ! centred );

        // Show only the add-on output of the current step.
        document
            .querySelectorAll< HTMLElement >( '.dokan-vsw-step-extra' )
            .forEach( ( extra ) => {
                extra.hidden = extra.dataset.step !== entry?.stepArg;
            } );
    }, [ current, order ] );

    const go = useCallback(
        ( entry: WizardStepOrder, push = true ) => {
            const step = entry.key as WizardStepKey;

            // A step without a React payload opens as a normal page.
            if ( ! boot.steps[ step ] ) {
                window.location.assign( entry.url );
                return;
            }

            if ( push ) {
                window.history.pushState(
                    { dokanWizardStep: step },
                    '',
                    entry.url
                );
            }

            setCurrent( step );
            window.scrollTo( { top: 0 } );
        },
        [ boot.steps ]
    );

    // The first history entry needs a step too, or Back can't return to it.
    useEffect( () => {
        window.history.replaceState(
            { ...window.history.state, dokanWizardStep: current },
            ''
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [] );

    useEffect( () => {
        const onPop = ( event: PopStateEvent ) => {
            const step = ( event.state as { dokanWizardStep?: WizardStepKey } )
                ?.dokanWizardStep;
            const entry = order.find( ( s ) => s.key === step );

            if ( entry && step && boot.steps[ step ] ) {
                go( entry, false );
            }
        };

        window.addEventListener( 'popstate', onPop );
        return () => window.removeEventListener( 'popstate', onPop );
    }, [ boot.steps, go, order ] );

    const neighbour = ( relative: number ): WizardStepOrder | undefined =>
        order[ indexOf( current ) + relative ];

    const nav = {
        next: neighbour( 1 ),
        previous: neighbour( -1 ),
        goTo: go,
    };

    const payload = boot.steps[ current ];
    const Step = stepCards[ current ] ?? ( payload?.schema && SchemaStep );

    if ( ! payload || ! Step ) {
        return null;
    }

    return (
        <StepNavContext.Provider value={ nav }>
            { railHost &&
                createPortal(
                    <ProgressRail order={ order } current={ current } />,
                    railHost
                ) }

            { /* The key gives each step its own state. */ }
            <Step key={ current } payload={ payload } />
        </StepNavContext.Provider>
    );
}

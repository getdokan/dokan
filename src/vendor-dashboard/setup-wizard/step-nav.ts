import { createContext, useContext } from '@wordpress/element';
import type { WizardStepOrder } from './types';

export type StepNav = {
    next?: WizardStepOrder;
    previous?: WizardStepOrder;
    goTo: ( step: WizardStepOrder ) => void;
};

export const StepNavContext = createContext< StepNav | null >( null );

export const useStepNav = (): StepNav => {
    const nav = useContext( StepNavContext );

    if ( ! nav ) {
        throw new Error( 'useStepNav must be used inside the wizard shell.' );
    }

    return nav;
};

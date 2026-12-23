import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import Wizard from './Wizard';
import decodeLabels from './decode-labels';
import { getWizardBootstrap } from './types';
import './style.scss';

domReady( () => {
    const mount = document.getElementById( 'dokan-setup-wizard-step' );
    const boot = getWizardBootstrap();

    if ( ! mount || ! boot?.steps ) {
        return;
    }

    // Decoded once: a step updates its schema in place, and a fresh copy on every visit would lose that.
    Object.values( boot.steps ).forEach( ( step ) => {
        if ( step?.schema ) {
            step.schema = decodeLabels( step.schema );
        }
    } );

    createRoot( mount ).render( <Wizard boot={ boot } /> );
} );

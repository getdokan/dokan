import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import Layout from './components/Layout';
import './style.css';

domReady( () => {
    const rootEl = document.getElementById(
        'dokan-vendor-dashboard-layout-root'
    );

    if ( rootEl ) {
        createRoot( rootEl ).render( <Layout /> );
    }
} );

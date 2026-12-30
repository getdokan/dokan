import { createRoot } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import domReady from '@wordpress/dom-ready';
import { ThemeProvider } from '@wedevs/plugin-ui';
import config from './config';
import type { PreviewElement } from './types';
import ColorCustomizerPreview from './components/ColorCustomizerPreview';
import MenuPreview from './components/MenuPreview';
import PreviewAction from './components/PreviewAction';
import PreviewPage from './components/PreviewPage';
import PreviewRow from './components/PreviewRow';
import PreviewSetting from './components/PreviewSetting';
import './style.scss';

/*
 * Dokan Pro features shown as previews in Dokan Lite's admin.
 *
 * This script is only loaded when Dokan Pro is not active. The settings screen
 * fires `dokan_settings_<variant>_field` for every element, so each preview
 * variant sent by `Admin\ProPreview\Hooks` is drawn by one component below.
 */

const variants = {
    // A Pro module, in the place its settings have in Dokan Pro.
    row: PreviewRow,
    // One Pro setting on a free page.
    setting: PreviewSetting,
    // A page only Dokan Pro has.
    page: PreviewPage,
    // Two rows that only appear inside the background of a preview page.
    color_customizer: ColorCustomizerPreview,
    action: PreviewAction,
};

Object.entries( variants ).forEach( ( [ variant, Component ] ) =>
    addFilter(
        `dokan_settings_pro_preview_${ variant }_field`,
        `dokan-lite/pro-preview-${ variant }`,
        ( _defaultComponent: React.ReactNode, element: PreviewElement ) => (
            <Component element={ element } />
        )
    )
);

// The popups of the Pro pages in the Dokan menu, on every Dokan admin screen.
domReady( () => {
    if ( ! Object.keys( config.menuItems ).length ) {
        return;
    }

    const container = document.createElement( 'div' );
    container.id = 'dokan-pro-preview-root';
    document.body.appendChild( container );

    createRoot( container ).render(
        <ThemeProvider
            pluginId="dokan-pro-preview"
            tokens={ {
                primary: 'var(--dokan-button-background-color, #7047EB)',
                primaryForeground: 'var(--dokan-button-text-color, #ffffff)',
            } }
        >
            <MenuPreview />
        </ThemeProvider>
    );
} );

import { createRoot } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import domReady from '@wordpress/dom-ready';
import { ThemeProvider, type SettingsElement } from '@wedevs/plugin-ui';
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

// A Pro module, in the place its settings have in Dokan Pro.
addFilter(
    'dokan_settings_pro_preview_row_field',
    'dokan-lite/pro-preview-row',
    ( _defaultComponent: React.ReactNode, element: PreviewElement ) => (
        <PreviewRow element={ element } />
    )
);

// One Pro setting on a free page.
addFilter(
    'dokan_settings_pro_preview_setting_field',
    'dokan-lite/pro-preview-setting',
    ( _defaultComponent: React.ReactNode, element: PreviewElement ) => (
        <PreviewSetting element={ element } />
    )
);

// A page only Dokan Pro has.
addFilter(
    'dokan_settings_pro_preview_page_field',
    'dokan-lite/pro-preview-page',
    ( _defaultComponent: React.ReactNode, element: PreviewElement ) => (
        <PreviewPage element={ element } />
    )
);

// Two rows that only appear inside the background of a preview page.
addFilter(
    'dokan_settings_pro_preview_color_customizer_field',
    'dokan-lite/pro-preview-color-customizer',
    ( _defaultComponent: React.ReactNode, element: SettingsElement ) => (
        <ColorCustomizerPreview element={ element } />
    )
);
addFilter(
    'dokan_settings_pro_preview_action_field',
    'dokan-lite/pro-preview-action',
    ( _defaultComponent: React.ReactNode, element: SettingsElement ) => (
        <PreviewAction element={ element } />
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

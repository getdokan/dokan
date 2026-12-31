import { registerBlockType } from '@wordpress/blocks';
import { storeBlockIcon } from '../shared/block-icons';
import { InspectorControls } from '@wordpress/block-editor';
import {
    PanelBody,
    RangeControl,
    SelectControl,
    TextControl,
    ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import SSREdit from '../shared/ssr-edit';
import type { StoreBlockEditProps } from '../shared/types';
import metadata from './block.json';
import './style.scss';

type StoreTabContentAttributes = {
    columns: number;
    showPagination: boolean;
    previewTab: string;
    noProductsText: string;
    showSearchSorting?: boolean;
};

type TabOption = { value: string; label: string };

type StoreTabPreview = { tabs?: TabOption[]; showSearchSorting?: boolean };

const storeTabPreview = (): StoreTabPreview =>
    (
        window as unknown as {
            dokanStoreTabPreview?: StoreTabPreview;
        }
     ).dokanStoreTabPreview ?? {};

/*
 * The store tabs are server-side — extensions add theirs through
 * `dokan_store_tabs` — so Blocks\Manager hands the editor the list.
 */
const previewTabs = (): TabOption[] => {
    const tabs = storeTabPreview().tabs;

    return tabs?.length
        ? tabs
        : [ { value: 'products', label: __( 'Products', 'dokan-lite' ) } ];
};

registerBlockType( metadata.name, {
    icon: storeBlockIcon( metadata.name ),
    edit: ( {
        attributes,
        setAttributes,
    }: StoreBlockEditProps< StoreTabContentAttributes > ) => (
        <SSREdit
            name={ metadata.name }
            attributes={ attributes }
            setAttributes={ setAttributes }
            unsetOnReset={ [ 'showSearchSorting' ] }
        >
            <InspectorControls>
                <PanelBody title={ __( 'Settings', 'dokan-lite' ) }>
                    <RangeControl
                        label={ __( 'Columns', 'dokan-lite' ) }
                        help={ __(
                            'Set to 0 to use the theme default.',
                            'dokan-lite'
                        ) }
                        value={ attributes.columns ?? 0 }
                        onChange={ ( columns ) =>
                            setAttributes( { columns: Number( columns ) || 0 } )
                        }
                        min={ 0 }
                        max={ 6 }
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                    />
                    <ToggleControl
                        label={ __( 'Show pagination', 'dokan-lite' ) }
                        checked={ !! attributes.showPagination }
                        onChange={ ( showPagination ) =>
                            setAttributes( { showPagination } )
                        }
                        __nextHasNoMarginBottom
                    />
                    <ToggleControl
                        label={ __( 'Show search and sorting', 'dokan-lite' ) }
                        help={ __(
                            'Shows the product search and sorting bar above the products. Until changed here, it follows "Hide product filter" in the Customizer.',
                            'dokan-lite'
                        ) }
                        // Unset follows the "Hide product filter" setting.
                        checked={
                            attributes.showSearchSorting ??
                            storeTabPreview().showSearchSorting !== false
                        }
                        onChange={ ( showSearchSorting ) =>
                            setAttributes( { showSearchSorting } )
                        }
                        __nextHasNoMarginBottom
                    />

                    <SelectControl
                        label={ __( 'Preview tab', 'dokan-lite' ) }
                        help={ __(
                            'The tab to preview here. Visitors see the tab they open.',
                            'dokan-lite'
                        ) }
                        value={ attributes.previewTab ?? 'products' }
                        options={ previewTabs() }
                        onChange={ ( previewTab ) =>
                            setAttributes( { previewTab } )
                        }
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                    />
                    <TextControl
                        label={ __( 'No products message', 'dokan-lite' ) }
                        help={ __(
                            'Leave empty for the default.',
                            'dokan-lite'
                        ) }
                        placeholder={ __(
                            'No products were found of this vendor!',
                            'dokan-lite'
                        ) }
                        value={ attributes.noProductsText ?? '' }
                        onChange={ ( noProductsText ) =>
                            setAttributes( { noProductsText } )
                        }
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                    />
                </PanelBody>
            </InspectorControls>
        </SSREdit>
    ),
    save: () => null,
} );

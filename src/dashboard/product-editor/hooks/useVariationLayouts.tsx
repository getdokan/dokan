import { useWindowDimensions } from '@src/hooks';
import { useMemo } from '@wordpress/element';
import { FormItem, LayoutItem } from '../types';
import {
    buildLayoutTree,
    collectUsedFields,
    getRemainingFields,
    injectSectionHeadings,
    layoutBuilder,
    resolveResponsiveLayout,
} from '../utils';

/**
 * Get the variation form layouts from the PHP-defined localized data.
 */
function getVariationFormLayouts(): LayoutItem[] {
    // @ts-ignore
    return dokanProductEditor?.variation_form_layouts ?? [];
}

/**
 * Custom hook to manage variation form layouts.
 *
 * Consumes a flat layout definition from PHP (via `dokan_product_editor_variation_layouts` filter),
 * builds a nested tree, resolves responsive layouts, and applies visibility/dependency logic.
 * Follows the same pattern as the main product `useLayouts` hook.
 * @param formItems
 * @param product
 */
const useVariationLayouts = (
    formItems: FormItem[],
    product: Record< string, any >
) => {
    const { width } = useWindowDimensions();
    const formLayout = getVariationFormLayouts();

    // Resolve responsive layouts for items that have breakpoints.
    const resolvedLayout = useMemo( () => {
        if ( ! width ) {
            return formLayout;
        }
        return formLayout.map( ( item ) => {
            if ( ! item.responsive?.length ) {
                return item;
            }
            const resolved = resolveResponsiveLayout( item, width );
            return { ...item, layout: resolved };
        } );
    }, [ formLayout, width ] );

    // Build the layout structure from the flat PHP layout array.
    const layoutStructure = useMemo( () => {
        const tree = buildLayoutTree( resolvedLayout, null );

        // Inject label/description from formItems into sections that have withHeader.
        const withHeadings = tree.map( ( node: any ) => {
            return injectSectionHeadings( node, formItems );
        } );

        // Handle custom fields not placed in the layout.
        const usedFields = collectUsedFields( withHeadings );
        const customFormItems = formItems.filter( ( item ) => item.is_custom );
        const remainingFieldsBySection = getRemainingFields(
            customFormItems,
            usedFields
        );

        // Build a set of custom section IDs (sections created by users).
        const customSectionIds = new Set(
            formItems
                .filter( ( item ) => {
                    return item.type === 'section' && item.is_custom;
                } )
                .map( ( item ) => item.id )
        );

        // Separate remaining fields into two groups:
        // 1. Fields in predefined sections → render flat (no wrapper).
        const flatFields: string[] = [];

        (
            Object.entries( remainingFieldsBySection ) as [ string, string[] ][]
         ).forEach( ( [ sectionId, fieldIds ] ) => {
            // if section is not custom, add fields to flatFields
            if ( ! customSectionIds.has( sectionId ) ) {
                flatFields.push( ...fieldIds );
            }
        } );

        let updatedLayouts = [ ...withHeadings ];
        if ( flatFields.length > 0 ) {
            updatedLayouts = [ ...updatedLayouts, ...flatFields ];
        }

        return updatedLayouts;
    }, [ resolvedLayout, formItems ] );

    // Apply product-dependent visibility and dependency filtering.
    const formLayouts = useMemo( () => {
        return {
            fields: layoutBuilder( layoutStructure, formItems, product ),
        };
    }, [ layoutStructure, formItems, product ] );

    return {
        formLayouts,
    };
};

export default useVariationLayouts;

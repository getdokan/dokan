import { useToast } from '@getdokan/dokan-ui';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
// @ts-ignore
import productEditorStore from '@dokan/stores/product-editor';
import { VariationType } from '../types';

/**
 * Hook that provides variation state and actions from the Redux store.
 * Drop-in replacement for the old useVariationContext().
 *
 * @param {number} productId - The ID of the product.
 */
export function useVariations( productId: number ) {
    const toast = useToast();

    const { variations, isLoading, pagination } = useSelect(
        ( select ) => ( {
            variations: select( productEditorStore ).getVariations( productId ),
            isLoading:
                select( productEditorStore ).isVariationsLoading( productId ),
            pagination:
                select( productEditorStore ).getVariationsPagination(
                    productId
                ),
        } ),
        [ productId ]
    );

    const dispatch = useDispatch( productEditorStore );

    const saveVariation = useCallback(
        async ( variation: VariationType, data: Record< string, any > ) => {
            try {
                await dispatch.saveVariation( variation, data );
                toast( {
                    type: 'success',
                    title: __( 'Variation saved successfully', 'dokan-lite' ),
                } );
            } catch ( error: any ) {
                // eslint-disable-next-line no-console
                console.error( 'Error saving variation:', error );
                toast( {
                    type: 'error',
                    title:
                        decodeEntities( error?.message ?? '' ) ||
                        __( 'Error saving variation', 'dokan-lite' ),
                } );
            }
        },
        [ dispatch, toast ]
    );

    const generateVariations = useCallback( async () => {
        if (
            // eslint-disable-next-line no-alert
            ! confirm(
                __(
                    'Are you sure you want to generate variations? This will overwrite existing variations.',
                    'dokan-lite'
                )
            )
        ) {
            return;
        }
        try {
            await dispatch.generateVariations( productId );
            toast( {
                type: 'success',
                title: __( 'Variations generated successfully', 'dokan-lite' ),
            } );
        } catch ( error: any ) {
            // eslint-disable-next-line no-console
            console.error( 'Error generating variations:', error );
            toast( {
                type: 'error',
                title:
                    decodeEntities( error?.message ?? '' ) ||
                    __( 'Error generating variations', 'dokan-lite' ),
            } );
        }
    }, [ productId, dispatch, toast ] );

    const addVariation = useCallback( async () => {
        try {
            await dispatch.addVariation( productId );
            toast( {
                type: 'success',
                title: __( 'Variation added successfully', 'dokan-lite' ),
            } );
        } catch ( error: any ) {
            // eslint-disable-next-line no-console
            console.error( 'Error adding variation:', error );
            toast( {
                type: 'error',
                title:
                    decodeEntities( error?.message ?? '' ) ||
                    __( 'Error adding variation', 'dokan-lite' ),
            } );
        }
    }, [ productId, dispatch, toast ] );

    const updateVariation = useCallback(
        ( variation: VariationType ) => {
            dispatch.setVariation( productId, variation );
        },
        [ productId, dispatch ]
    );

    const removeVariation = useCallback(
        async ( variation: VariationType ) => {
            if (
                // eslint-disable-next-line no-alert
                ! confirm(
                    __(
                        'Are you sure you want to remove this variation?',
                        'dokan-lite'
                    )
                )
            ) {
                return;
            }
            try {
                await dispatch.removeVariation( variation );
                toast( {
                    type: 'success',
                    title: __( 'Variation removed successfully', 'dokan-lite' ),
                } );
            } catch ( error: any ) {
                // eslint-disable-next-line no-console
                console.error( 'Error removing variation:', error );
                toast( {
                    type: 'error',
                    title:
                        decodeEntities( error?.message ?? '' ) ||
                        __( 'Error removing variation', 'dokan-lite' ),
                } );
            }
        },
        [ dispatch, toast ]
    );

    const bulkEditVariations = useCallback(
        async ( bulkAction: string, data: Record< string, any > = {} ) => {
            try {
                await dispatch.bulkEditVariations(
                    productId,
                    bulkAction,
                    data
                );
                toast( {
                    type: 'success',
                    title: __(
                        'Bulk action applied successfully',
                        'dokan-lite'
                    ),
                } );
            } catch ( error: any ) {
                toast( {
                    type: 'error',
                    title:
                        decodeEntities( error?.message ?? '' ) ||
                        __( 'Error applying bulk action', 'dokan-lite' ),
                } );
            }
        },
        [ productId, dispatch, toast ]
    );

    const goToPage = useCallback(
        async ( page: number ) => {
            const perPage = pagination?.perPage || 10;
            try {
                await dispatch.fetchVariations( productId, page, perPage );
            } catch ( error: any ) {
                toast( {
                    type: 'error',
                    title:
                        decodeEntities( error?.message ?? '' ) ||
                        __( 'Error fetching variations', 'dokan-lite' ),
                } );
            }
        },
        [ productId, dispatch, toast, pagination?.perPage ]
    );

    const reorderVariations = useCallback(
        async ( reordered: VariationType[] ) => {
            // Number the cards from their page offset, 1-based as the legacy editor does.
            const startOrder =
                ( ( pagination?.currentPage || 1 ) - 1 ) *
                    ( pagination?.perPage || 10 ) +
                1;
            try {
                await dispatch.reorderVariations(
                    productId,
                    reordered,
                    startOrder
                );
            } catch ( error: any ) {
                toast( {
                    type: 'error',
                    title:
                        decodeEntities( error?.message ?? '' ) ||
                        __( 'Error reordering variations', 'dokan-lite' ),
                } );
            }
        },
        [
            productId,
            dispatch,
            toast,
            pagination?.currentPage,
            pagination?.perPage,
        ]
    );

    const defaultPagination = {
        totalCount: 0,
        totalPages: 1,
        currentPage: 1,
        perPage: 10,
    };

    return {
        variations: variations || [],
        saveVariation,
        generateVariations,
        addVariation,
        updateVariation,
        removeVariation,
        bulkEditVariations,
        reorderVariations,
        goToPage,
        pagination: pagination || defaultPagination,
        isLoading,
    };
}

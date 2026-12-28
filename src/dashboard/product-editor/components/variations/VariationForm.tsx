import { DokanButton, DokanModal, Select } from '@src/components';
import { SimpleInput, useToast } from '@getdokan/dokan-ui';
import { useDispatch } from '@wordpress/data';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
// @ts-ignore
import productEditorStore from '@dokan/stores/product-editor';
import { useVariations } from '../../hooks/useVariations';
import { Attribute, VariationType } from '../../types';
import VariationCard from './VariationCard';

interface BulkActions {
    label: string;
    options: {
        label: string;
        value: string;
        // An action added through the `dokan_product_editor_variation_bulk_actions` filter names the prompt it needs.
        input?: 'value' | 'percent';
    }[];
}

type BulkActionType = BulkActions[] | BulkActions[ 'options' ];

const initialOptions = [
    {
        label: __( 'Add variation', 'dokan-lite' ),
        value: 'add_variation',
    },
    {
        label: __( 'Create variations from all attributes', 'dokan-lite' ),
        value: 'link_all_variations',
    },
];

// Actions that need a single value prompt.
const VALUE_ACTIONS = [
    'variable_regular_price',
    'variable_sale_price',
    'variable_stock',
    'variable_download_limit',
    'variable_download_expiry',
];

// Actions that need a value or percentage prompt.
const PERCENT_ACTIONS = [
    'variable_regular_price_increase',
    'variable_regular_price_decrease',
    'variable_sale_price_increase',
    'variable_sale_price_decrease',
];

type ModalType = 'confirm' | 'value' | 'percent' | 'schedule';

type ModalConfig = {
    type: ModalType;
    action: string;
} | null;

const VariationForm = ( {
    productId,
    attributes,
}: {
    productId: number;
    attributes: Attribute[];
} ) => {
    const {
        generateVariations,
        addVariation,
        bulkEditVariations,
        reorderVariations,
        goToPage,
        pagination,
        variations,
        isLoading: isVariationsLoading,
    } = useVariations( productId );
    const { saveProduct } = useDispatch( productEditorStore );
    const toast = useToast();
    const [ selectedAction, setSelectedAction ] = useState< any >( null );
    const [ isLoading, setIsLoading ] = useState( false );

    // Drag-and-drop reorder state.
    const dragIndexRef = useRef< number | null >( null );
    const [ dragOverIndex, setDragOverIndex ] = useState< number | null >(
        null
    );

    const handleDragStart = useCallback( ( index: number ) => {
        dragIndexRef.current = index;
    }, [] );

    const handleDragEnter = useCallback( ( index: number ) => {
        setDragOverIndex( index );
    }, [] );

    const handleDragOver = useCallback( ( e: React.DragEvent ) => {
        e.preventDefault();
    }, [] );

    const handleDrop = useCallback( () => {
        const from = dragIndexRef.current;
        const to = dragOverIndex;

        if ( from === null || to === null || from === to ) {
            dragIndexRef.current = null;
            setDragOverIndex( null );
            return;
        }

        const reordered = [ ...variations ];
        const [ moved ] = reordered.splice( from, 1 );
        reordered.splice( to, 0, moved );

        // Persist the new order to the backend.
        void reorderVariations( reordered );
        dragIndexRef.current = null;
        setDragOverIndex( null );
    }, [ variations, dragOverIndex, reorderVariations ] );

    const handleDragEnd = useCallback( () => {
        dragIndexRef.current = null;
        setDragOverIndex( null );
    }, [] );
    const [ bulkActions, setBulkActions ] = useState< BulkActionType >( [
        ...initialOptions,
    ] );

    // Modal state.
    const [ modalConfig, setModalConfig ] = useState< ModalConfig >( null );
    const [ modalValue, setModalValue ] = useState( '' );
    const [ dateFrom, setDateFrom ] = useState( '' );
    const [ dateTo, setDateTo ] = useState( '' );

    const closeModal = useCallback( () => {
        setModalConfig( null );
        setModalValue( '' );
        setDateFrom( '' );
        setDateTo( '' );
    }, [] );

    const getModalTitle = useMemo( () => {
        return ( action: string ): string => {
            const option = bulkActions
                .flatMap( ( g: any ) => g.options )
                .find( ( o ) => o.value === action );
            return option?.label || __( 'Bulk Edit', 'dokan-lite' );
        };
    }, [ bulkActions ] );

    const handleModalConfirm = useCallback( async () => {
        if ( ! modalConfig ) {
            return;
        }

        const { type, action } = modalConfig;
        let data: Record< string, any > = {};

        if ( type === 'confirm' ) {
            data = { allowed: 'true' };
        } else if ( type === 'value' || type === 'percent' ) {
            data = { value: modalValue };
        } else if ( type === 'schedule' ) {
            data = {
                date_from: dateFrom || 'false',
                date_to: dateTo || 'false',
            };
        }

        setIsLoading( true );
        try {
            await bulkEditVariations( action, data );
            setSelectedAction( null );
        } finally {
            setIsLoading( false );
            closeModal();
        }
    }, [
        modalConfig,
        modalValue,
        dateFrom,
        dateTo,
        bulkEditVariations,
        closeModal,
    ] );

    const handleBulkAction = async () => {
        if ( ! selectedAction ) {
            return;
        }

        const localActions: Record< string, () => Promise< void > > = {
            add_variation: addVariation,
            link_all_variations: generateVariations,
        };
        const action = selectedAction.value;
        const actionFunction = localActions[ action ];

        // Local actions — execute directly.
        if ( actionFunction ) {
            setIsLoading( true );
            try {
                // Save the product first so attributes are persisted before variation actions.
                await saveProduct( productId );
                await actionFunction();
                setSelectedAction( null );
            } catch ( error: any ) {
                toast( {
                    type: 'error',
                    title:
                        decodeEntities( error?.message ?? '' ) ||
                        __( 'Error saving product.', 'dokan-lite' ),
                } );
            } finally {
                setIsLoading( false );
            }
            return;
        }

        // Determine modal type and open it.
        if ( action === 'delete_all' ) {
            setModalConfig( { type: 'confirm', action } );
        } else if (
            VALUE_ACTIONS.includes( action ) ||
            selectedAction.input === 'value'
        ) {
            setModalConfig( { type: 'value', action } );
        } else if (
            PERCENT_ACTIONS.includes( action ) ||
            selectedAction.input === 'percent'
        ) {
            setModalConfig( { type: 'percent', action } );
        } else if ( action === 'variable_sale_schedule' ) {
            setModalConfig( { type: 'schedule', action } );
        } else {
            // Toggle actions — no input needed, execute directly.
            setIsLoading( true );
            try {
                await bulkEditVariations( action, {} );
                setSelectedAction( null );
            } finally {
                setIsLoading( false );
            }
        }
    };

    const modalProps = useMemo( () => {
        if ( ! modalConfig ) {
            return null;
        }

        const title = getModalTitle( modalConfig.action );

        switch ( modalConfig.type ) {
            case 'confirm':
                return {
                    dialogTitle: title,
                    confirmationTitle: __(
                        'Delete All Variations',
                        'dokan-lite'
                    ),
                    confirmationDescription: __(
                        'Are you sure you want to delete all variations? This cannot be undone.',
                        'dokan-lite'
                    ),
                    confirmButtonText: __( 'Yes, Delete All', 'dokan-lite' ),
                    confirmButtonVariant: 'danger' as const,
                };
            case 'value':
                return {
                    dialogTitle: title,
                    confirmButtonText: __( 'Apply', 'dokan-lite' ),
                };
            case 'percent':
                return {
                    dialogTitle: title,
                    confirmButtonText: __( 'Apply', 'dokan-lite' ),
                };
            case 'schedule':
                return {
                    dialogTitle: title,
                    confirmButtonText: __( 'Apply', 'dokan-lite' ),
                };
            default:
                return null;
        }
    }, [ modalConfig, getModalTitle ] );

    const modalContent = useMemo( () => {
        if ( ! modalConfig ) {
            return undefined;
        }

        switch ( modalConfig.type ) {
            case 'value':
                return (
                    <div className="flex flex-col gap-2">
                        <SimpleInput
                            label={ __( 'Enter a value:', 'dokan-lite' ) }
                            value={ modalValue }
                            onChange={ ( e ) =>
                                setModalValue( e.target.value )
                            }
                            input={ {
                                id: 'bulk-edit-input',
                                placeholder: __( 'Enter value', 'dokan-lite' ),
                                autoFocus: true,
                            } }
                        />
                    </div>
                );
            case 'percent':
                return (
                    <div className="flex flex-col gap-2">
                        <SimpleInput
                            label={ __(
                                'Enter a value (fixed or %):',
                                'dokan-lite'
                            ) }
                            value={ modalValue }
                            onChange={ ( e ) =>
                                setModalValue( e.target.value )
                            }
                            input={ {
                                id: 'bulk-edit-input',
                                placeholder: __(
                                    'e.g. 10 or 10%',
                                    'dokan-lite'
                                ),
                                autoFocus: true,
                            } }
                        />
                    </div>
                );
            case 'schedule':
                return (
                    <div className="flex flex-col gap-4">
                        <SimpleInput
                            label={ __( 'Sale start date:', 'dokan-lite' ) }
                            value={ dateFrom }
                            onChange={ ( e ) => setDateFrom( e.target.value ) }
                            input={ {
                                id: 'bulk-edit-date-from',
                                type: 'date',
                                autoFocus: true,
                            } }
                        />
                        <SimpleInput
                            label={ __( 'Sale end date:', 'dokan-lite' ) }
                            value={ dateTo }
                            onChange={ ( e ) => setDateTo( e.target.value ) }
                            input={ {
                                id: 'bulk-edit-date-to',
                                type: 'date',
                                autoFocus: true,
                            } }
                        />
                    </div>
                );
            default:
                return undefined;
        }
    }, [ modalConfig, modalValue, dateFrom, dateTo ] );

    useEffect( () => {
        if ( variations.length ) {
            const groups: BulkActions[] = [
                {
                    label: __( 'Actions', 'dokan-lite' ),
                    options: [
                        ...initialOptions,
                        {
                            label: __( 'Delete all variations', 'dokan-lite' ),
                            value: 'delete_all',
                        },
                    ],
                },
                {
                    label: __( 'Status', 'dokan-lite' ),
                    options: [
                        {
                            label: __( 'Toggle "Enabled"', 'dokan-lite' ),
                            value: 'toggle_enabled',
                        },
                        {
                            label: __( 'Toggle "Downloadable"', 'dokan-lite' ),
                            value: 'toggle_downloadable',
                        },
                        {
                            label: __( 'Toggle "Virtual"', 'dokan-lite' ),
                            value: 'toggle_virtual',
                        },
                    ],
                },
                {
                    label: __( 'Pricing', 'dokan-lite' ),
                    options: [
                        {
                            label: __( 'Set regular prices', 'dokan-lite' ),
                            value: 'variable_regular_price',
                        },
                        {
                            label: __(
                                'Increase regular prices (fixed amount or percentage)',
                                'dokan-lite'
                            ),
                            value: 'variable_regular_price_increase',
                        },
                        {
                            label: __(
                                'Decrease regular prices (fixed amount or percentage)',
                                'dokan-lite'
                            ),
                            value: 'variable_regular_price_decrease',
                        },
                        {
                            label: __( 'Set sale prices', 'dokan-lite' ),
                            value: 'variable_sale_price',
                        },
                        {
                            label: __(
                                'Increase sale prices (fixed amount or percentage)',
                                'dokan-lite'
                            ),
                            value: 'variable_sale_price_increase',
                        },
                        {
                            label: __(
                                'Decrease sale prices (fixed amount or percentage)',
                                'dokan-lite'
                            ),
                            value: 'variable_sale_price_decrease',
                        },
                        {
                            label: __(
                                'Set scheduled sale dates',
                                'dokan-lite'
                            ),
                            value: 'variable_sale_schedule',
                        },
                    ],
                },
                {
                    label: __( 'Inventory', 'dokan-lite' ),
                    options: [
                        {
                            label: __( 'Toggle "Manage stock"', 'dokan-lite' ),
                            value: 'toggle_manage_stock',
                        },
                        {
                            label: __( 'Stock', 'dokan-lite' ),
                            value: 'variable_stock',
                        },
                    ],
                },
                {
                    label: __( 'Downloadable products', 'dokan-lite' ),
                    options: [
                        {
                            label: __( 'Download limit', 'dokan-lite' ),
                            value: 'variable_download_limit',
                        },
                        {
                            label: __( 'Download expiry', 'dokan-lite' ),
                            value: 'variable_download_expiry',
                        },
                    ],
                },
            ];

            setBulkActions(
                applyFilters(
                    'dokan_product_editor_variation_bulk_actions',
                    groups,
                    productId
                ) as BulkActions[]
            );
        } else {
            // Same reference on every run, so an empty list does not re-render in a loop.
            setBulkActions( initialOptions );
        }
    }, [ variations, productId ] );

    if (
        ! attributes.some( ( attr ) => attr.variation ) &&
        variations.length === 0
    ) {
        return null;
    }

    return (
        <div className="border-t pt-4 flex flex-col gap-4">
            <div className="flex gap-2 items-center">
                <div className="grow">
                    <Select
                        options={ bulkActions }
                        value={ selectedAction }
                        onChange={ ( val: any ) => setSelectedAction( val ) }
                        placeholder={ __( 'Bulk actions', 'dokan-lite' ) }
                        isClearable
                    />
                </div>
                <DokanButton
                    type="button"
                    variant="secondary"
                    onClick={ handleBulkAction }
                    disabled={ ! selectedAction || isLoading }
                    loading={ isLoading }
                    label={ __( 'Go', 'dokan-lite' ) }
                />
            </div>

            { isVariationsLoading ? (
                <div className="flex flex-col gap-4">
                    { Array.from( { length: 5 } ).map( ( _, idx ) => (
                        <div
                            key={ idx }
                            className="border rounded bg-white shadow-sm overflow-hidden animate-pulse"
                        >
                            <div className="flex justify-between items-center p-3 bg-gray-50 border-b">
                                <div className="flex items-center gap-2">
                                    <div className="h-4 w-4 bg-gray-200 rounded" />
                                    <div className="h-4 w-16 bg-gray-200 rounded" />
                                </div>
                                <div className="flex items-center gap-3">
                                    <div className="h-3 w-14 bg-gray-200 rounded" />
                                    <div className="h-4 w-4 bg-gray-200 rounded" />
                                </div>
                            </div>
                        </div>
                    ) ) }
                </div>
            ) : (
                <div className="flex flex-col gap-4">
                    { variations.map(
                        ( variation: VariationType, idx: number ) => (
                            <VariationCard
                                key={ variation.id }
                                variation={ variation }
                                index={ idx }
                                isDragOver={ dragOverIndex === idx }
                                onDragStart={ handleDragStart }
                                onDragEnter={ handleDragEnter }
                                onDragOver={ handleDragOver }
                                onDrop={ handleDrop }
                                onDragEnd={ handleDragEnd }
                            />
                        )
                    ) }
                </div>
            ) }

            { pagination.totalPages > 1 && (
                <div className="flex items-center justify-between border-t pt-3">
                    <span className="text-sm text-gray-500">
                        { sprintf(
                            /* translators: 1: current page, 2: total pages, 3: total variations */
                            __(
                                'Page %1$d of %2$d (%3$d variations)',
                                'dokan-lite'
                            ),
                            pagination.currentPage,
                            pagination.totalPages,
                            pagination.totalCount
                        ) }
                    </span>
                    <div className="flex gap-2">
                        <DokanButton
                            type="button"
                            variant="secondary"
                            disabled={
                                isVariationsLoading ||
                                pagination.currentPage <= 1
                            }
                            onClick={ () =>
                                goToPage( pagination.currentPage - 1 )
                            }
                            label={ __( 'Previous', 'dokan-lite' ) }
                        />
                        <DokanButton
                            type="button"
                            variant="secondary"
                            disabled={
                                isVariationsLoading ||
                                pagination.currentPage >= pagination.totalPages
                            }
                            onClick={ () =>
                                goToPage( pagination.currentPage + 1 )
                            }
                            label={ __( 'Next', 'dokan-lite' ) }
                        />
                    </div>
                </div>
            ) }

            <DokanModal
                namespace="bulk-edit-variations"
                className="max-w-xl"
                isOpen={ !! ( modalConfig && modalProps ) }
                onClose={ closeModal }
                onConfirm={ handleModalConfirm }
                loading={ isLoading }
                dialogContent={ modalContent }
                { ...modalProps }
            />
        </div>
    );
};

export default VariationForm;

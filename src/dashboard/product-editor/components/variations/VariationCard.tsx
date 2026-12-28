import { DokanButton, Select } from '@src/components';
import { useToast } from '@getdokan/dokan-ui';
import { DataForm, useFormValidity } from '@wedevs/plugin-ui';
import { useDispatch, useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import { GripVertical } from 'lucide-react';
// @ts-ignore
import productEditorStore from '@dokan/stores/product-editor';
import { useProductEditor } from '../../hooks/useProductEditor';
import { useVariations } from '../../hooks/useVariations';
import useVariationLayouts from '../../hooks/useVariationLayouts';
import { VariationType } from '../../types';

type VariationCardProps = {
    variation: VariationType;
    index: number;
    isDragOver: boolean;
    onDragStart: ( index: number ) => void;
    onDragEnter: ( index: number ) => void;
    onDragOver: ( e: React.DragEvent ) => void;
    onDrop: () => void;
    onDragEnd: () => void;
};

const VariationCardContent = ( {
    variation,
}: {
    variation: VariationType;
} ) => {
    const { product, formItems, fields, onChange } = useProductEditor(
        variation.id
    );
    const { updateVariation, saveVariation } = useVariations(
        variation.parent_id
    );
    const { formLayouts } = useVariationLayouts( formItems, product );
    const { validity } = useFormValidity( product, fields, formLayouts );
    const [ isSaving, setIsSaving ] = useState( false );

    return (
        <div className="flex flex-col gap-4">
            <div className="grid md:grid-cols-4 sm:grid-cols-2 gap-4">
                { variation.attributes.map( ( attr, idx: number ) => {
                    const placeholder = sprintf(
                        /* translators: %s: attribute label */
                        __( 'Any %s', 'dokan-lite' ),
                        attr.label
                    );
                    return (
                        <div key={ idx }>
                            <Select
                                options={ attr.options }
                                placeholder={ placeholder }
                                value={ attr.selected_value }
                                onChange={ ( value: any ) => {
                                    const newAttributes = [
                                        ...variation.attributes,
                                    ];
                                    newAttributes[ idx ] = {
                                        ...newAttributes[ idx ],
                                        selected_value: value,
                                    };
                                    updateVariation( {
                                        ...variation,
                                        attributes: newAttributes,
                                    } );
                                } }
                            />
                        </div>
                    );
                } ) }
            </div>
            <DataForm
                data={ product }
                fields={ fields }
                form={ formLayouts }
                onChange={ onChange }
                validity={ validity }
            />

            <div className="flex justify-end">
                <DokanButton
                    type="button"
                    variant="primary"
                    disabled={ isSaving }
                    loading={ isSaving }
                    label={ __( 'Save Variation', 'dokan-lite' ) }
                    onClick={ async ( e: React.MouseEvent ) => {
                        e.preventDefault();
                        e.stopPropagation();
                        setIsSaving( true );
                        try {
                            await saveVariation( variation, product );
                        } finally {
                            setIsSaving( false );
                        }
                    } }
                />
            </div>
        </div>
    );
};

const VariationCard = ( {
    variation,
    index,
    isDragOver,
    onDragStart,
    onDragEnter,
    onDragOver,
    onDrop,
    onDragEnd,
}: VariationCardProps ) => {
    const { removeVariation } = useVariations( variation.parent_id );
    const { fetchVariationForm } = useDispatch( productEditorStore );
    const toast = useToast();
    const [ isExpanded, setIsExpanded ] = useState( false );
    const [ isLoading, setIsLoading ] = useState( false );
    const [ isDraggable, setIsDraggable ] = useState( false );

    const hasFormData = useSelect(
        ( select ) => {
            return ( select( productEditorStore ) as any ).hasForm(
                variation.id
            );
        },
        [ variation.id ]
    );

    const handleToggle = async () => {
        setIsExpanded( ! isExpanded );

        if ( hasFormData ) {
            return;
        }

        try {
            setIsLoading( true );
            await fetchVariationForm( variation.id );
        } catch ( error: any ) {
            // eslint-disable-next-line no-console
            console.error( 'Error fetching variation data:', error );
            toast( {
                type: 'error',
                title:
                    decodeEntities( error?.message ?? '' ) ||
                    __( 'Error fetching variations', 'dokan-lite' ),
            } );
        } finally {
            setIsLoading( false );
        }
    };

    return (
        <div
            className={ `border rounded bg-white overflow-hidden transition-all duration-200 ${
                isDragOver ? 'border-primary border-dashed' : ''
            }` }
            draggable={ isDraggable }
            onDragStart={ () => onDragStart( index ) }
            onDragEnter={ () => onDragEnter( index ) }
            onDragOver={ onDragOver }
            onDrop={ onDrop }
            onDragEnd={ () => {
                setIsDraggable( false );
                onDragEnd();
            } }
        >
            <div
                role="button"
                tabIndex={ 0 }
                className="flex justify-between items-center p-3 bg-gray-50 border-b cursor-pointer select-none"
                onClick={ handleToggle }
                onKeyDown={ ( e ) => {
                    if ( e.key === 'Enter' || e.key === ' ' ) {
                        e.preventDefault();
                        handleToggle();
                    }
                } }
            >
                <div className="flex items-center gap-2">
                    <button
                        className="cursor-grab text-gray-400 p-0 hover:text-gray-600 bg-transparent"
                        onMouseDown={ ( e ) => {
                            e.stopPropagation();
                            setIsDraggable( true );
                        } }
                        onMouseUp={ () => setIsDraggable( false ) }
                        onClick={ ( e ) => e.stopPropagation() }
                    >
                        <GripVertical size={ 16 } />
                    </button>
                    <span className="font-semibold text-gray-700 text-sm">
                        # { variation.id }
                    </span>
                </div>
                <div className="flex items-center gap-3">
                    <button
                        type="button"
                        onClick={ ( e ) => {
                            e.stopPropagation();
                            e.preventDefault();
                            removeVariation( variation );
                        } }
                        className="text-red-500 hover:text-red-700 text-xs font-medium bg-transparent border-0 cursor-pointer p-0"
                    >
                        { __( 'Remove', 'dokan-lite' ) }
                    </button>

                    <span
                        className={ `transform transition-transform duration-200 ${
                            isExpanded ? 'rotate-180' : ''
                        }` }
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            className="h-4 w-4 text-gray-400"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth={ 2 }
                                d="M19 9l-7 7-7-7"
                            />
                        </svg>
                    </span>
                </div>
            </div>

            <div
                className={ `p-4 flex flex-col gap-4 bg-white border-t variation-form ${
                    ! isExpanded && 'hidden'
                }` }
            >
                { ! isLoading && hasFormData ? (
                    <VariationCardContent variation={ variation } />
                ) : (
                    <div className="p-4 text-center text-gray-400">
                        { __( 'Loading', 'dokan-lite' ) }
                    </div>
                ) }
            </div>
        </div>
    );
};

export default VariationCard;

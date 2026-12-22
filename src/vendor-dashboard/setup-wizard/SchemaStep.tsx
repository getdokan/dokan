import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import apiFetch from '@wordpress/api-fetch';
import {
    Settings,
    Toaster,
    toast,
    type SettingsElement,
} from '@wedevs/plugin-ui';
import {
    qualifyDependencyKeys,
    rekeyServerErrors,
} from '@src/dashboard/settings/shared/server-errors';
import decodeLabels from './decode-labels';
import WizardFooter from './WizardFooter';
import type { WizardPayload } from './types';

// Renders any step with a schema. A step without an endpoint has nothing to save.
export default function SchemaStep( { payload }: { payload: WizardPayload } ) {
    const [ schema ] = useState< SettingsElement[] >( () =>
        qualifyDependencyKeys( decodeLabels( payload.schema ?? [] ) )
    );
    const [ saving, setSaving ] = useState< boolean >( false );
    const saveRef = useRef< ( () => void ) | null >( null );
    const hasErrorsRef = useRef< boolean >( false );
    const resultRef = useRef< ( ( ok: boolean ) => void ) | null >( null );
    const endpoint = payload.endpoint;

    const handleSave = async (
        _scopeId: string,
        _treeValues: Record< string, unknown >,
        flatValues: Record< string, unknown >
    ) => {
        setSaving( true );

        try {
            await apiFetch( {
                path: endpoint ?? '',
                method: 'PUT',
                data: { values: flatValues },
            } );

            // Keep the saved values, so the vendor sees them when they come back to this step.
            payload.schema?.forEach( ( element ) => {
                if (
                    'field' === element.type &&
                    Object.prototype.hasOwnProperty.call(
                        flatValues,
                        element.id
                    )
                ) {
                    element.value = flatValues[ element.id ];
                }
            } );

            resultRef.current?.( true );
        } catch ( error ) {
            resultRef.current?.( false );
            setSaving( false );

            const typedError = error as {
                message?: string;
                data?: { errors?: Record< string, string[] | string > };
            };

            toast.error(
                typedError?.message ||
                    __( 'Failed to save your changes.', 'dokan-lite' )
            );

            const fieldErrors = typedError?.data?.errors;
            if ( fieldErrors && 'object' === typeof fieldErrors ) {
                throw { errors: rekeyServerErrors( schema, fieldErrors ) };
            }

            throw error;
        }
    };

    // Next always saves, so required fields are checked even when nothing changed.
    const onNext = () =>
        new Promise< boolean >( ( resolve ) => {
            if ( ! endpoint || ! saveRef.current ) {
                resolve( true );
                return;
            }
            // With an open error the engine doesn't save, so Next would wait forever.
            if ( hasErrorsRef.current ) {
                resolve( false );
                return;
            }
            resultRef.current = resolve;
            saveRef.current();
        } );

    if ( ! schema.length ) {
        return null;
    }

    return (
        <div className="dokan-setup-wizard-step dokan-layout">
            <Settings
                schema={ schema }
                onSave={ handleSave }
                applyFilters={ applyFilters }
                hookPrefix="dokan_vendor"
                renderSaveButton={ ( { onSave, hasErrors } ) => {
                    // The wizard footer has the save button.
                    saveRef.current = onSave;
                    hasErrorsRef.current = hasErrors;
                    return null;
                } }
            />
            <WizardFooter
                onNext={ onNext }
                busy={ saving }
                skippable={ false !== payload.skippable }
            />
            <Toaster />
        </div>
    );
}

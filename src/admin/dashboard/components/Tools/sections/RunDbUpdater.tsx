import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';
import { useToast } from '@getdokan/dokan-ui';
import { DokanModal, ToolsSection } from '@dokan/components';

export default function RunDbUpdater() {
    const toast = useToast();
    const [ confirming, setConfirming ] = useState( false );
    const [ loading, setLoading ] = useState( false );

    const runUpdater = async () => {
        setConfirming( false );
        setLoading( true );
        try {
            const res: any = await apiFetch( {
                path: '/dokan/v1/admin/tools/run-db-updater',
                method: 'POST',
            } );
            toast( {
                type: 'success',
                title: __( 'Database updater finished', 'dokan-lite' ),
                subtitle: res?.message,
            } );
        } catch ( e: any ) {
            toast( {
                type: 'error',
                title: __( 'Database updater failed', 'dokan-lite' ),
                subtitle:
                    e?.message ||
                    __(
                        'Could not run the Dokan database updater.',
                        'dokan-lite'
                    ),
            } );
        } finally {
            setLoading( false );
        }
    };

    return (
        <>
            <ToolsSection
                type={ {
                    id: 'run_db_updater',
                    name: __( 'Run Database Updater', 'dokan-lite' ),
                    desc: __(
                        'Run any pending Dokan data updates now. Use this when the update notice is missing or an earlier update stopped part-way.',
                        'dokan-lite'
                    ),
                    button: __( 'Run Updater', 'dokan-lite' ),
                } }
                onClick={ () => setConfirming( true ) }
                loading={ loading }
            >
                <p className="font-[400] text-[14px] text-[#50575E] bg-[#FCF0F1] border-l-[4px] border-[#D63638] rounded-[4px] px-[12px] py-[10px]">
                    <strong className="text-[#D63638]">
                        { __( 'Back up first:', 'dokan-lite' ) }
                    </strong>{ ' ' }
                    { __(
                        'This tool updates your Dokan database to the latest version. Please make sure you have a recent database backup before you run it.',
                        'dokan-lite'
                    ) }
                </p>
            </ToolsSection>
            <DokanModal
                isOpen={ confirming }
                namespace="run-db-updater"
                onClose={ () => setConfirming( false ) }
                onConfirm={ runUpdater }
                dialogTitle={ __( 'Run Database Updater', 'dokan-lite' ) }
                confirmationTitle={ __( 'Are you sure?', 'dokan-lite' ) }
                confirmationDescription={ __(
                    'It is strongly recommended that you backup your database before proceeding. Are you sure you wish to run the updater now?',
                    'dokan-lite'
                ) }
                confirmButtonText={ __( 'Run Updater', 'dokan-lite' ) }
            />
        </>
    );
}

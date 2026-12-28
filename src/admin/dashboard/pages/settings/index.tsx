import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import apiFetch from '@wordpress/api-fetch';
import {
    Settings,
    useSettings,
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    Button,
    Notice,
    NoticeTitle,
    Spinner,
    Toaster,
    toast,
    type SettingsElement,
} from '@wedevs/plugin-ui';
import { useBlocker, useSearchParams } from 'react-router-dom';
import { registerSettingsFields } from './register-fields';

// Side effect: register custom field renderers exactly once when this module
// is first evaluated by the bundler. Calling from module scope (NOT inside
// SettingsPage) avoids re-registering on every React render.
registerSettingsFields();

const URL_PARAM_PAGE = 'page_id';
const URL_PARAM_SUBPAGE = 'subpage_id';
const URL_PARAM_TAB = 'tab_id';

// Legacy validators answer with wp_send_json_error(): `data.errors` is [ { name, error } ].
type LegacyFieldError = { name?: string; error?: string };

type RestSaveError = {
    data?: {
        errors?: Record< string, string | string[] > | LegacyFieldError[];
    };
};

// REST sends `data.errors` as { fieldId: string[] }; plugin-ui reads `errors` as { fieldId: string }.
const getFieldErrors = ( error: unknown ): Record< string, string > => {
    const errors = ( error as RestSaveError )?.data?.errors ?? {};
    if ( Array.isArray( errors ) ) {
        return {};
    }

    return Object.fromEntries(
        Object.entries( errors ).map( ( [ id, messages ] ) => [
            id,
            Array.isArray( messages )
                ? messages.join( ' ' )
                : String( messages ),
        ] )
    );
};

// Reasons from a legacy validator, which keys errors by legacy name, not field id.
const getLegacyErrorMessage = ( error: unknown ): string => {
    const errors = ( error as RestSaveError )?.data?.errors;
    if ( ! Array.isArray( errors ) ) {
        return '';
    }

    // One validator can repeat the same message per slot; show it once.
    return [
        ...new Set( errors.map( ( item ) => item?.error ).filter( Boolean ) ),
    ].join( ' ' );
};

// Take the admin to the first empty box of the failing field, which can sit far above Save.
const focusFirstInvalidField = ( fieldId: string ): void => {
    window.requestAnimationFrame( () => {
        const field = document.getElementById( fieldId );
        if ( ! field ) {
            return;
        }
        const inputs = Array.from(
            field.querySelectorAll< HTMLInputElement >( 'input' )
        );
        const target =
            inputs.find( ( input ) => input.value.trim() === '' ) ??
            inputs[ 0 ];
        ( target ?? field ).scrollIntoView( {
            behavior: 'smooth',
            block: 'center',
        } );
        target?.focus( { preventScroll: true } );
    } );
};

const hasElement = (
    elements: SettingsElement[],
    id: string,
    type: string
): boolean =>
    elements.some(
        ( el ) =>
            ( el.id === id && el.type === type ) ||
            hasElement( el.children || [], id, type )
    );

/**
 * Mounts inside the SettingsProvider tree (via renderSaveButton) and binds
 * the active subpage/tab to URL query params. Plugin-ui only exposes the
 * top-level `initialPage` / `onNavigate` props, so subpage and tab state
 * has to be driven through the context hook.
 */
const UrlSync = (): null => {
    const {
        schema,
        activePage,
        activeSubpage,
        activeTab,
        setActiveSubpage,
        setActiveTab,
    } = useSettings();
    const [ searchParams, setSearchParams ] = useSearchParams();
    const [ restored, setRestored ] = useState< boolean >( false );

    // Initial restore: after plugin-ui's auto-select has set defaults, replace
    // them with whatever the URL specifies. Runs once per session.
    useEffect( () => {
        if ( restored || ! activePage ) {
            return;
        }
        const urlSub = searchParams.get( URL_PARAM_SUBPAGE );
        const urlTab = searchParams.get( URL_PARAM_TAB );
        // Ignore ids that don't exist, so a stale or edited URL can't open a blank page.
        if (
            urlSub &&
            urlSub !== activeSubpage &&
            hasElement( schema, urlSub, 'subpage' )
        ) {
            setActiveSubpage( urlSub );
        }
        if (
            urlTab &&
            urlTab !== activeTab &&
            hasElement( schema, urlTab, 'tab' )
        ) {
            setActiveTab( urlTab );
        }
        setRestored( true );
    }, [
        schema,
        activePage,
        activeSubpage,
        activeTab,
        restored,
        searchParams,
        setActiveSubpage,
        setActiveTab,
    ] );

    // Persist on change: every time the user navigates, mirror the state
    // into the URL. Skipped until the initial restore finishes so we don't
    // overwrite a URL subpage with plugin-ui's auto-selected default.
    useEffect( () => {
        if ( ! restored ) {
            return;
        }
        setSearchParams(
            ( prev ) => {
                const next = new URLSearchParams( prev );
                // Keep page_id in step with the page that owns the active subpage.
                if ( activePage ) {
                    next.set( URL_PARAM_PAGE, activePage );
                }
                if ( activeSubpage ) {
                    next.set( URL_PARAM_SUBPAGE, activeSubpage );
                } else {
                    next.delete( URL_PARAM_SUBPAGE );
                }
                if ( activeTab ) {
                    next.set( URL_PARAM_TAB, activeTab );
                } else {
                    next.delete( URL_PARAM_TAB );
                }
                return next;
            },
            { replace: true }
        );
    }, [ activePage, activeSubpage, activeTab, restored, setSearchParams ] );

    return null;
};

// Value the `sum_max` rules in SettingsSchema.php read next to the billing date and grace period.
const MONTHLY_BILLING_MARKER = 'reverse_withdrawal_is_monthly';

/**
 * Limits the "billing date plus grace period" rules to monthly billing.
 *
 * Plugin-ui's `sum_max` has no condition of its own, but it skips the check when
 * a listed value is not a number. The marker is 0 for monthly billing and not a
 * number otherwise. It is not a schema field, so it is never dirty or saved.
 */
const MonthlyBillingRuleSync = (): null => {
    const { values, updateValue } = useSettings();
    const marker =
        values.reverse_withdrawal_billing_type === 'by_month' ? 0 : 'off';
    const current = values[ MONTHLY_BILLING_MARKER ];

    useEffect( () => {
        // Discarding changes drops the marker, so compare instead of running once.
        if ( current !== marker ) {
            updateValue( MONTHLY_BILLING_MARKER, marker );
        }
    }, [ current, marker, updateValue ] );

    return null;
};

export default function SettingsPage() {
    const [ searchParams, setSearchParams ] = useSearchParams();
    const [ schema, setSchema ] = useState< SettingsElement[] >( [] );
    const [ loading, setLoading ] = useState< boolean >( true );
    const [ loadFailed, setLoadFailed ] = useState< boolean >( false );
    const [ saving, setSaving ] = useState< boolean >( false );
    const [ hasUnsavedChanges, setHasUnsavedChanges ] =
        useState< boolean >( false );

    // Plugin-ui guards its own sidebar navigation and the browser unload, but it
    // can't see this app's router. Block route changes here while settings are
    // dirty. Compare pathnames only — UrlSync rewrites the query string on every
    // subpage switch, and those must not trip the guard.
    const blocker = useBlocker(
        useCallback(
            ( { currentLocation, nextLocation } ) =>
                hasUnsavedChanges &&
                currentLocation.pathname !== nextLocation.pathname,
            [ hasUnsavedChanges ]
        )
    );

    const fetchSettings = useCallback( () => {
        setLoading( true );
        setLoadFailed( false );
        apiFetch< SettingsElement[] >( { path: '/dokan/v1/admin/settings' } )
            .then( ( response ) => {
                setSchema( response );
                setLoading( false );
            } )
            .catch( ( error ) => {
                // eslint-disable-next-line no-console
                console.error( 'Failed to fetch settings:', error );
                setLoadFailed( true );
                setLoading( false );
            } );
    }, [] );

    useEffect( () => {
        fetchSettings();
    }, [ fetchSettings ] );

    const handleSave = async (
        scopeId: string,
        _treeValues: Record< string, unknown >,
        flatValues: Record< string, unknown >
    ): Promise< void > => {
        setSaving( true );
        try {
            await apiFetch( {
                path: `/dokan/v1/admin/settings/${ scopeId }`,
                method: 'PUT',
                data: { values: flatValues },
            } );
            toast.success( __( 'Settings saved.', 'dokan-lite' ) );
        } catch ( error ) {
            // eslint-disable-next-line no-console
            console.error( 'Failed to save settings:', error );
            const fieldErrors = getFieldErrors( error );
            const firstErrorId = Object.keys( fieldErrors )[ 0 ];
            const message =
                getLegacyErrorMessage( error ) ||
                ( firstErrorId && fieldErrors[ firstErrorId ] ) ||
                ( error as { message?: string } )?.message ||
                __( 'Failed to save settings.', 'dokan-lite' );
            toast.error( message );
            if ( firstErrorId ) {
                focusFirstInvalidField( firstErrorId );
            }
            // Rethrow so plugin-ui keeps the page dirty and shows the field errors.
            throw Object.assign( new Error( message ), {
                errors: fieldErrors,
            } );
        } finally {
            setSaving( false );
        }
    };

    // Changing the top-level page resets subpage/tab — plugin-ui will auto-
    // select fresh defaults, and UrlSync will sync them back into the URL.
    const handleNavigate = ( pageId: string ): void => {
        setSearchParams(
            ( prev ) => {
                const next = new URLSearchParams( prev );
                next.set( URL_PARAM_PAGE, pageId );
                next.delete( URL_PARAM_SUBPAGE );
                next.delete( URL_PARAM_TAB );
                return next;
            },
            { replace: true }
        );
    };

    const initialPage = searchParams.get( URL_PARAM_PAGE ) || undefined;

    return (
        <>
            { /* Page heading, matching the other admin screens (Vendors,
                 Withdraw…). Plugin UI's own `title` prop is left unset so the
                 name is not repeated inside the sidebar. */ }
            <div className="mb-6 flex items-center justify-between">
                <h2 className="text-2xl leading-3 text-gray-900 font-bold">
                    { __( 'Settings', 'dokan-lite' ) }
                </h2>
            </div>

            { loadFailed ? (
                <Notice variant="destructive" role="alert">
                    <NoticeTitle>
                        { __( 'Settings could not be loaded.', 'dokan-lite' ) }
                    </NoticeTitle>
                    <div>
                        <Button onClick={ fetchSettings }>
                            { __( 'Retry', 'dokan-lite' ) }
                        </Button>
                    </div>
                </Notice>
            ) : (
                <Settings
                    schema={ schema }
                    loading={ loading }
                    hookPrefix="dokan"
                    applyFilters={ applyFilters }
                    onSave={ handleSave }
                    initialPage={ initialPage }
                    onNavigate={ handleNavigate }
                    onDirtyChange={ setHasUnsavedChanges }
                    className="rounded-md"
                    unsavedChangesDialog={ {
                        title: __( 'Unsaved changes', 'dokan-lite' ),
                        description: __(
                            'You have unsaved changes on this page. Leaving now discards them.',
                            'dokan-lite'
                        ),
                        confirmText: __( 'Discard and leave', 'dokan-lite' ),
                        cancelText: __( 'Stay on this page', 'dokan-lite' ),
                    } }
                    renderSaveButton={ ( { dirty, hasErrors, onSave } ) => (
                        <>
                            <UrlSync />
                            <MonthlyBillingRuleSync />
                            <Button
                                onClick={ onSave }
                                disabled={ ! dirty || hasErrors || saving }
                            >
                                { saving && (
                                    <Spinner className="size-4 mr-2" />
                                ) }
                                { saving
                                    ? __( 'Saving…', 'dokan-lite' )
                                    : __( 'Save Changes', 'dokan-lite' ) }
                            </Button>
                        </>
                    ) }
                />
            ) }

            { /* Route-change guard: leaving the settings screen entirely. */ }
            <AlertDialog
                open={ blocker.state === 'blocked' }
                onOpenChange={ ( open: boolean ) => {
                    if ( ! open ) {
                        blocker.reset?.();
                    }
                } }
            >
                <AlertDialogContent data-testid="settings-route-guard-dialog">
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            { __( 'Unsaved changes', 'dokan-lite' ) }
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            { __(
                                'You have unsaved settings changes. Leaving this page discards them.',
                                'dokan-lite'
                            ) }
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel onClick={ () => blocker.reset?.() }>
                            { __( 'Stay on this page', 'dokan-lite' ) }
                        </AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            onClick={ () => blocker.proceed?.() }
                        >
                            { __( 'Discard and leave', 'dokan-lite' ) }
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <Toaster richColors />
        </>
    );
}

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useToast } from '@getdokan/dokan-ui';
import { getNewNoticeToasts } from '@src/utilities/getNewNoticeToasts';
import { AdminNoticesData, AdminNotice } from '../types';
import {
    fetchAdminNotices,
    dismissAdminNotice,
    executeNoticeAction,
} from '../utils/api';

interface UseAdminNoticesOptions {
    endpoint?: string;
    scope?: string;
    interval?: number;
    autoSlide?: boolean;
}

export const useAdminNotices = ( {
    endpoint = 'admin',
    scope,
    interval = 5000,
    autoSlide = true,
}: UseAdminNoticesOptions = {} ) => {
    const [ notices, setNotices ] = useState< AdminNoticesData >( [] );
    const [ loading, setLoading ] = useState( true );
    const [ error, setError ] = useState< string | null >( null );
    const [ sessionLost, setSessionLost ] = useState( false );
    const [ currentNotice, setCurrentNotice ] = useState( 1 );
    const [ isAutoSliding, setIsAutoSliding ] = useState( autoSlide );
    const [ actionLoading, setActionLoading ] = useState< {
        [ key: number ]: boolean;
    } >( {} );
    const toast = useToast();

    // Toast each notice this browser has not toasted yet, e.g. the data update started or completed.
    const showToasts = (
        newNotices: Array< { toast?: string; type?: string } >
    ) => {
        getNewNoticeToasts( newNotices, endpoint, scope ).forEach(
            ( notice ) => {
                toast( {
                    type: 'success' === notice.type ? 'success' : 'info',
                    title: notice.toast,
                } );
            }
        );
    };

    // Fetch notices; a failed poll keeps the list that is on screen.
    const fetchNotices = async ( isPoll = false ) => {
        try {
            if ( ! isPoll ) {
                setError( null );
            }

            const response = await fetchAdminNotices( endpoint, scope );

            // Add close action to notices with show_close_button (like Vue component)
            const processedNotices = response
                .filter( ( notice ) => notice.description || notice.title )
                .map( ( notice ) => {
                    if ( notice.show_close_button ) {
                        const closeAction = {
                            type: 'secondary',
                            class: 'dokan-notice-close',
                            text: __( 'Dismiss', 'dokan-lite' ),
                            loading_text: __( 'Dismissing…', 'dokan-lite' ),
                            completed_text: __( 'Dismissed', 'dokan-lite' ),
                            ...( notice.close_url
                                ? { action: notice.close_url }
                                : {} ),
                            ...( notice.ajax_data
                                ? { ajax_data: notice.ajax_data }
                                : {} ),
                        };
                        return {
                            ...notice,
                            actions: [
                                ...( notice.actions || [] ),
                                closeAction,
                            ],
                        };
                    }
                    return notice;
                } );

            showToasts( processedNotices );
            setNotices( processedNotices );
            setCurrentNotice( ( prev ) =>
                prev > processedNotices.length ? 1 : prev
            );
        } catch ( err ) {
            const status = ( err as { data?: { status?: number } } )?.data
                ?.status;

            // The session or its nonce is gone, so every further poll would fail the same way.
            if ( isPoll && ( 401 === status || 403 === status ) ) {
                setSessionLost( true );
            }

            if ( ! isPoll ) {
                setError(
                    err instanceof Error
                        ? err.message
                        : 'Failed to fetch notices'
                );
            }
        } finally {
            setLoading( false );
        }
    };

    // A notice can ask for the notices to be fetched again, e.g. while the data update runs.
    const refreshInterval = notices.find(
        ( notice ) => notice.refresh_interval
    )?.refresh_interval;

    useEffect( () => {
        if ( ! refreshInterval || sessionLost ) {
            return;
        }

        // A hidden tab waits; it catches up at its next tick after it is shown again.
        const timer = setInterval(
            () => document.hidden || fetchNotices( true ),
            refreshInterval * 1000
        );

        return () => clearInterval( timer );
    }, [ refreshInterval, sessionLost ] );

    // Auto-slide functionality
    useEffect( () => {
        if ( ! isAutoSliding || notices.length <= 1 ) {
            return;
        }

        const timer = setInterval( () => {
            setCurrentNotice( ( prev ) =>
                prev >= notices.length ? 1 : prev + 1
            );
        }, interval );

        return () => clearInterval( timer );
    }, [ isAutoSliding, notices.length, interval ] );

    // Navigation functions
    const nextNotice = () => {
        setCurrentNotice( ( prev ) =>
            prev >= notices.length ? 1 : prev + 1
        );
    };

    const prevNotice = () => {
        setCurrentNotice( ( prev ) =>
            prev <= 1 ? notices.length : prev - 1
        );
    };

    const pauseAutoSlide = () => setIsAutoSliding( false );
    const resumeAutoSlide = () => setIsAutoSliding( autoSlide );

    // Close notice
    const closeNotice = async ( notice: AdminNotice, index: number ) => {
        if ( notice.ajax_data ) {
            try {
                await dismissAdminNotice( notice.ajax_data );
                setNotices( ( prev ) =>
                    prev.filter( ( _, i ) => i !== index )
                );
                if ( currentNotice > notices.length - 1 ) {
                    setCurrentNotice( 1 );
                }
            } catch ( err ) {
                // eslint-disable-next-line no-console
                console.error( 'Failed to dismiss notice:', err );
            }
        }
    };

    // Execute action
    const executeAction = async ( action: any, noticeIndex: number ) => {
        setActionLoading( ( prev ) => ( { ...prev, [ noticeIndex ]: true } ) );

        try {
            // Handle AJAX request if ajax_data exists (like Vue component)
            if ( action.ajax_data ) {
                await executeNoticeAction( action.ajax_data );
            }

            // Fetch the notices again instead of reloading the page.
            if ( action.refresh ) {
                await fetchNotices();
                return;
            }

            // Remove notice from array first (like Vue component)
            setNotices( ( prev ) => {
                const newNotices = prev.filter( ( _, i ) => i !== noticeIndex );

                // Adjust the current notice if needed
                if (
                    currentNotice > newNotices.length &&
                    newNotices.length > 0
                ) {
                    setCurrentNotice( 1 );
                } else if (
                    currentNotice > 1 &&
                    noticeIndex < currentNotice - 1
                ) {
                    setCurrentNotice( ( prevCurrent ) => prevCurrent - 1 );
                }

                return newNotices;
            } );

            // Handle URL redirection after notice removal (like Vue component)
            if ( action.action ) {
                window.location.href = action.action;
                return; // Don't continue if redirecting
            }

            if ( action.reload ) {
                window.location.reload();
            }
        } catch ( err ) {
            // eslint-disable-next-line no-console
            console.error( 'Failed to execute action:', err );
        } finally {
            setActionLoading( ( prev ) => ( {
                ...prev,
                [ noticeIndex ]: false,
            } ) );
        }
    };

    // Initial fetch
    useEffect( () => {
        setLoading( true );
        fetchNotices();
    }, [ endpoint, scope ] );

    return {
        notices,
        loading,
        error,
        currentNotice,
        nextNotice,
        prevNotice,
        pauseAutoSlide,
        resumeAutoSlide,
        closeNotice,
        executeAction,
        actionLoading,
        refetch: () => fetchNotices(),
    };
};

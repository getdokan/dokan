/**
 * Get the toasts of a notice list that this browser has not shown yet.
 *
 * Remembers the toasts of the listed notices, so the Vue and the React notice
 * renderers show each toast once, on whichever admin page is open.
 *
 * @since DOKAN_SINCE
 *
 * @param notices  Notices of one list.
 * @param endpoint Notices endpoint of the list.
 * @param scope    Notices scope of the list.
 *
 * @return The notices whose toast is new to this browser.
 */
export const getNewNoticeToasts = < T extends { toast?: string } >(
    notices: T[],
    endpoint: string,
    scope = ''
): Array< T & { toast: string } > => {
    const key = `dokan_notice_toasts_${ endpoint }_${ scope }`;
    const toasts = notices.filter(
        ( notice ): notice is T & { toast: string } => !! notice.toast
    );

    try {
        const shown: string[] = JSON.parse(
            window.localStorage.getItem( key ) || '[]'
        );

        window.localStorage.setItem(
            key,
            JSON.stringify( toasts.map( ( notice ) => notice.toast ) )
        );

        return toasts.filter( ( notice ) => ! shown.includes( notice.toast ) );
    } catch ( e ) {
        return [];
    }
};

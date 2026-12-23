import { dokanConfig } from './dokan-config';
import { getHistory } from '@woocommerce/navigation';
import { applyFilters } from '@wordpress/hooks';
import { addQueryArgs, getQueryArgs } from '@wordpress/url';

declare const vendorAnalyticsDokanConfig: {
    seller_id: number;
    orderListPageUlr: string;
    vendorAnalyticsUrl: string;
    dashboardPath: string;
    reportsPath: string;
};
export const mapToDashboardRoute = ( url: string ): string => {
    const mappers = [
        {
            search: 'wp-admin/admin.php',
            replace: dokanConfig.dashboardReportUrl,
        },
        {
            search: 'admin.php',
            replace: '',
        },
    ];

    for ( let i = 0; i < mappers.length; i++ ) {
        const item = mappers[ i ];

        if ( url.includes( item.search ) ) {
            return url
                .replace( item.search, item.replace )
                .replace( 'page=wc-admin', 'page=dokan-reports' );
        }
    }

    return url;
};

/**
 * Get the vendor dashboard link of a report.
 *
 * @since DOKAN_SINCE
 *
 * @param {string} path Report path made by getNewPath(), which points to wp-admin.
 *
 * @return {string} The link, or an empty string when there are no report pages to open (they come with Dokan Pro).
 */
export const getReportLink = ( path: string ): string => {
    const hasNoReportPages = applyFilters(
        'dokan_should_convert_anchors',
        true
    );

    return hasNoReportPages ? '' : mapToDashboardRoute( path );
};

/**
 * Determines if navigation should be blocked and handles redirects.
 *
 * @since DOKAN_LITE_SINCE
 *
 * @return {boolean} Whether navigation should be blocked.
 */
export const shouldBlockNavigation = () => {
    const REDIRECT_RULES_FILTER = 'dokan_analytics_redirect_rules',
        BLOCK_NAVIGATION_FILTER = 'dokan_analytics_block_navigation';

    const redirectRules = applyFilters( REDIRECT_RULES_FILTER, [
        {
            path: vendorAnalyticsDokanConfig.dashboardPath,
            redirect: `${ vendorAnalyticsDokanConfig.dashboardPath }?path=%2Fanalytics%2FOverview`,
        },
        {
            path: vendorAnalyticsDokanConfig.reportsPath,
            redirect: `${ vendorAnalyticsDokanConfig.reportsPath }?path=%2Fanalytics%2Fproducts`,
        },
    ] );

    const decodedURL = decodeURIComponent(
            document.location.search || document.location.href
        ),
        pathMatch = decodedURL.match( /path=([^&]*)/ ),
        currentPathName = pathMatch ? pathMatch[ 1 ] : '',
        currentURLPath = document.location.pathname,
        isAnalyticsExcluded = ! currentPathName
            .toLowerCase()
            .includes( 'analytics' ),
        matchingRedirectRule = redirectRules.find(
            ( rule ) => rule.path === currentURLPath
        );

    if ( isAnalyticsExcluded && matchingRedirectRule ) {
        // On the dashboard root the `/` route registered in controller.js renders the default
        // report inline, so no hard redirect is needed. That redirect cost a second full page
        // load; skipping it keeps the URL at the dashboard root and loads the page once.
        if ( currentURLPath === vendorAnalyticsDokanConfig.dashboardPath ) {
            return applyFilters( BLOCK_NAVIGATION_FILTER, false );
        }

        // Every other rule (e.g. the reports page) keeps its original redirect fallback,
        // since no inline route is registered for those paths.
        // Preserve the current query args (e.g. WPML's ?lang= in parameter-based mode),
        // except `path` — the redirect target's own path must win.
        const { path, ...currentParams } = getQueryArgs(
            document.location.href
        );
        document.location.href = addQueryArgs(
            matchingRedirectRule.redirect,
            currentParams
        );
    }

    return applyFilters( BLOCK_NAVIGATION_FILTER, isAnalyticsExcluded );
};

export const handleAnalyticsLinkPrevention = () => {
    // Select all anchor tags within the dokan navigation element.
    const navigationLinks = document.querySelectorAll( '#dokan-navigation a' );

    navigationLinks.forEach( ( anchor ) => {
        anchor.addEventListener( 'click', ( event ) => {
            const targetUrl = event.target.href,
                analyticsUrl =
                    targetUrl === vendorAnalyticsDokanConfig.vendorAnalyticsUrl,
                isIncludeAnalyticsQueryPath = targetUrl
                    .toLowerCase()
                    .includes( 'analytics' );

            if (
                applyFilters(
                    'dokan_analytics_should_hold_prevent_url',
                    analyticsUrl || ! isIncludeAnalyticsQueryPath
                )
            ) {
                return;
            }

            event.preventDefault(); // Prevent redirection if the link is related to 'analytics'.
            getHistory().push( targetUrl ); // Optionally push the URL to history for routing (if required).
        } );
    } );
};

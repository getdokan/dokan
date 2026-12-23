/**
 * External dependencies
 */
import { addFilter, removeAllFilters } from '@wordpress/hooks';

/**
 * Internal dependencies
 */
import { getReportLink } from '../helper';

jest.mock( '@woocommerce/navigation', () => ( {} ), { virtual: true } );

const path =
    'admin.php?page=wc-admin&chart=refunds&path=%2Fanalytics%2Frevenue';

describe( 'getReportLink', () => {
    afterEach( () => removeAllFilters( 'dokan_should_convert_anchors' ) );

    it( 'gives no link when there are no report pages', () => {
        expect( getReportLink( path ) ).toBe( '' );
    } );

    it( 'points to the vendor dashboard when Dokan Pro adds them', () => {
        addFilter( 'dokan_should_convert_anchors', 'test', () => false );

        expect( getReportLink( path ) ).toBe(
            '?page=dokan-reports&chart=refunds&path=%2Fanalytics%2Frevenue'
        );
    } );
} );

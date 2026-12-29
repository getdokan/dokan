/**
 * Internal dependencies
 */
import type { DokanModule } from '../index';
import { filterModules, getProModulesCount } from '../utils';

const module = ( title: string, tags: string[] ) =>
    ( { title, tags } ) as DokanModule;

const modules = [
    module( 'Delivery Time', [ 'Shipping' ] ),
    module( 'Printful', [ 'Shipping', 'Product Management' ] ),
    module( 'Vendor Verification', [] ),
];

const titles = ( result: DokanModule[] ) => result.map( ( m ) => m.title );

describe( 'filterModules', () => {
    it( 'returns every module when no category is selected', () => {
        expect( filterModules( modules, [], '' ) ).toEqual( modules );
    } );

    it( 'returns every module, untagged included, when all categories are selected', () => {
        expect(
            filterModules( modules, [ 'Product Management', 'Shipping' ], '' )
        ).toEqual( modules );
    } );

    it( 'returns only matching modules when some categories are selected', () => {
        expect(
            titles( filterModules( modules, [ 'Product Management' ], '' ) )
        ).toEqual( [ 'Printful' ] );
        expect(
            titles( filterModules( modules, [ 'Shipping' ], '' ) )
        ).toEqual( [ 'Delivery Time', 'Printful' ] );
    } );

    it( 'applies the search together with the categories', () => {
        expect(
            titles(
                filterModules(
                    modules,
                    [ 'Shipping', 'Product Management' ],
                    'VENDOR'
                )
            )
        ).toEqual( [ 'Vendor Verification' ] );
        expect( filterModules( modules, [ 'Shipping' ], 'vendor' ) ).toEqual(
            []
        );
    } );
} );

describe( 'getProModulesCount', () => {
    afterEach( () => {
        delete ( global as any ).dokanAdminDashboardSettings;
    } );

    it( 'counts the modules shipped in the dashboard settings', () => {
        ( global as any ).dokanAdminDashboardSettings = {
            'pro-modules': { modules },
        };

        expect( getProModulesCount() ).toBe( 3 );
    } );

    it( 'returns 0 when the module list is missing', () => {
        ( global as any ).dokanAdminDashboardSettings = {};

        expect( getProModulesCount() ).toBe( 0 );
    } );
} );

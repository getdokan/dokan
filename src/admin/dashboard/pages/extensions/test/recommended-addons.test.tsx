/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import RecommendedAddons, { type Addon } from '../RecommendedAddons';

const mockToast = jest.fn();

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@getdokan/dokan-ui', () => ( { useToast: () => mockToast } ) );
jest.mock( '@wedevs/plugin-ui', () => ( {
    Button: ( { children, onClick, disabled }: any ) => (
        <button onClick={ onClick } disabled={ disabled }>
            { children }
        </button>
    ),
} ) );
// The `admin` alias only resolves under webpack.
jest.mock(
    'admin/dashboard/pages/dashboard/utils/sorting',
    () => ( { sortByPosition: ( items: object ) => Object.entries( items ) } ),
    { virtual: true }
);

const addon: Addon = {
    slug: 'demo',
    title: 'Demo Addon',
    description: '',
    image: '',
    button_type: 'install',
    wp_org_slug: 'demo-addon',
    installed: false,
};

describe( 'RecommendedAddons', () => {
    let container: HTMLDivElement;
    let root: ReturnType< typeof createRoot >;

    const clickInstall = () =>
        act( async () => container.querySelector( 'button' )!.click() );

    beforeEach( () => {
        ( global as any ).IS_REACT_ACT_ENVIRONMENT = true;
        ( window as any ).dokanAdminDashboard = { urls: { assetsUrl: '' } };
        mockToast.mockClear();
        container = document.createElement( 'div' );
        document.body.appendChild( container );
        root = createRoot( container );
        act( () => root.render( <RecommendedAddons addons={ [ addon ] } /> ) );
    } );

    afterEach( () => {
        act( () => root.unmount() );
        container.remove();
    } );

    it( 'shows the server message when an install fails', async () => {
        ( apiFetch as unknown as jest.Mock ).mockRejectedValue( {
            message: 'Unable to install demo-addon.',
        } );
        await clickInstall();

        expect( mockToast ).toHaveBeenCalledWith(
            expect.objectContaining( {
                type: 'error',
                subtitle: 'Unable to install demo-addon.',
            } )
        );
        expect( container.querySelector( 'button' )!.disabled ).toBe( false );
    } );

    it( 'names the add-on when the failure has no message', async () => {
        ( apiFetch as unknown as jest.Mock ).mockRejectedValue( {} );
        await clickInstall();

        expect( mockToast ).toHaveBeenCalledWith(
            expect.objectContaining( {
                subtitle: 'Could not install Demo Addon.',
            } )
        );
    } );

    it( 'shows no error when the install succeeds', async () => {
        ( apiFetch as unknown as jest.Mock ).mockResolvedValue( {} );
        await clickInstall();

        expect( mockToast ).not.toHaveBeenCalled();
        expect( container.querySelector( 'button' )!.textContent ).toBe(
            'Installed'
        );
    } );
} );

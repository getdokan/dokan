/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
// eslint-disable-next-line import/no-extraneous-dependencies -- Provided by @wordpress/element, which does not re-export act().
import { act } from 'react';
import { createRoot } from '@wordpress/element';

/**
 * Internal dependencies
 */
import Index from '../index';

const mockToast = jest.fn();

jest.mock( '@wordpress/api-fetch' );
jest.mock( 'react-router-dom', () => ( { useNavigate: () => jest.fn() } ) );
jest.mock( '@getdokan/dokan-ui', () => ( {
    Card: ( { children }: any ) => <div>{ children }</div>,
    DokanToaster: () => null,
    useToast: () => mockToast,
} ) );
jest.mock(
    '@dokan/components',
    () => ( {
        DokanButton: ( { label, onClick, disabled }: any ) => (
            <button onClick={ onClick } disabled={ disabled }>
                { label }
            </button>
        ),
        DokanModal: ( { isOpen, onConfirm }: any ) =>
            isOpen ? <button onClick={ onConfirm }>Confirm</button> : null,
    } ),
    { virtual: true }
);

const VENDOR_CSV =
    'id,type,name,store_name,vendor\n1,vendor,Store,store_1,\n2,simple,Product,,1';

let container: HTMLElement;
let root: ReturnType< typeof createRoot >;

const mockApi = ( {
    csv = VENDOR_CSV,
    status = 'no',
    importResult = () => Promise.resolve( { vendor_index: 1 } ),
}: {
    csv?: string;
    status?: string;
    importResult?: () => Promise< unknown >;
} ) => {
    ( apiFetch as unknown as jest.Mock ).mockImplementation(
        ( { path, url }: { path?: string; url?: string } ) => {
            if ( url ) {
                return Promise.resolve( { text: () => csv } );
            }
            if ( path?.endsWith( '/import' ) ) {
                return importResult();
            }
            if ( path?.endsWith( '/clear' ) ) {
                return Promise.resolve( { message: '1 account was kept.' } );
            }
            return Promise.resolve( { import_status: status } );
        }
    );
};

const click = async ( label: string ) => {
    const button = Array.from( container.querySelectorAll( 'button' ) ).find(
        ( item ) => item.textContent?.includes( label )
    );
    await act( async () => button?.click() );
};

const render = async () => {
    await act( async () => root.render( <Index /> ) );
};

describe( 'Dummy data page', () => {
    beforeEach( () => {
        ( window as any ).IS_REACT_ACT_ENVIRONMENT = true;
        ( window as any ).dokanAdminDashboard = {
            urls: { dummy_data: 'https://example.com/dummy.csv' },
        };
        mockToast.mockReset();
        container = document.createElement( 'div' );
        document.body.appendChild( container );
        root = createRoot( container );
    } );

    afterEach( async () => {
        await act( async () => root.unmount() );
        container.remove();
    } );

    it( 'reports an error instead of completion when no vendors were loaded', async () => {
        mockApi( { csv: '' } );
        await render();
        await click( 'Run the Importer' );

        expect( container.textContent ).not.toContain( 'Import complete' );
        expect( mockToast ).toHaveBeenLastCalledWith(
            expect.objectContaining( { type: 'error' } )
        );
    } );

    it( 'completes after every vendor was imported', async () => {
        mockApi( {} );
        await render();
        await click( 'Run the Importer' );

        expect( container.textContent ).toContain( 'Import complete' );
    } );

    it( 'shows why a vendor could not be created and does not complete', async () => {
        mockApi( {
            importResult: () =>
                Promise.reject( {
                    message: 'Could not create the dummy vendor "store_1"',
                } ),
        } );
        await render();
        await click( 'Run the Importer' );

        expect( container.textContent ).not.toContain( 'Import complete' );
        expect( mockToast ).toHaveBeenLastCalledWith( {
            type: 'error',
            title: 'Could not create the dummy vendor "store_1"',
        } );
    } );

    it( 'shows the message of the server after clearing', async () => {
        mockApi( { status: 'yes' } );
        await render();
        await click( 'Clear Data' );
        await click( 'Confirm' );

        expect( mockToast ).toHaveBeenLastCalledWith( {
            type: 'success',
            title: '1 account was kept.',
        } );
    } );
} );

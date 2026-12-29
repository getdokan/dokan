/**
 * External dependencies
 */
// @wordpress/element brings React in, but does not export act().
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import Status from '../Status';

jest.mock( '@wordpress/api-fetch' );
// plugin-ui's Tabs only add classes to the Base UI ones, which Jest can load.
jest.mock( '@wedevs/plugin-ui', () => {
    const { Tabs } = jest.requireActual( '@base-ui/react/tabs' );

    return {
        Tabs: Tabs.Root,
        TabsList: Tabs.List,
        TabsTrigger: Tabs.Tab,
        TabsContent: Tabs.Panel,
    };
} );
// The `@dokan` alias only resolves under webpack; the table is reduced to a next page button.
jest.mock(
    '@dokan/components',
    () => ( {
        DataViews: ( { view, onChangeView }: any ) => (
            <button
                onClick={ () =>
                    onChangeView( { ...view, page: view.page + 1 } )
                }
            >
                Next page
            </button>
        ),
        DokanTooltip: ( { children }: any ) => children,
    } ),
    { virtual: true }
);

const request = apiFetch as unknown as jest.Mock;
let container: HTMLElement;
let root: ReturnType< typeof createRoot >;

const renderStatus = () => act( async () => root.render( <Status /> ) );

const click = ( text: string ) =>
    act( async () => {
        Array.from( container.querySelectorAll( 'button' ) )
            .find( ( button ) => button.textContent === text )!
            .click();
    } );

const tab = ( id: string ) => ( { id, type: 'tab', title: `Tab ${ id }` } );
const text = ( id: string ) => ( {
    id: `text_${ id }`,
    type: 'paragraph',
    title: `Content ${ id }`,
    tab_id: id,
} );
const table = ( id: string ) => ( {
    id: `table_${ id }`,
    type: 'table',
    headers: [ 'Name' ],
    rows: [ [ 'Row' ] ],
    total: 2,
    page: 1,
    per_page: 1,
    tab_id: id,
} );

describe( 'Status', () => {
    beforeEach( () => {
        ( globalThis as any ).IS_REACT_ACT_ENVIRONMENT = true;
        ( globalThis as any ).dokanAdminDashboardSettings = {};
        ( globalThis as any ).ResizeObserver = class {
            observe() {}
            unobserve() {}
            disconnect() {}
        };
        request.mockReset();
        container = document.body.appendChild(
            document.createElement( 'div' )
        );
        root = createRoot( container );
    } );

    afterEach( async () => {
        await act( async () => root.unmount() );
        container.remove();
    } );

    it( 'says the status could not be loaded when the request fails', async () => {
        request.mockRejectedValue( new Error( 'failed' ) );
        await renderStatus();

        expect( container.textContent ).toContain( 'could not be loaded' );
        expect( container.textContent ).not.toContain( 'up-to-date' );
    } );

    it( 'says Dokan is up to date when there is nothing to report', async () => {
        request.mockResolvedValue( [] );
        await renderStatus();

        expect( container.textContent ).toContain( 'up-to-date' );
    } );

    it( 'shows the tab that is clicked', async () => {
        request.mockResolvedValue( [
            tab( 'a' ),
            text( 'a' ),
            tab( 'b' ),
            text( 'b' ),
        ] );
        await renderStatus();
        expect( container.textContent ).toContain( 'Content a' );

        await click( 'Tab b' );

        expect( container.textContent ).toContain( 'Content b' );
        expect( container.textContent ).not.toContain( 'Content a' );
    } );

    it( 'shows the first tab when a new answer no longer has the selected one', async () => {
        request
            .mockResolvedValueOnce( [
                tab( 'a' ),
                text( 'a' ),
                tab( 'b' ),
                table( 'b' ),
            ] )
            .mockResolvedValueOnce( [ tab( 'a' ), text( 'a' ) ] );
        await renderStatus();
        await click( 'Tab b' );
        await click( 'Next page' );

        expect( request ).toHaveBeenCalledTimes( 2 );
        expect( container.textContent ).toContain( 'Content a' );
    } );

    it( 'sends the payload of a GET button as query args, without a body', async () => {
        request.mockResolvedValue( [
            {
                id: 'check',
                type: 'button',
                title: 'Check',
                request: 'GET',
                endpoint: 'dokan/v1/check',
                payload: { force: 1 },
            },
        ] );
        await renderStatus();
        await click( 'Check' );

        expect( request ).toHaveBeenLastCalledWith( {
            path: 'dokan/v1/check?force=1',
            method: 'GET',
        } );
    } );
} );

/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from '@wordpress/element';
/**
 * Internal dependencies
 */
import Services from '../Services';

jest.mock( '../RecommendedAddons', () => ( { ExtensionIcon: () => null } ) );
jest.mock( '@wedevs/plugin-ui', () => ( {
    Button: ( { children }: any ) => <span>{ children }</span>,
} ) );
// The `@dokan` and `@src` aliases only resolve under webpack.
jest.mock(
    '@dokan/components',
    () => ( {
        DokanLink: ( { as: Component = 'a', children, ...props }: any ) => (
            <Component { ...props }>{ children }</Component>
        ),
    } ),
    { virtual: true }
);
jest.mock(
    '@src/components',
    () => ( {
        DokanModal: ( { isOpen }: any ) =>
            isOpen ? <div data-testid="modal" /> : null,
    } ),
    { virtual: true }
);

describe( 'Services', () => {
    it( 'opens the details modal from a focusable button', () => {
        ( global as any ).IS_REACT_ACT_ENVIRONMENT = true;
        ( global as any ).dokanAdminDashboardSettings = {};
        ( window as any ).dokanAdminDashboard = { urls: { assetsUrl: '' } };
        const container = document.createElement( 'div' );
        document.body.appendChild( container );
        const root = createRoot( container );
        act( () => root.render( <Services /> ) );

        const button = container.querySelector( 'button' )!;
        expect( button.textContent ).toBe( 'View Details' );
        button.focus();
        expect( button.ownerDocument.activeElement ).toBe( button );
        act( () => button.click() );
        expect(
            container.querySelector( '[data-testid="modal"]' )
        ).not.toBeNull();

        act( () => root.unmount() );
        container.remove();
    } );
} );

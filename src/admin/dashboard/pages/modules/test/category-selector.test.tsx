/**
 * External dependencies
 */
import { act } from 'react';
import { createRoot } from '@wordpress/element';
/**
 * Internal dependencies
 */
import CategorySelector from '../CategorySelector';

let popoverProps: any;

jest.mock( '@getdokan/dokan-ui', () => ( {
    SimpleCheckboxGroup: () => null,
} ) );
// The `@dokan` alias only resolves under webpack.
jest.mock(
    '@dokan/components',
    () => ( {
        Popover: ( props: any ) => {
            popoverProps = props;
            return <div data-testid="popover">{ props.children }</div>;
        },
    } ),
    { virtual: true }
);

describe( 'CategorySelector', () => {
    let container: HTMLDivElement;
    let root: ReturnType< typeof createRoot >;
    let consoleError: jest.SpyInstance;

    const popover = () => container.querySelector( '[data-testid="popover"]' );

    beforeEach( () => {
        ( global as any ).IS_REACT_ACT_ENVIRONMENT = true;
        consoleError = jest
            .spyOn( console, 'error' )
            .mockImplementation( () => {} );
        container = document.createElement( 'div' );
        document.body.appendChild( container );
        root = createRoot( container );
        act( () =>
            root.render(
                <CategorySelector
                    categories={ { Shipping: 2 } }
                    onChange={ () => {} }
                    selectedCategories={ [] }
                />
            )
        );
    } );

    afterEach( () => {
        act( () => root.unmount() );
        container.remove();
        consoleError.mockRestore();
    } );

    it( 'opens from a focusable button that holds no block elements', () => {
        const opener = container.querySelector( 'button' )!;

        opener.focus();
        expect( opener.ownerDocument.activeElement ).toBe( opener );
        expect( opener.textContent ).toBe( 'Select  Category ' );
        expect( opener.querySelector( 'div, p' ) ).toBeNull();
        const nestingWarnings = consoleError.mock.calls.filter( ( [ msg ] ) =>
            String( msg ).includes( 'validateDOMNesting' )
        );
        expect( nestingWarnings ).toEqual( [] );

        expect( opener.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
        act( () => opener.click() );
        expect( opener.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
        expect( popover() ).not.toBeNull();
    } );

    it( 'leaves closing to the opener when focus moves onto it', () => {
        const opener = container.querySelector( 'button' )!;

        act( () => opener.click() );
        act( () => popoverProps.onFocusOutside( { relatedTarget: opener } ) );
        expect( popover() ).not.toBeNull();
        act( () => opener.click() );
        expect( popover() ).toBeNull();
    } );

    it( 'closes when focus moves elsewhere', () => {
        act( () => container.querySelector( 'button' )!.click() );
        act( () => popoverProps.onFocusOutside( { relatedTarget: null } ) );
        expect( popover() ).toBeNull();
    } );
} );

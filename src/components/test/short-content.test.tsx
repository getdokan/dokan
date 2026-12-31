/**
 * External dependencies
 */
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import { createRoot, createElement } from '@wordpress/element';
/**
 * Internal dependencies
 */
import ShortContent from '../ShortContent';

// The `@src` alias only resolves under webpack.
jest.mock(
    '@src/components',
    () => ( {
        DokanTooltip: ( { content, children } ) => (
            <div>
                <div data-tooltip>{ content }</div>
                { children }
            </div>
        ),
    } ),
    { virtual: true }
);
jest.mock(
    '@src/utilities',
    () => jest.requireActual( '../../utilities/Truncate' ),
    { virtual: true }
);

const render = ( props ) => {
    const container = document.createElement( 'div' );
    act( () => {
        createRoot( container ).render( createElement( ShortContent, props ) );
    } );
    return container;
};

describe( 'ShortContent', () => {
    beforeAll( () => {
        ( global as any ).IS_REACT_ACT_ENVIRONMENT = true;
    } );

    it.each( [
        [ 'plain', '<a href="https://example.com">Sale</a>' ],
        [
            'entity-encoded',
            '&lt;a href="https://example.com"&gt;Sale&lt;/a&gt;',
        ],
    ] )( 'shows %s markup as text', ( _label, content ) => {
        const container = render( { content, maxLength: 100 } );

        expect( container.querySelector( 'a' ) ).toBeNull();
        expect( container.textContent ).toBe(
            '<a href="https://example.com">Sale</a>'
        );
    } );

    it( 'shows markup as text in the tooltip and the truncated copy', () => {
        const container = render( {
            content: '<b>Bold</b> and a much longer product name',
            maxLength: 12,
        } );

        expect( container.querySelector( 'b' ) ).toBeNull();
        expect( container.querySelector( '[data-tooltip]' )?.textContent ).toBe(
            '<b>Bold</b> and a much longer product name'
        );
        expect( container.querySelector( 'p' )?.textContent ).toBe(
            '<b>Bold</b> ...'
        );
    } );

    it( 'decodes entities before measuring and truncating', () => {
        expect(
            render( { content: 'Salt &amp; Co', maxLength: 10 } ).innerHTML
        ).not.toContain( 'data-tooltip' );
        expect(
            render( {
                content: 'Salt &amp; Pepper',
                maxLength: 6,
            } ).querySelector( 'p' )?.textContent
        ).toBe( 'Salt &...' );
    } );

    it( 'renders HTML only when asked to', () => {
        const container = render( {
            content: '<b>$5</b>',
            useRawHTML: true,
        } );

        expect( container.querySelector( 'b' )?.textContent ).toBe( '$5' );
        // RawHTML puts a <div> inside the <p>, which React reports in development.
        // eslint-disable-next-line no-console
        expect( console ).toHaveErrored();
    } );
} );

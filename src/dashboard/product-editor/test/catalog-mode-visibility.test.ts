/**
 * Internal dependencies
 */
import { layoutBuilder } from '../utils';
import type { FormItem } from '../types';

// The `@src` alias only resolves under webpack; the layout has no description to sanitize.
jest.mock( '@src/utilities', () => ( {} ), { virtual: true } );

const HIDE_CART = 'catalog_mode_hide_add_to_cart_button';
const HIDE_PRICE = 'catalog_mode_hide_product_price';

const notAuction = { comparison: '!=', key: 'type', value: 'auction' };

// The fields as FormSchema::get_catalog_mode_fields() sends them.
const formItems = [
    { id: HIDE_CART, type: 'field', dependencies: [ notAuction ] },
    {
        id: HIDE_PRICE,
        type: 'field',
        dependencies: [
            notAuction,
            { comparison: '==', key: HIDE_CART, value: true },
        ],
    },
] as unknown as FormItem[];

const visibleSections = ( product: Record< string, any > ) =>
    layoutBuilder(
        [
            {
                id: 'catalog_mode',
                layout: { type: 'card' },
                children: [ HIDE_CART, HIDE_PRICE ],
            },
        ],
        formItems,
        product
    ).map( ( section ) => section.children );

describe( 'the catalog mode section', () => {
    it( 'offers to hide the price only once the Add to Cart button is hidden', () => {
        expect(
            visibleSections( { type: 'simple', [ HIDE_CART ]: false } )
        ).toEqual( [ [ HIDE_CART ] ] );
        expect(
            visibleSections( { type: 'simple', [ HIDE_CART ]: true } )
        ).toEqual( [ [ HIDE_CART, HIDE_PRICE ] ] );
    } );

    it( 'is left out for an auction product', () => {
        expect(
            visibleSections( { type: 'auction', [ HIDE_CART ]: true } )
        ).toEqual( [] );
    } );
} );

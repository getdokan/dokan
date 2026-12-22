/**
 * Internal dependencies
 */
import { isFieldValueEmpty } from '../utils';
import type { FormItem } from '../types';

// The `@src` alias only resolves under webpack; isFieldValueEmpty() does not use it.
jest.mock( '@src/utilities', () => ( {} ), { virtual: true } );

const attributeField = { id: 'attributes', variant: 'attribute' } as FormItem;

const row = ( overrides = {} ) => ( {
    id: 1,
    name: 'Color',
    value: '',
    options: [] as string[],
    visible: true,
    variation: false,
    position: 0,
    is_taxonomy: true,
    ...overrides,
} );

describe( 'isFieldValueEmpty for attribute fields', () => {
    it( 'reads no attributes as empty', () => {
        expect( isFieldValueEmpty( attributeField, [] ) ).toBe( true );
        expect( isFieldValueEmpty( attributeField, undefined ) ).toBe( true );
    } );

    it( 'reads an attribute with no values as empty', () => {
        expect( isFieldValueEmpty( attributeField, [ row() ] ) ).toBe( true );
    } );

    it( 'reads a custom attribute with no name as empty', () => {
        expect(
            isFieldValueEmpty( attributeField, [
                row( { id: 0, name: '', options: [ 'Red' ] } ),
            ] )
        ).toBe( true );
    } );

    it( 'reads a named attribute with values as filled', () => {
        expect(
            isFieldValueEmpty( attributeField, [
                row(),
                row( { options: [ 'Red' ] } ),
            ] )
        ).toBe( false );
    } );
} );

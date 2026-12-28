/**
 * Internal dependencies
 */
import { getFieldConfig } from '../field-config/getFieldConfig';
import type { FormItem } from '../types';

// The `@src` alias only resolves under webpack, and the field handlers pull in every editor component.
jest.mock( '@src/utilities', () => ( {} ), { virtual: true } );
jest.mock( '@src/components', () => ( { DokanTooltip: () => null } ), {
    virtual: true,
} );
jest.mock( '../field-config/index', () => ( {
    getFieldConfigFrom: () => ( {} ),
} ) );

const requiredNumberField = ( id: string ) =>
    getFieldConfig( {
        id,
        label: id,
        variant: 'number',
        required: true,
    } as FormItem );

describe( 'a required number field', () => {
    it( 'refuses a blank value', () => {
        const { isValid } = requiredNumberField( 'stock_quantity' );

        expect( isValid.required ).toBe( true );
        expect( isValid.custom( { stock_quantity: '' } ) ).toBe(
            'Please fill out this field.'
        );
    } );

    it.each( [ 'download_limit', 'download_expiry' ] )(
        'accepts a blank %s, which means unlimited',
        ( id ) => {
            const { isValid } = requiredNumberField( id );

            expect( isValid.required ).toBe( false );
            expect( isValid.custom( { [ id ]: '' } ) ).toBeNull();
        }
    );
} );

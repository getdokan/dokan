/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import { actions } from '../actions';

jest.mock( '@wordpress/api-fetch' );
// The `@src` alias only resolves under webpack; saveProduct() does not use it.
jest.mock( '@src/utilities', () => ( {} ), { virtual: true } );

const save = async ( hasRequestedVariations: boolean ) => {
    const select = {
        getProduct: jest.fn( ( id: number ) => ( { id } ) ),
        hasForm: jest.fn( () => true ),
        hasStartedResolution: jest.fn( () => hasRequestedVariations ),
        getVariations: jest.fn( () => [ { id: 11, parent_id: 10 } ] ),
    };

    await actions.saveProduct( 10 )( {
        select,
        // Run nested thunks, as the store does.
        dispatch: ( action: any ) =>
            typeof action === 'function'
                ? action( { select, dispatch: jest.fn() } )
                : action,
    } );

    return {
        select,
        paths: ( apiFetch as unknown as jest.Mock ).mock.calls.map(
            ( [ options ] ) => options.path
        ),
    };
};

describe( 'saveProduct', () => {
    beforeEach( () => {
        ( apiFetch as unknown as jest.Mock )
            .mockReset()
            .mockResolvedValue( { status: 'publish' } );
    } );

    it( 'does not request variations the page never asked for', async () => {
        const { select, paths } = await save( false );

        expect( select.getVariations ).not.toHaveBeenCalled();
        expect( paths ).toEqual( [ 'dokan/v3/products/10' ] );
    } );

    it( 'saves an expanded variation with its product', async () => {
        const { paths } = await save( true );

        expect( paths ).toContain( '/dokan/v2/products/10/variations/11' );
    } );
} );

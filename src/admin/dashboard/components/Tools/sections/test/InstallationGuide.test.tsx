import apiFetch from '@wordpress/api-fetch';
import { createRoot } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies -- `@wordpress/element` does not export `act`.
import { act } from 'react';
import InstallationGuide from '../InstallationGuide';

jest.mock( '@wordpress/api-fetch', () => ( {
    __esModule: true,
    default: jest.fn(),
} ) );
jest.mock( '@getdokan/dokan-ui', () => ( { useToast: () => jest.fn() } ), {
    virtual: true,
} );
jest.mock(
    '@dokan/components',
    () => ( {
        ToolsSection: ( { type, disabled }: any ) => (
            <button disabled={ disabled }>{ type.button }</button>
        ),
    } ),
    { virtual: true }
);

const isDisabledWhenCheckAnswers = async ( allPagesExists: string ) => {
    ( apiFetch as unknown as jest.Mock ).mockResolvedValue( {
        all_pages_exists: allPagesExists,
    } );

    const container = document.createElement( 'div' );
    const root = createRoot( container );
    await act( async () => {
        root.render( <InstallationGuide /> );
    } );
    const disabled = container.querySelector( 'button' )?.disabled;
    act( () => root.unmount() );

    return disabled;
};

describe( 'InstallationGuide', () => {
    beforeAll( () => {
        ( globalThis as any ).IS_REACT_ACT_ENVIRONMENT = true;
    } );

    it( 'keeps Regenerate enabled when the check answers "0"', async () => {
        expect( await isDisabledWhenCheckAnswers( '0' ) ).toBe( false );
    } );

    it( 'disables Regenerate when the check answers "1"', async () => {
        expect( await isDisabledWhenCheckAnswers( '1' ) ).toBe( true );
    } );
} );

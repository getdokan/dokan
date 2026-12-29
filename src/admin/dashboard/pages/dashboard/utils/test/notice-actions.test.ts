/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import { dismissAdminNotice, executeNoticeAction } from '../api';

jest.mock( '@wordpress/api-fetch' );

const reply = ( response: any ) =>
    ( apiFetch as unknown as jest.Mock ).mockResolvedValueOnce( response );
const ajaxData = { action: 'dokan_test', nonce: 'test' };

describe.each( [
    [ 'dismissAdminNotice', dismissAdminNotice ],
    [ 'executeNoticeAction', executeNoticeAction ],
] )( '%s', ( _name, send ) => {
    it.each( [
        [ 'wp_send_json_success()', { success: true } ],
        [ 'a success with data', { success: true, data: { success: true } } ],
        [ 'a custom reply without a success flag', { done: 1 } ],
    ] )( 'resolves on %s', async ( _label, response ) => {
        reply( response );
        await expect( send( ajaxData ) ).resolves.toEqual( response );
    } );

    it.each( [
        [ 'wp_send_json_error()', { success: false } ],
        [ 'a handler that returns without a reply', 0 ],
        [ 'a failed nonce check', -1 ],
    ] )( 'rejects on %s', async ( _label, response ) => {
        reply( response );
        await expect( send( ajaxData ) ).rejects.toThrow();
    } );

    it( 'rejects with the reason the server gave', async () => {
        reply( { success: false, data: 'Invalid nonce' } );
        await expect( send( ajaxData ) ).rejects.toThrow( 'Invalid nonce' );
    } );
} );

import { dateI18n, getSettings } from '@wordpress/date';

// WordPress's own route: it decides who may create, list and revoke, so this field needs no endpoint of ours.
export const PATH = '/wp/v2/users/me/application-passwords';

export type AppPassword = {
    uuid: string;
    name: string;
    created: string;
    last_used: string | null;
    last_ip: string | null;
};

export type CreatedPassword = AppPassword & { password: string };

export const messageOf = ( error: unknown, fallback: string ): string =>
    ( error as { message?: string } )?.message || fallback;

// WordPress reports these times in GMT without a zone marker.
export const formatDate = ( value: string | null ): string => {
    if ( ! value ) {
        return '—';
    }

    const utc = /(?:[zZ]|[+-]\d\d:?\d\d)$/.test( value )
        ? value
        : `${ value }Z`;

    return dateI18n( getSettings().formats.date, utc );
};

// What an HTTP MCP client sends after "Authorization: Basic ": base64 of username:password, as UTF-8 so a non-Latin username survives.
export const basicToken = ( username: string, password: string ): string => {
    // WordPress shows the password in groups of four and ignores the spaces when it signs the user in.
    const bytes = new TextEncoder().encode(
        `${ username }:${ password.replace( /\s+/g, '' ) }`
    );

    return window.btoa(
        Array.from( bytes, ( byte ) => String.fromCharCode( byte ) ).join( '' )
    );
};

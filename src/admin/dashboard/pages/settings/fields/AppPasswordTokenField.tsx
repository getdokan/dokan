import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Input, type SettingsElement } from '@wedevs/plugin-ui';
import { Check, Copy } from 'lucide-react';
import { useCopy } from '@src/dashboard/settings/store/fields/app-passwords/CopyIcon';
import { basicToken } from '@src/dashboard/settings/store/fields/app-passwords/utils';

// `app_password_token` variant: turns a pasted application password into the token an assistant sends, with the Vendor Dashboard's own conversion.
export default function AppPasswordTokenField( {
    element,
}: {
    element: SettingsElement;
} ) {
    // Kept in this component only: it never joins the settings values, so a save cannot send or store it.
    const [ password, setPassword ] = useState( '' );
    const { copied, copy } = useCopy(
        basicToken( String( element.username ?? '' ), password )
    );

    return (
        <div
            className="grid w-full grid-cols-12 items-center gap-2 p-4"
            id={ element.id }
            data-testid={ `settings-field-${ element.id }` }
        >
            <div className="col-span-12 flex flex-col gap-1 sm:col-span-8">
                <span className="text-sm font-semibold text-foreground">
                    { element.title }
                </span>
                <span className="text-xs leading-relaxed text-muted-foreground">
                    { element.description }
                </span>
            </div>
            <div className="col-span-12 flex items-center gap-2 sm:col-span-4">
                <Input
                    type="password"
                    // Keeps a password manager from filling in the account's login password.
                    autoComplete="new-password"
                    value={ password }
                    placeholder={ String( element.placeholder ?? '' ) }
                    aria-label={ String( element.placeholder ?? '' ) }
                    onChange={ ( event ) => setPassword( event.target.value ) }
                />
                <Button
                    type="button"
                    className="shrink-0"
                    disabled={ ! password.trim() }
                    onClick={ copy }
                >
                    { copied ? <Check size={ 16 } /> : <Copy size={ 16 } /> }
                    { copied
                        ? __( 'Copied', 'dokan-lite' )
                        : __( 'Copy Token', 'dokan-lite' ) }
                </Button>
            </div>
        </div>
    );
}

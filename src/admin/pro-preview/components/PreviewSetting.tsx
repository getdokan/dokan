import { useState } from '@wordpress/element';
import { ButtonToggleGroup } from '@wedevs/plugin-ui';
import type { PreviewElement } from '../types';
import Inert from './Inert';
import PreviewDialog from './PreviewDialog';
import { RowLink, RowText } from './RowParts';

// One Pro setting, greyed out in its usual place. Its control is the real component, but nothing can reach it.
const PreviewSetting = ( { element }: { element: PreviewElement } ) => {
    const [ open, setOpen ] = useState( false );
    const items = ( element.choices || [] ).map( ( choice, index ) => ( {
        value: String( index ),
        label: choice,
    } ) );

    return (
        <div
            className="dokan-pro-preview dokan-pro-preview-setting"
            id={ element.id }
        >
            <RowText element={ element } />
            <RowLink
                title={ element.title }
                onClick={ () => setOpen( true ) }
            />
            <Inert className="dokan-pro-preview-control">
                <ButtonToggleGroup items={ items } value="" variant="outline" />
            </Inert>
            <PreviewDialog
                feature={ element }
                open={ open }
                onOpenChange={ setOpen }
            />
        </div>
    );
};

export default PreviewSetting;

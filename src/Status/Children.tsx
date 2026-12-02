import { createContext, useContext } from '@wordpress/element';
import SettingsParser from './SettingsParser';
import type { StatusElement } from './Status';

type ParentKey = 'page_id' | 'tab_id' | 'section_id' | 'subsection_id';

// The key each container type's children point to it with, as in the settings schema.
const PARENT_KEYS: Record< string, ParentKey > = {
    page: 'page_id',
    tab: 'tab_id',
    section: 'section_id',
    subsection: 'subsection_id',
};

// The flat list of Status elements the REST API returns.
export const StatusContext = createContext< StatusElement[] >( [] );

// Get the children of an element, or the top level elements without a parent.
export const getChildren = (
    elements: StatusElement[],
    parent?: StatusElement
): StatusElement[] => {
    if ( ! parent ) {
        return elements.filter( ( element ) =>
            Object.values( PARENT_KEYS ).every( ( key ) => ! element[ key ] )
        );
    }

    const key = PARENT_KEYS[ parent.type ];

    return key
        ? elements.filter( ( element ) => element[ key ] === parent.id )
        : [];
};

const Children = ( { parent }: { parent: StatusElement } ) => {
    const elements = useContext( StatusContext );

    return (
        <>
            { getChildren( elements, parent ).map( ( child ) => (
                <SettingsParser key={ child.id } element={ child } />
            ) ) }
        </>
    );
};

export default Children;

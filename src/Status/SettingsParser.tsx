import { useContext } from '@wordpress/element';
import { StatusElement } from './Status';
import { StatusContext } from './Children';
import Section from './Elements/Section';
import SubSection from './Elements/SubSection';
import Heading from './Elements/Heading';
import Table from './Elements/Table';
import Paragraph from './Elements/Paragraph';
import Link from './Elements/Link';
import Button from './Elements/Button';

const SettingsParser = ( { element }: { element: StatusElement } ) => {
    const { elements } = useContext( StatusContext );

    switch ( element.type ) {
        case 'section':
            return <Section element={ element } />;
        case 'subsection':
            return <SubSection element={ element } />;
        case 'table':
            return <Table element={ element } />;
        case 'heading':
            return <Heading element={ element } />;
        case 'paragraph':
            return <Paragraph element={ element } />;
        case 'link':
            return <Link element={ element } />;
        case 'button':
            return <Button element={ element } />;

        default:
            // A custom type gets the flat list too, to find its children.
            // @ts-ignore
            return wp.hooks.applyFilters(
                'dokan_status_custom_element',
                <></>,
                element,
                elements
            );
    }
};

export default SettingsParser;

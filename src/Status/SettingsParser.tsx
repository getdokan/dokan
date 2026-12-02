import { StatusElement } from './Status';
import Section from './Elements/Section';
import SubSection from './Elements/SubSection';
import Heading from './Elements/Heading';
import Table from './Elements/Table';
import Paragraph from './Elements/Paragraph';
import Link from './Elements/Link';
import Button from './Elements/Button';

const SettingsParser = ( { element }: { element: StatusElement } ) => {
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
            // @ts-ignore
            return wp.hooks.applyFilters(
                'dokan_status_custom_element',
                <></>,
                element
            );
    }
};

export default SettingsParser;

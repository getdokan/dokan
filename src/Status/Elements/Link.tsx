import { StatusElement } from '../Status';

// self-start: in the section's column the link would stretch, so its click area and focus ring spanned the whole row.
const Link = ( { element }: { element: StatusElement } ) => {
    return (
        <a
            data-hook={ element.id }
            href={ element.url }
            className="self-start !text-xs leading-4 font-medium underline !text-[#7047EB]"
        >
            { element.title }
        </a>
    );
};
export default Link;

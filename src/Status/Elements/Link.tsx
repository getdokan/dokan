import { StatusElement } from '../Status';

const Link = ( { element }: { element: StatusElement } ) => {
    return (
        <a
            data-hook={ element.id }
            href={ element.url }
            className="!text-xs leading-4 font-medium underline !text-[#7047EB]"
        >
            { element.title }
        </a>
    );
};
export default Link;

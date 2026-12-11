import { StatusElement } from '../Status';

const Paragraph = ( { element }: { element: StatusElement } ) => {
    return (
        <p
            className="text-xs text-gray-500 max-w-[465px] whitespace-normal break-words"
            data-hook={ element.id }
        >
            { element.title }
        </p>
    );
};
export default Paragraph;

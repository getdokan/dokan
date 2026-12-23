import { StatusElement } from '../Status';

const Heading = ( { element }: { element: StatusElement } ) => {
    return (
        <div className="mb-8 ml-5" data-hook={ element.id }>
            <h2 className="text-2xl font-bold text-[#25252D] leading-[130%] sm:truncate sm:tracking-tight">
                { element.title }
            </h2>
            { element.description && (
                <p className="mt-2 text-sm font-normal text-[#25252D] leading-[140%] max-w-[580px]">
                    { element.description }
                </p>
            ) }
        </div>
    );
};
export default Heading;

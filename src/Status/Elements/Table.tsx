import { StatusElement } from '../Status';

const Table = ( { element }: { element: StatusElement } ) => {
    const headers = element.headers || [];

    return (
        <div
            className="overflow-hidden rounded-md border border-[#E9E9E9] bg-white"
            data-hook={ element.id }
        >
            <table className="dokan-status-table min-w-full">
                { headers.length > 0 && (
                    <thead className="bg-[#FDFDFD] border-b border-[#E9E9E9]">
                        <tr>
                            { headers.map( ( header, index ) => (
                                <th
                                    key={ index }
                                    scope="col"
                                    className="!px-5 !py-[17px] text-left uppercase text-xs font-normal text-[#828282] leading-[140%]"
                                >
                                    { header }
                                </th>
                            ) ) }
                        </tr>
                    </thead>
                ) }
                <tbody className="bg-white">
                    { ( element.rows || [] ).map( ( row, rowIndex ) => (
                        <tr
                            key={ rowIndex }
                            className="border-t border-[#E9E9E9] first:border-t-0 transition-colors bg-white"
                        >
                            { row.map( ( cell, cellIndex ) => (
                                <td
                                    key={ cellIndex }
                                    className="!px-6 !py-8 text-sm text-[#25252D] whitespace-nowrap"
                                >
                                    { /* A cell is a line or a list of lines; a line is a text or a code line. */ }
                                    { ( Array.isArray( cell )
                                        ? cell
                                        : [ cell ]
                                    ).map( ( line, lineIndex ) => (
                                        <p
                                            key={ lineIndex }
                                            className="text-xs text-gray-500 max-w-[465px] whitespace-normal break-words"
                                        >
                                            { 'string' === typeof line ? (
                                                line
                                            ) : (
                                                <code>{ line.code }</code>
                                            ) }
                                        </p>
                                    ) ) }
                                </td>
                            ) ) }
                        </tr>
                    ) ) }
                </tbody>
            </table>
        </div>
    );
};
export default Table;

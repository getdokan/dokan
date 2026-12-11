import {
    useContext,
    useLayoutEffect,
    useRef,
    useState,
} from '@wordpress/element';
import { DataViews, DokanTooltip } from '@dokan/components';
import { StatusContext } from '../Children';
import { StatusElement, StatusLine } from '../Status';

// Each tone's status pill (the admin lists' colours: Withdraw, Vendors), coloured text, and lighter text for the dark tooltip.
const TONES: Record< string, { pill: string; text: string; dark: string } > = {
    success: {
        pill: 'bg-[#D4FBEF] text-[#00563F]',
        text: 'text-[#00563F]',
        dark: 'text-[#6EE7B7]',
    },
    warning: {
        pill: 'bg-[#FDF2F8] text-[#9D174D]',
        text: 'text-[#9D174D]',
        dark: 'text-[#F9A8D4]',
    },
    secondary: {
        pill: 'bg-[#EFEAFF] text-[#7047EB]',
        text: 'text-[#7047EB]',
        dark: 'text-[#C4B5FD]',
    },
    destructive: {
        pill: 'bg-[#FEE2E2] text-[#B91C1C]',
        text: 'text-[#B91C1C]',
        dark: 'text-[#FCA5A5]',
    },
};

// A list cell shows its last lines; a tooltip holds all of them.
const VISIBLE_LINES = 2;

const Line = ( { line, dark }: { line: StatusLine; dark?: boolean } ) => {
    if ( 'string' === typeof line ) {
        return <>{ line }</>;
    }

    if ( 'code' in line ) {
        return <code>{ line.code }</code>;
    }

    if ( 'text' in line ) {
        return (
            <span className={ TONES[ line.tone ]?.[ dark ? 'dark' : 'text' ] }>
                { line.text }
            </span>
        );
    }

    return (
        <span
            className={ `inline-flex items-center px-3.5 py-1.5 rounded-full text-xs font-medium ${
                TONES[ line.tone ]?.pill || 'bg-[#F1F1F4] text-[#393939]'
            }` }
        >
            { line.badge }
        </span>
    );
};

// `more` ends the last line with an ellipsis, telling the cell holds more lines than it shows; `clip` cuts a long line with one.
const Lines = ( {
    lines,
    more = false,
    clip = false,
    dark = false,
}: {
    lines: StatusLine[];
    more?: boolean;
    clip?: boolean;
    dark?: boolean;
} ) => (
    <>
        { lines.map( ( line, index ) => (
            <p key={ index } className={ clip ? 'm-0 truncate' : 'm-0' }>
                <Line line={ line } dark={ dark } />
                { more && index === lines.length - 1 && ' …' }
            </p>
        ) ) }
    </>
);

type Row = { id: string; cells: Array< StatusLine | StatusLine[] > };

// Each column but the last gets its content's width plus an even share of the spare room, so the gaps between columns match and the last one ends at the table's edge.
const columnStyles = ( table: HTMLTableElement, count: number ) => {
    if ( count < 2 ) {
        return {};
    }

    const content: number[] = new Array( count ).fill( 0 );

    table
        .querySelectorAll< HTMLElement >( '[data-status-column]' )
        .forEach( ( node ) => {
            const index = Number( node.dataset.statusColumn );
            const cell = getComputedStyle( node.closest( 'td' ) ?? node );
            const width =
                node.offsetWidth +
                parseFloat( cell.paddingLeft ) +
                parseFloat( cell.paddingRight );

            content[ index ] = Math.max( content[ index ], width );
        } );
    const used = content.reduce( ( carry, width ) => carry + width, 0 );
    const spare = Math.max( 0, ( table.clientWidth - used ) / ( count - 1 ) );

    return Object.fromEntries(
        content.map( ( width, index ) => [
            `column_${ index }`,
            {
                width: `${
                    ( ( index < count - 1 ? width + spare : width ) /
                        table.clientWidth ) *
                    100
                }%`,
            },
        ] )
    );
};

const Table = ( { element }: { element: StatusElement } ) => {
    const { setTable } = useContext( StatusContext );
    const headers = element.headers || [];
    const rows = element.rows || [];
    const total = element.total ?? rows.length;
    const perPage = element.per_page || rows.length || 1;
    // A provider's row can be shorter or longer than the headers, so the widest of them sets the columns.
    const columns = Math.max(
        headers.length,
        ...rows.map( ( row ) => row.length )
    );
    const last = columns - 1;
    const page = element.page || 1;
    const wrapper = useRef< HTMLDivElement >( null );
    const [ styles, setStyles ] = useState( {} );

    // Measure again when the rows change or the table's width does, e.g. the admin menu folds.
    useLayoutEffect( () => {
        const table = wrapper.current?.querySelector( 'table' );

        if ( ! table ) {
            return;
        }

        const measure = () => setStyles( columnStyles( table, columns ) );
        const observer = new ResizeObserver( measure );

        // Measured before paint too, so the first frame already has the widths.
        measure();
        observer.observe( table );

        return () => observer.disconnect();
    }, [ element, columns ] );

    // A cell is a line or a list of lines, and the first column leads the row.
    const fields = Array.from( { length: columns }, ( _, index ) => ( {
        id: `column_${ index }`,
        // DataViews shows the field id for an empty label, so a column without a header gets a blank one.
        label: headers[ index ] || '\u00a0',
        enableSorting: false,
        enableHiding: false,
        render: ( { item }: { item: Row } ) => {
            const cell = item.cells[ index ] ?? '';
            const lines = Array.isArray( cell ) ? cell : [ cell ];
            const more = lines.length > VISIBLE_LINES;
            // A list in the last column (the log) keeps its lines short: a long line is cut and the tooltip carries it.
            const clip = index === last && index > 0 && Array.isArray( cell );
            const tooltip = more || clip;

            // w-max lets the column measure its content.
            const shown = (
                <div
                    data-status-column={ index }
                    // Reachable by keyboard when it carries a tooltip.
                    tabIndex={ tooltip ? 0 : undefined }
                    className={ `w-max whitespace-nowrap ${
                        0 === index
                            ? 'text-sm font-medium text-[#25252D]'
                            : 'text-xs leading-5 text-gray-500'
                    } ${ clip ? 'max-w-[360px]' : '' } ${
                        tooltip ? 'cursor-help' : ''
                    }` }
                >
                    <Lines
                        lines={ lines.slice( -VISIBLE_LINES ) }
                        more={ more }
                        clip={ clip }
                    />
                </div>
            );

            // A longer cell shows its last lines, cut short; hovering shows them all.
            return tooltip ? (
                <DokanTooltip content={ <Lines lines={ lines } dark /> }>
                    { shown }
                </DokanTooltip>
            ) : (
                shown
            );
        },
    } ) );

    return (
        // The dashboard borders every DataViews table and plugin-ui borders its frame too; keep the frame's, so the top and sides are not doubled.
        <div
            className="[&_table.dataviews-view-table]:border-x-0! [&_table.dataviews-view-table]:border-t-0!"
            data-hook={ element.id }
            ref={ wrapper }
        >
            <DataViews
                namespace={ `dokan-status-${ element.id }` }
                data={ rows.map( ( cells, index ) => ( {
                    id: String( index ),
                    cells,
                } ) ) }
                fields={ fields }
                view={ {
                    type: 'table',
                    page,
                    perPage,
                    fields: fields.map( ( field ) => field.id ),
                    // The column order is fixed, so the header menu offers no Move left / Move right.
                    layout: {
                        density: 'comfortable',
                        styles,
                        enableMoving: false,
                    },
                } }
                // Not responsive: its narrow-screen switch to the list layout would come back through onChangeView.
                responsive={ false }
                onChangeView={ ( view: { page?: number } ) => {
                    if ( view.page && view.page !== page ) {
                        setTable( element.id, view.page );
                    }
                } }
                paginationInfo={ {
                    totalItems: total,
                    totalPages: Math.ceil( total / perPage ),
                } }
                defaultLayouts={ { table: {} } }
            />
        </div>
    );
};
export default Table;

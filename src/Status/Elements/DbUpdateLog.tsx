import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { DataViews } from '@dokan/components';
import { StatusElement } from '../Status';

type LogItem = {
    id: number;
    upgrader: string;
    status: string;
    date: string;
    message: string;
};

type LogPage = { items: LogItem[]; total: number; pages: number };

const statusStyles: Record< string, string > = {
    complete: 'bg-[#E8F7EE] text-[#1E7046]',
    failed: 'bg-[#FDECEC] text-[#B42318]',
};

const fields = [
    {
        id: 'upgrader',
        label: __( 'Upgrader', 'dokan-lite' ),
        enableSorting: false,
    },
    {
        id: 'status',
        label: __( 'Status', 'dokan-lite' ),
        enableSorting: false,
        render: ( { item }: { item: LogItem } ) => (
            <span
                className={ `inline-block rounded px-2 py-1 text-xs font-medium capitalize ${
                    statusStyles[ item.status ] || 'bg-[#F1F1F4] text-[#575757]'
                }` }
            >
                { item.status }
            </span>
        ),
    },
    {
        id: 'date',
        label: __( 'Date', 'dokan-lite' ),
        enableSorting: false,
    },
    {
        id: 'message',
        label: __( 'Log', 'dokan-lite' ),
        enableSorting: false,
    },
];

const DbUpdateLog = ( { element }: { element: StatusElement } ) => {
    const [ log, setLog ] = useState< LogPage >( {
        items: [],
        total: 0,
        pages: 0,
    } );
    const [ loading, setLoading ] = useState( true );
    const [ view, setView ] = useState( {
        type: 'table' as const,
        perPage: 10,
        page: 1,
        // Each width is the column's usual content plus an equal share of the spare room, so every column ends with the same gap.
        layout: {
            density: 'comfortable',
            styles: {
                upgrader: { width: '23%' },
                status: { width: '17%' },
                date: { width: '23%' },
                message: { width: '37%' },
            },
        },
        fields: fields.map( ( field ) => field.id ),
    } );

    useEffect( () => {
        setLoading( true );
        apiFetch< LogPage >( {
            path: `/dokan/v1/admin/tools/db-update-log?page=${ view.page }&per_page=${ view.perPage }`,
        } )
            .then( setLog )
            .catch( () => setLog( { items: [], total: 0, pages: 0 } ) )
            .finally( () => setLoading( false ) );
    }, [ view.page, view.perPage ] );

    return (
        <div data-hook={ element.hook_key }>
            <DataViews
                data={ log.items }
                namespace="dokan-db-update-log"
                defaultLayouts={ { table: {} } }
                fields={ fields }
                getItemId={ ( item: LogItem ) => String( item.id ) }
                onChangeView={ setView }
                search={ false }
                paginationInfo={ {
                    totalItems: log.total,
                    totalPages: log.pages,
                } }
                view={ view }
                isLoading={ loading }
                emptyTitle={ __( 'No data update has run yet.', 'dokan-lite' ) }
            />
        </div>
    );
};

export default DbUpdateLog;

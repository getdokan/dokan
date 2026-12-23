import { useState, useMemo, useEffect } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useToast } from '@getdokan/dokan-ui';
import { addAction, applyFilters, removeAction } from '@wordpress/hooks';
import { Fill } from '@wordpress/components';
import { useNavigate } from 'react-router-dom';
import {
    Boxes,
    Package,
    ExternalLink,
    LayoutGrid,
    Plus,
    RefreshCw,
    Repeat,
    Hammer,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    DataViews,
    DokanBadge,
    DokanButton,
    ShortContent,
    // @ts-ignore
    // eslint-disable-next-line import/no-unresolved
    Select,
    DokanTooltip,
} from '@dokan/components';
import PriceHtml from '../../components/PriceHtml';
import { useProducts } from './hooks/useProducts';
import { useProductCategories } from './hooks/useProductCategories';
import { QuickViewModal } from './QuickViewModal';
import QuickCreateModal from '../product-editor/QuickCreateModal';
import type { ProductItem, ProductStatus, ProductFilterState } from './types';

// ── Helpers ──────────────────────────────────────────────────────────────────

const getStatusBadgeVariant = ( status: string ) => {
    let variant: string;
    switch ( status ) {
        case 'publish':
            variant = 'success';
            break;
        case 'draft':
            variant = 'secondary';
            break;
        case 'pending':
            variant = 'warning';
            break;
        case 'future':
            variant = 'info';
            break;
        default:
            variant = 'info';
    }

    /**
     * Filter the badge variant used for a product status.
     *
     * @since 5.0.0
     *
     * @param {string} variant Default variant.
     * @param {string} status  Product status slug.
     */
    return applyFilters(
        'dokan_product_status_badge_variant',
        variant,
        status
    ) as string;
};

const getStatusLabel = ( status: string ) => {
    let label: string;
    switch ( status ) {
        case 'publish':
            label = __( 'Published', 'dokan-lite' );
            break;
        case 'draft':
            label = __( 'Draft', 'dokan-lite' );
            break;
        case 'pending':
            label = __( 'Pending Review', 'dokan-lite' );
            break;
        case 'future':
            label = __( 'Scheduled', 'dokan-lite' );
            break;
        default:
            label = status;
    }

    /**
     * Filter the human-readable label for a product status.
     *
     * @since 5.0.0
     *
     * @param {string} label  Default label.
     * @param {string} status Product status slug.
     */
    return applyFilters(
        'dokan_product_status_label',
        label,
        status
    ) as string;
};

/**
 * Product types the current vendor may use, as a `{ slug: label }` map.
 *
 * Localized from PHP through the `dokan_product_types` filter, so types that
 * come from modules — subscriptions, auctions, … — carry their own translated
 * label. Lite alone localizes a plain slug list, which yields an empty map.
 */
const getVendorProductTypes = (): Record< string, string > => {
    const types = ( window as any ).dokan?.product_types;

    return types && ! Array.isArray( types ) ? types : {};
};

const PRODUCT_TYPE_LABELS: Record< string, string > = {
    simple: __( 'Simple', 'dokan-lite' ),
    variable: __( 'Variable', 'dokan-lite' ),
    grouped: __( 'Grouped', 'dokan-lite' ),
    external: __( 'External/Affiliate', 'dokan-lite' ),
};

/**
 * Icon per product type.
 *
 * Types owned by a module are listed too: the products keep their type when the
 * module is deactivated, so this is the baseline that keeps such a row from
 * looking like a simple product. A module that needs richer output (the auction
 * one greys the icon for closed auctions) still overrides the whole cell
 * through `dokan_product_list_table_fields`.
 */
const PRODUCT_TYPE_ICONS: Record< string, LucideIcon > = {
    simple: Package,
    variable: Boxes,
    grouped: LayoutGrid,
    external: ExternalLink,
    subscription: RefreshCw,
    'variable-subscription': Repeat,
    // Matches the auction module's own icon, so toggling it doesn't change the
    // glyph — only the extras the module layers on.
    auction: Hammer,
};

const getProductTypeLabel = ( item: ProductItem ) => {
    // The REST payload is typed, not guaranteed: a row without a type must not
    // take the whole listing down with it.
    const type = item.type || 'simple';

    const label =
        PRODUCT_TYPE_LABELS[ type ] ??
        getVendorProductTypes()[ type ] ??
        // Unknown type: humanize the slug rather than mislabel it as Simple.
        type.replace( /[-_]/g, ' ' ).replace( /^./, ( c ) => c.toUpperCase() );

    /**
     * Filter the human-readable label for a product type.
     *
     * @since 5.1.3
     *
     * @param {string} label Default label.
     * @param {string} type  Product type slug.
     */
    return applyFilters( 'dokan_product_type_label', label, type ) as string;
};

const ProductTypeIcon = ( { item }: { item: ProductItem } ) => {
    const Icon = PRODUCT_TYPE_ICONS[ item.type ] ?? Package;

    return <Icon className="w-5 h-5 text-gray-500" />;
};

// ── Product type options ──────────────────────────────────────────────────────

const PRODUCT_TYPE_OPTIONS = Object.entries( PRODUCT_TYPE_LABELS ).map(
    ( [ value, label ] ) => ( { value, label } )
);

// ── Product listing localized data from PHP ───────────────────────────────────

interface SubscriptionInfo {
    remaining_products: true | number;
    can_post_product: boolean;
    subscription_url?: string;
}

interface ProductListingConfig {
    can_add_product?: boolean;
    new_product_url?: string;
    is_legacy_editor_preferred?: boolean;
    /**
     * When true, the "Add new product" button opens the lightweight
     * schema-driven quick-create modal instead of navigating to the full
     * create page. Localized from PHP (admin setting). Ignored when the legacy
     * editor is preferred.
     */
    is_quick_create_enabled?: boolean;
    can_import?: boolean;
    can_export?: boolean;
    import_url?: string;
    export_url?: string;
    subscription?: SubscriptionInfo;
}

// ── Component ─────────────────────────────────────────────────────────────────

function ProductList() {
    const toast = useToast();
    const navigate = useNavigate();
    const [ selection, setSelection ] = useState< string[] >( [] );
    const [ quickViewProduct, setQuickViewProduct ] =
        useState< ProductItem | null >( null );
    const [ isQuickCreateOpen, setIsQuickCreateOpen ] = useState( false );

    const [ filterArgs, setFilterArgs ] = useState< ProductFilterState >( {
        page: 1,
        per_page: 10,
        status: 'all',
        search: '',
        category: '',
        type: '',
        year_month: '',
    } );

    const {
        data,
        isLoading,
        totalItems,
        totalPages,
        statusCounts,
        instockCount,
        outstockCount,
        monthOptions,
        subscriptionRemaining,
        fetchProducts,
        fetchStatusCounts,
        deleteProduct,
        deleteProducts,
        updateProductsStatus,
    } = useProducts( filterArgs );

    const { options: categoryOptions } = useProductCategories();

    const subscriptionInfo: SubscriptionInfo | undefined = ( window as any )
        .dokanFrontend?.product_listing?.subscription;

    const effectiveRemaining: true | number | undefined =
        subscriptionRemaining?.remaining_products ??
        subscriptionInfo?.remaining_products;
    const effectiveCanPost: boolean =
        subscriptionRemaining?.can_post_product ??
        subscriptionInfo?.can_post_product ??
        true;

    const subscriptionLimitReached =
        subscriptionInfo !== undefined &&
        ( effectiveRemaining === 0 || ! effectiveCanPost );

    // ── Fields (columns) ─────────────────────────────────────────────────────

    const fields = [
        {
            id: 'name',
            label: __( 'Products', 'dokan-lite' ),
            enableSorting: false,
            isPrimary: true,
            render: ( { item }: { item: ProductItem } ) => (
                <div className="flex items-center gap-3 min-w-xs">
                    <div className="w-12 h-12 overflow-hidden bg-gray-100 rounded-lg shrink-0">
                        { item.images?.[ 0 ]?.src ? (
                            <img
                                src={ item.images[ 0 ].src }
                                alt={ item.images[ 0 ].alt || item.name }
                                className="object-cover w-full h-full"
                            />
                        ) : (
                            <div className="w-full h-full bg-gray-100" />
                        ) }
                    </div>
                    <div>
                        <a
                            href={ item.edit_url }
                            className="font-medium text-dokan-link cursor-pointer block focus:outline-none!"
                        >
                            <ShortContent
                                content={ item.name }
                                maxLength={ 32 }
                            />
                        </a>
                        <span className="block text-xs text-gray-500">
                            { sprintf(
                                /* translators: %s: SKU */
                                __( 'SKU: %s', 'dokan' ),
                                item.sku || '—'
                            ) }
                        </span>
                    </div>
                </div>
            ),
        },
        {
            id: 'type',
            label: __( 'Type', 'dokan-lite' ),
            enableSorting: false,
            render: ( { item }: { item: ProductItem } ) => {
                const label = getProductTypeLabel( item );

                // The glyph is the only content of this cell and its SVG is
                // aria-hidden, so without a name here the column reads as empty.
                return (
                    <DokanTooltip content={ label }>
                        <span
                            className="inline-flex items-center"
                            role="img"
                            aria-label={ label }
                        >
                            <ProductTypeIcon item={ item } />
                        </span>
                    </DokanTooltip>
                );
            },
        },
        {
            id: 'stock',
            label: __( 'Stock', 'dokan-lite' ),
            enableSorting: false,
            render: ( { item }: { item: ProductItem } ) => {
                if ( item.manage_stock && item.stock_quantity !== null ) {
                    const qty = item.stock_quantity;
                    const isLow = qty <= 10;
                    return (
                        <span
                            className={
                                isLow
                                    ? 'text-red-600 font-medium'
                                    : 'text-green-600 font-medium'
                            }
                        >
                            { qty }
                        </span>
                    );
                }
                return (
                    <span
                        className={
                            item.in_stock ? 'text-green-600' : 'text-red-600'
                        }
                    >
                        { item.in_stock
                            ? __( 'In stock', 'dokan-lite' )
                            : __( 'Out of stock', 'dokan-lite' ) }
                    </span>
                );
            },
        },
        {
            id: 'status',
            label: __( 'Status', 'dokan-lite' ),
            enableSorting: false,
            render: ( { item }: { item: ProductItem } ) => (
                <DokanBadge
                    variant={ getStatusBadgeVariant( item.status ) }
                    label={ getStatusLabel( item.status ) }
                />
            ),
        },
        {
            id: 'price',
            label: __( 'Price', 'dokan-lite' ),
            enableSorting: false,
            render: ( { item }: { item: ProductItem } ) => {
                if ( ! item.price ) {
                    return <span className="text-gray-400">{ '—' }</span>;
                }
                if ( item.on_sale && item.regular_price && item.sale_price ) {
                    return (
                        <div className="flex flex-col">
                            <span className="text-red-400 line-through">
                                <PriceHtml price={ item.regular_price } />
                            </span>
                            <span className="font-medium text-green-600">
                                <PriceHtml price={ item.sale_price } />
                            </span>
                        </div>
                    );
                }
                return <PriceHtml price={ item.price } />;
            },
        },
        {
            id: 'earning',
            label: __( 'Earning', 'dokan-lite' ),
            enableSorting: false,
            render: ( { item }: { item: ProductItem } ) =>
                item.earning !== null && item.earning !== undefined ? (
                    <PriceHtml price={ String( item.earning ) } />
                ) : (
                    <span className="text-gray-400">{ '—' }</span>
                ),
        },
        {
            id: 'views',
            label: __( 'Views', 'dokan-lite' ),
            enableSorting: false,
            render: ( { item }: { item: ProductItem } ) => (
                <span>{ item.page_view ?? 0 }</span>
            ),
        },
    ];

    const [ view, setView ] = useState( {
        perPage: 10,
        page: 1,
        search: '',
        type: 'table',
        status: 'all',
        titleField: 'name',
        fields: [
            'type',
            'stock',
            'status',
            'price',
            'earning',
            'advertise',
            'views',
        ],
    } );

    /**
     * Filter the product list table fields (columns).
     * Allows Pro modules and third-party plugins to add, remove, or modify columns.
     *
     * @param {Array}              fields     Default field definitions.
     * @param {ProductFilterState} filterArgs Current filter state.
     */
    const filteredFields = applyFilters(
        'dokan_product_list_table_fields',
        fields,
        filterArgs
    ) as typeof fields;

    // ── Tabs ─────────────────────────────────────────────────────────────────

    const onTabSelect = ( value: string ) => {
        if ( value === 'instock' ) {
            setFilterArgs( ( prev ) => ( {
                ...prev,
                status: 'all',
                in_stock: true,
                page: 1,
                search: '',
            } ) );
        } else if ( value === 'outofstock' ) {
            setFilterArgs( ( prev ) => ( {
                ...prev,
                status: 'all',
                in_stock: false,
                page: 1,
                search: '',
            } ) );
        } else {
            setFilterArgs( ( prev ) => ( {
                ...prev,
                status: value as ProductStatus,
                in_stock: undefined,
                page: 1,
                search: '',
            } ) );
        }
        setView( ( prev ) => ( {
            ...prev,
            page: 1,
            status: value,
            search: '',
        } ) );
        setSelection( [] );
    };

    // ── Page notices (above heading, injected by Pro modules via filter) ─────────

    const pageNotices = useMemo( () => {
        const base: ProductListingConfig =
            ( window as any ).dokanFrontend?.product_listing ?? {};

        const config: ProductListingConfig =
            subscriptionInfo && effectiveRemaining !== undefined
                ? {
                      ...base,
                      subscription: {
                          ...subscriptionInfo,
                          remaining_products: effectiveRemaining,
                          can_post_product: effectiveCanPost,
                      },
                  }
                : base;
        return applyFilters(
            'dokan_product_list_page_notices',
            [] as JSX.Element[],
            config
        ) as JSX.Element[];
    }, [ effectiveRemaining, effectiveCanPost, subscriptionInfo ] );

    const headerButtons = useMemo( () => {
        const base: ProductListingConfig =
            ( window as any ).dokanFrontend?.product_listing ?? {};
        const config: ProductListingConfig =
            subscriptionInfo && effectiveRemaining !== undefined
                ? {
                      ...base,
                      subscription: {
                          ...subscriptionInfo,
                          remaining_products: effectiveRemaining,
                          can_post_product: effectiveCanPost,
                      },
                  }
                : base;

        if ( subscriptionLimitReached ) {
            return [] as JSX.Element[];
        }

        const buttons: JSX.Element[] = [];

        if ( config.can_add_product ) {
            const useLegacy =
                config.is_legacy_editor_preferred && !! config.new_product_url;
            const useQuickModal = ! useLegacy && config.is_quick_create_enabled;
            buttons.push(
                <DokanButton
                    key="add-product"
                    onClick={ () => {
                        if ( useLegacy ) {
                            window.location.href =
                                config.new_product_url as string;
                            return;
                        }
                        if ( useQuickModal ) {
                            setIsQuickCreateOpen( true );
                            return;
                        }
                        navigate( '/products/create' );
                    } }
                >
                    <Plus size={ 16 } />
                    { __( 'Add new product', 'dokan-lite' ) }
                </DokanButton>
            );
        }

        return applyFilters(
            'dokan_product_list_header_buttons',
            buttons,
            config
        ) as JSX.Element[];
    }, [
        effectiveRemaining,
        effectiveCanPost,
        subscriptionLimitReached,
        subscriptionInfo,
        navigate,
    ] );

    const tabs = useMemo( () => {
        const countMap: Record< string, number > = {};
        statusCounts.forEach( ( s ) => {
            countMap[ s.value ] = s.count;
        } );

        const items = [
            {
                value: 'all',
                label: __( 'All', 'dokan-lite' ),
                count: countMap.all ?? 0,
            },
            {
                value: 'publish',
                label: __( 'Published', 'dokan-lite' ),
                count: countMap.publish ?? 0,
            },
            {
                value: 'pending',
                label: __( 'Pending Review', 'dokan-lite' ),
                count: countMap.pending ?? 0,
            },
            {
                value: 'draft',
                label: __( 'Draft', 'dokan-lite' ),
                count: countMap.draft ?? 0,
            },
            {
                value: 'instock',
                label: __( 'In stock', 'dokan-lite' ),
                count: instockCount,
            },
            {
                value: 'outofstock',
                label: __( 'Out of stock', 'dokan-lite' ),
                count: outstockCount,
            },
        ];

        /**
         * Filter the product list table tabs.
         *
         * @since 5.0.0
         *
         * @param {Array}  items   Default tab definitions.
         * @param {Object} context Context with statusCounts + current filterArgs.
         */
        return {
            items: applyFilters( 'dokan_product_list_table_tabs', items, {
                statusCounts,
                filterArgs,
            } ) as typeof items,
            onSelect: onTabSelect,
        };
    }, [ statusCounts, instockCount, outstockCount, filterArgs ] );

    // ── Filter fields ─────────────────────────────────────────────────────────

    /**
     * Product type options for the listing's "Product Type" filter.
     *
     * Pro modules whose product type is revealed in this list (see
     * `dokan_product_list_exclude_types`) add their type here so vendors can
     * filter by it — e.g. the auction module appends 'auction'.
     *
     * @since 5.0.10
     *
     * @param {Array} options Default product type options ({ value, label }).
     */
    const productTypeOptions = useMemo(
        () =>
            applyFilters(
                'dokan_product_list_type_options',
                PRODUCT_TYPE_OPTIONS
            ) as typeof PRODUCT_TYPE_OPTIONS,
        []
    );

    const filterFields = useMemo(
        () => [
            {
                id: 'year_month',
                label: __( 'Date', 'dokan-lite' ),
                field: (
                    <Select
                        key="month-select"
                        isClearable
                        placeholder={ __( 'All dates', 'dokan-lite' ) }
                        options={ monthOptions }
                        value={
                            monthOptions.find(
                                ( o ) => o.value === filterArgs.year_month
                            ) ?? null
                        }
                        onChange={ ( option: { value: string } | null ) => {
                            setFilterArgs( ( prev ) => ( {
                                ...prev,
                                year_month: option?.value ?? '',
                                page: 1,
                            } ) );
                        } }
                    />
                ),
            },
            {
                id: 'category',
                label: __( 'Category', 'dokan-lite' ),
                field: (
                    <Select
                        key="category-select"
                        isClearable
                        placeholder={ __( 'All categories', 'dokan-lite' ) }
                        options={ categoryOptions }
                        value={
                            categoryOptions.find(
                                ( o ) => o.value === filterArgs.category
                            ) ?? null
                        }
                        onChange={ ( option: { value: number } | null ) => {
                            setFilterArgs( ( prev ) => ( {
                                ...prev,
                                category: option?.value ?? '',
                                page: 1,
                            } ) );
                        } }
                    />
                ),
            },
            {
                id: 'type',
                label: __( 'Product Type', 'dokan-lite' ),
                field: (
                    <Select
                        key="type-select"
                        isClearable
                        placeholder={ __( 'All types', 'dokan-lite' ) }
                        options={ productTypeOptions }
                        value={
                            productTypeOptions.find(
                                ( o ) => o.value === filterArgs.type
                            ) ?? null
                        }
                        onChange={ ( option: { value: string } | null ) => {
                            setFilterArgs( ( prev ) => ( {
                                ...prev,
                                type: option?.value ?? '',
                                page: 1,
                            } ) );
                        } }
                    />
                ),
            },
        ],
        [
            monthOptions,
            categoryOptions,
            productTypeOptions,
            filterArgs.year_month,
            filterArgs.category,
            filterArgs.type,
        ]
    );

    const allFilterFields = useMemo(
        () =>
            applyFilters(
                'dokan_product_list_filter_fields',
                filterFields,
                filterArgs,
                setFilterArgs
            ) as typeof filterFields,
        [ filterFields, filterArgs ]
    );

    // ── Actions ───────────────────────────────────────────────────────────────

    const actions = useMemo(
        () => [
            {
                id: 'edit-details',
                label: () => __( 'Edit details', 'dokan-lite' ),
                isEligible: ( item: ProductItem ) => !! item.edit_url,
                callback: ( [ item ]: ProductItem[] ) => {
                    if ( item.edit_url ) {
                        window.location.href = item.edit_url;
                    }
                },
            },
            {
                id: 'quick-view',
                label: () => __( 'Quick view', 'dokan-lite' ),
                callback: ( [ item ]: ProductItem[] ) => {
                    setQuickViewProduct( item );
                },
            },
            {
                id: 'view-in-site',
                label: () => __( 'View in site', 'dokan-lite' ),
                callback: ( [ item ]: ProductItem[] ) => {
                    if ( item.permalink ) {
                        window.open( item.permalink, '_blank' );
                    }
                },
            },
            {
                id: 'delete',
                label: __( 'Delete Permanently', 'dokan-lite' ),
                isDestructive: true,
                supportsBulk: true,
                callback: async ( items: ProductItem[] ) => {
                    try {
                        if ( items.length === 1 ) {
                            await deleteProduct( items[ 0 ].id );
                        } else {
                            await deleteProducts( items.map( ( i ) => i.id ) );
                        }
                        toast( {
                            type: 'success',
                            title:
                                items.length === 1
                                    ? __(
                                          'Product deleted successfully.',
                                          'dokan-lite'
                                      )
                                    : __(
                                          'Products deleted successfully.',
                                          'dokan-lite'
                                      ),
                        } );
                        setSelection( [] );
                        fetchProducts();
                        fetchStatusCounts();
                    } catch {
                        toast( {
                            type: 'error',
                            title:
                                items.length === 1
                                    ? __(
                                          'Failed to delete product.',
                                          'dokan-lite'
                                      )
                                    : __(
                                          'Failed to delete products.',
                                          'dokan-lite'
                                      ),
                        } );
                    }
                },
            },
            {
                id: 'bulk-publish',
                label: ( items: ProductItem[] ) =>
                    items.length > 1
                        ? __( 'Publish Products', 'dokan-lite' )
                        : __( 'Publish Product', 'dokan-lite' ),
                supportsBulk: true,
                isEligible: ( item: ProductItem ) => {
                    if ( item.status === 'publish' ) {
                        return false;
                    }
                    if (
                        subscriptionLimitReached &&
                        ! [ 'publish', 'pending' ].includes( item.status )
                    ) {
                        return false;
                    }
                    return true;
                },
                callback: async ( items: ProductItem[] ) => {
                    let toPublish = items;
                    let skipped = 0;

                    if (
                        subscriptionInfo &&
                        effectiveRemaining !== undefined &&
                        effectiveRemaining !== true
                    ) {
                        const remaining = effectiveRemaining as number;
                        if ( remaining <= 0 ) {
                            toast( {
                                type: 'error',
                                title: __(
                                    'You have reached your subscription product limit.',
                                    'dokan'
                                ),
                            } );
                            return;
                        }
                        if ( items.length > remaining ) {
                            toPublish = items.slice( 0, remaining );
                            skipped = items.length - remaining;
                        }
                    }

                    try {
                        const saved = await updateProductsStatus(
                            toPublish.map( ( i ) => i.id ),
                            'publish'
                        );

                        // A vendor who can't publish directly is held for review, so don't report those products as published.
                        const inReview = saved.filter(
                            ( item ) => item?.status === 'pending'
                        ).length;
                        const published = saved.filter(
                            ( item ) => item?.status === 'publish'
                        ).length;
                        // A vendor over the subscription limit gets the product back as a draft.
                        skipped += saved.length - inReview - published;

                        if ( inReview > 0 ) {
                            toast( {
                                type: 'info',
                                title: sprintf(
                                    /* translators: %d: number of products submitted for review */
                                    _n(
                                        '%d product submitted for review.',
                                        '%d products submitted for review.',
                                        inReview,
                                        'dokan-lite'
                                    ),
                                    inReview
                                ),
                                subtitle: _n(
                                    'It will be published once the marketplace approves it.',
                                    'They will be published once the marketplace approves them.',
                                    inReview,
                                    'dokan-lite'
                                ),
                            } );
                        }

                        if ( skipped > 0 ) {
                            toast( {
                                type: 'warning',
                                title: sprintf(
                                    /* translators: 1: published count, 2: skipped count */
                                    __(
                                        '%1$d product(s) published. %2$d product(s) could not be published due to your subscription limit.',
                                        'dokan'
                                    ),
                                    published,
                                    skipped
                                ),
                            } );
                        } else if ( published > 0 ) {
                            toast( {
                                type: 'success',
                                title:
                                    published === 1
                                        ? __(
                                              'Product published successfully.',
                                              'dokan-lite'
                                          )
                                        : __(
                                              'Products published successfully.',
                                              'dokan-lite'
                                          ),
                            } );
                        }

                        setSelection( [] );
                        fetchProducts();
                        fetchStatusCounts();
                    } catch {
                        toast( {
                            type: 'error',
                            title:
                                items.length === 1
                                    ? __(
                                          'Failed to publish product.',
                                          'dokan-lite'
                                      )
                                    : __(
                                          'Failed to publish products.',
                                          'dokan-lite'
                                      ),
                        } );
                    }
                },
            },
        ],
        [
            deleteProduct,
            deleteProducts,
            updateProductsStatus,
            fetchProducts,
            fetchStatusCounts,
            toast,
            subscriptionInfo,
            effectiveRemaining,
            subscriptionLimitReached,
        ]
    );

    /**
     * Filter the product list table actions (row and bulk).
     * Allows Pro modules and third-party plugins to add, remove, or modify actions.
     *
     * @since 5.0.0
     *
     * @param {Array}  actions Default action definitions.
     * @param {Object} context Context with helpers (fetchProducts, fetchStatusCounts, selection, setSelection).
     */
    const filteredActions = useMemo(
        () =>
            applyFilters( 'dokan_product_list_table_actions', actions, {
                fetchProducts,
                fetchStatusCounts,
                selection,
                setSelection,
            } ) as typeof actions,
        [ actions, selection, fetchProducts, fetchStatusCounts, setSelection ]
    );

    // ── View change ───────────────────────────────────────────────────────────

    const onViewChange = ( newView: typeof view ) => {
        setView( newView );
        setFilterArgs( ( prev ) => ( {
            ...prev,
            page: newView.page,
            per_page: newView.perPage,
            search: newView.search ?? '',
        } ) );
    };

    // ── Filter callbacks ──────────────────────────────────────────────────────

    const onFilterRemove = ( filterId: string ) => {
        setFilterArgs( ( prev ) => ( {
            ...prev,
            [ filterId ]: '',
            page: 1,
        } ) );
    };

    const onFilterReset = () => {
        setFilterArgs( ( prev ) => ( {
            ...prev,
            category: '',
            type: '',
            year_month: '',
            product_brand: '',
            filter_by_other: '',
            page: 1,
        } ) );
    };

    useEffect( () => {
        addAction( 'dokan_product_list_refresh', 'dokan/product-list', () => {
            fetchProducts();
            fetchStatusCounts();
            setSelection( [] );
        } );
        return () => {
            removeAction( 'dokan_product_list_refresh', 'dokan/product-list' );
        };
    }, [ fetchProducts, fetchStatusCounts, setSelection ] );

    // ── Render ────────────────────────────────────────────────────────────────

    return (
        <>
            { headerButtons.length > 0 && (
                <Fill name="dokan-header-actions">{ headerButtons }</Fill>
            ) }

            { pageNotices.length > 0 && (
                <Fill name="dokan-before-header">
                    { pageNotices.map( ( notice, i ) => (
                        <div key={ i } className="col-span-4">
                            { notice }
                        </div>
                    ) ) }
                </Fill>
            ) }

            <DataViews
                namespace="dokan-products-data-view"
                data={ data }
                fields={ filteredFields }
                view={ view }
                onChangeView={ onViewChange }
                getItemId={ ( item: ProductItem ) => item.id }
                isLoading={ isLoading }
                paginationInfo={ { totalItems, totalPages } }
                tabs={ tabs }
                filter={ {
                    fields: allFilterFields,
                    onFilterRemove,
                    onReset: onFilterReset,
                } }
                search={ true }
                actions={ filteredActions }
                selection={ selection }
                onChangeSelection={ ( ids: string[] ) => setSelection( ids ) }
            />

            { /* Read-only quick view */ }
            <QuickViewModal
                product={ quickViewProduct }
                onClose={ () => setQuickViewProduct( null ) }
            />

            { /* Lightweight schema-driven create — mount only while open so a
                 transient init failure resets on the next open. */ }
            { isQuickCreateOpen && (
                <QuickCreateModal
                    isOpen
                    onClose={ () => setIsQuickCreateOpen( false ) }
                    onCreated={ () => {
                        setIsQuickCreateOpen( false );
                        fetchProducts();
                        fetchStatusCounts();
                    } }
                />
            ) }

            {
                applyFilters( 'dokan_product_list_after_content', null, {
                    fetchProducts,
                    fetchStatusCounts,
                    selection,
                    setSelection,
                    data,
                } ) as React.ReactNode
            }
        </>
    );
}

export default ProductList;

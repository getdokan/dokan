import { addFilter } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import { DokanBadge } from '@dokan/components';

type CJFlags = {
    removed?: boolean;
    off_sale_reason?: string;
    variations_off?: number;
};

// Mark CJ products in the vendor product list, plus why one is off sale or gone from CJ.
addFilter(
    'dokan_product_list_table_fields',
    'dokan-lite/cj-dropshipping',
    ( fields: any[] ) =>
        fields.map( ( field ) => {
            if ( 'name' !== field.id || typeof field.render !== 'function' ) {
                return field;
            }

            return {
                ...field,
                render: ( props: { item: { dokan_cj?: CJFlags } } ) => {
                    const flags = props.item?.dokan_cj;

                    return (
                        <div className="flex flex-col gap-1">
                            { field.render( props ) }
                            { flags && (
                                // Line up with the name, past the 48px thumbnail and its gap.
                                <div className="flex flex-wrap gap-1 pl-15">
                                    <span data-testid="cj-badge">
                                        <DokanBadge
                                            variant="secondary"
                                            label={ __( 'CJ', 'dokan-lite' ) }
                                        />
                                    </span>
                                    { flags?.removed && (
                                        <span data-testid="cj-removed-badge">
                                            <DokanBadge
                                                variant="danger"
                                                label={ __(
                                                    'Removed by CJ',
                                                    'dokan-lite'
                                                ) }
                                            />
                                        </span>
                                    ) }
                                    { 'category' === flags?.off_sale_reason && (
                                        <span data-testid="cj-category-badge">
                                            <DokanBadge
                                                variant="warning"
                                                label={ __(
                                                    'Off sale: CJ category blocked',
                                                    'dokan-lite'
                                                ) }
                                            />
                                        </span>
                                    ) }
                                    { 'loss' === flags?.off_sale_reason && (
                                        <DokanBadge
                                            variant="warning"
                                            label={ __(
                                                'Off sale: price below CJ cost',
                                                'dokan-lite'
                                            ) }
                                        />
                                    ) }
                                    { ( flags?.variations_off ?? 0 ) > 0 && (
                                        <span data-testid="cj-variations-off-badge">
                                            <DokanBadge
                                                variant="warning"
                                                label={ sprintf(
                                                    /* translators: %d: number of variations */
                                                    _n(
                                                        '%d variation off sale: price below CJ cost',
                                                        '%d variations off sale: price below CJ cost',
                                                        flags?.variations_off ??
                                                            0,
                                                        'dokan-lite'
                                                    ),
                                                    flags?.variations_off ?? 0
                                                ) }
                                            />
                                        </span>
                                    ) }
                                </div>
                            ) }
                        </div>
                    );
                },
            };
        } )
);

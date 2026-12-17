/* global wp, dokan, dokan_sweetalert, accounting, _ */
jQuery( function ( $ ) {
    /**
     * Variations actions
     */
    var Dokan_Product_Variation_Actions = {
        /**
         * Initialize variations actions
         */
        init() {
            $( '#dokan-variable-product-options' )
                .on(
                    'change',
                    'input.variable_is_downloadable',
                    this.variable_is_downloadable
                )
                .on(
                    'change',
                    'input.variable_is_virtual',
                    this.variable_is_virtual
                )
                .on(
                    'change',
                    'input.variable_manage_stock',
                    this.variable_manage_stock
                )
                .on( 'click', '.expand_all', this.expand_all )
                .on( 'click', '.close_all', this.close_all )
                // .on( 'click', 'button.notice-dismiss', this.notice_dismiss )
                .on(
                    'click',
                    '.dokan-product-variation-itmes .sort',
                    this.set_menu_order
                )
                .on( 'reload', this.reload );

            $(
                'input.variable_is_downloadable, input.variable_is_virtual, input.variable_manage_stock'
            ).trigger( 'change' );
            $( '.dokan-product-variation-wrapper' ).on(
                'dokan_variations_loaded',
                this.variations_loaded
            );
            $( document.body ).on(
                'dokan_variations_added',
                this.variation_added
            );
            this.variation_toggle_init();
        },

        /**
         * Reload UI
         *
         * @param {Object} event
         * @param {Int}    qty
         */
        reload() {
            Dokan_Product_Variation_Ajax.load_variations( 1 );
            Dokan_Product_Variation_PageNav.set_paginav( 0 );
        },

        /**
         * Check if variation is downloadable and show/hide elements
         */
        variable_is_downloadable() {
            $( this )
                .closest( '.dokan-product-variation-itmes' )
                .find( '.show_if_variation_downloadable' )
                .hide();

            if ( $( this ).is( ':checked' ) ) {
                $( this )
                    .closest( '.dokan-product-variation-itmes' )
                    .find( '.show_if_variation_downloadable' )
                    .show();
            }
        },

        /**
         * Check if variation is virtual and show/hide elements
         */
        variable_is_virtual() {
            $( this )
                .closest( '.dokan-product-variation-itmes' )
                .find( '.hide_if_variation_virtual' )
                .show();

            if ( $( this ).is( ':checked' ) ) {
                $( this )
                    .closest( '.dokan-product-variation-itmes' )
                    .find( '.hide_if_variation_virtual' )
                    .hide();
            }
        },

        /**
         * Check if variation manage stock and show/hide elements
         */
        variable_manage_stock() {
            $( this )
                .closest( '.dokan-product-variation-itmes' )
                .find( '.show_if_variation_manage_stock' )
                .slideUp( 'fast' );
            $( this )
                .closest( '.dokan-product-variation-itmes' )
                .find( '.hide_if_variation_manage_stock' )
                .slideDown( 'fast' );

            if ( $( this ).is( ':checked' ) ) {
                $( this )
                    .closest( '.dokan-product-variation-itmes' )
                    .find( '.show_if_variation_manage_stock' )
                    .slideDown( 'fast' );
                $( this )
                    .closest( '.dokan-product-variation-itmes' )
                    .find( '.hide_if_variation_manage_stock' )
                    .slideUp( 'fast' );
            }
        },

        expand_all( e ) {
            $( this )
                .closest( '#dokan-variable-product-options-inner' )
                .find(
                    '.dokan-product-variation-itmes > .dokan-variable-attributes'
                )
                .show();
            return false;
        },

        close_all( e ) {
            $( this )
                .closest( '#dokan-variable-product-options-inner' )
                .find(
                    '.dokan-product-variation-itmes > .dokan-variable-attributes'
                )
                .hide();
            return false;
        },

        variation_toggle_init() {
            $( '.dokan-attribute-variation-options' ).on(
                'click',
                'h3.variation-topbar-heading',
                function ( e ) {
                    e.preventDefault();

                    const self = $( this );

                    self.closest( '.dokan-product-variation-itmes' )
                        .find( '.dokan-variable-attributes' )
                        .slideToggle( 300, function () {
                            if ( $( this ).is( ':visible' ) ) {
                                self.closest( '.dokan-product-variation-itmes' )
                                    .find( 'i.fa-sort-desc' )
                                    .removeClass( 'fa-flip-horizointal' )
                                    .addClass( 'fa-flip-vertical' );
                            } else {
                                self.closest( '.dokan-product-variation-itmes' )
                                    .find( 'i.fa-sort-desc' )
                                    .removeClass( 'fa-flip-vertical' )
                                    .addClass( 'fa-flip-horizointal' );
                            }
                        } );
                }
            );

            $( '.dokan-attribute-variation-options' ).on(
                'click',
                '.toggle-variation-content',
                function ( e ) {
                    e.preventDefault();

                    const self = $( this );

                    self.closest( '.dokan-product-variation-itmes' )
                        .find( '.dokan-variable-attributes' )
                        .slideToggle( 300, function () {
                            if ( $( this ).is( ':visible' ) ) {
                                self.removeClass(
                                    'fa-flip-horizointal'
                                ).addClass( 'fa-flip-vertical' );
                            } else {
                                self.removeClass( 'fa-flip-vertical' ).addClass(
                                    'fa-flip-horizointal'
                                );
                            }
                        } );

                    return false;
                }
            );
        },

        formatMoney( amount ) {
            return accounting.formatMoney( amount, {
                symbol: dokan.currency_format_symbol,
                decimal: dokan.currency_format_decimal_sep,
                thousand: dokan.currency_format_thousand_sep,
                precision: dokan.currency_format_num_decimals,
                format: dokan.currency_format,
            } );
        },

        unformatMoney( amount ) {
            return accounting.unformat( amount, dokan.mon_decimal_point );
        },

        /**
         * Run actions when variations is loaded
         *
         * @param {Object} event
         * @param {Int}    needsUpdate
         */
        variations_loaded( event, needsUpdate ) {
            needsUpdate = needsUpdate || false;

            const wrapper = $( '.dokan-attribute-variation-options' );

            if ( ! needsUpdate ) {
                // Show/hide downloadable, virtual and stock fields
                $(
                    'input.variable_is_downloadable, input.variable_is_virtual, input.variable_manage_stock',
                    wrapper
                ).trigger( 'change' );

                // Open sale schedule fields when have some sale price date
                $( '.dokan-product-variation-itmes', wrapper ).each(
                    function ( index, el ) {
                        const $el = $( el ),
                            date_from = $(
                                '.sale_price_dates_from',
                                $el
                            ).val(),
                            date_to = $( '.sale_price_dates_to', $el ).val();

                        if ( '' !== date_from || '' !== date_to ) {
                            $( 'a.sale_schedule', $el ).trigger( 'click' );
                        }
                    }
                );

                // Remove variation-needs-update classes
                $(
                    '.dokan-variations-container .variation-needs-update',
                    wrapper
                ).removeClass( 'variation-needs-update' );

                // Disable cancel and save buttons
                $(
                    'button.cancel-variation-changes, button.save-variation-changes',
                    wrapper
                ).attr( 'disabled', 'disabled' );
            }

            $( '.tips' ).tooltip();

            // disable saving button for variable product
            const dokan_disable_variable_saving_button = function ( $element ) {
                let vendorPrice = $element
                    .closest( '.variable_pricing' )
                    .find( 'span.vendor-price' )
                    .text();
                vendorPrice =
                    Dokan_Product_Variation_Actions.unformatMoney(
                        vendorPrice
                    );

                if ( vendorPrice < 0 ) {
                    $element
                        .closest( '.variable_pricing' )
                        .find( '.save-variation-changes' )
                        .attr( 'disabled', 'disabled' );
                    $element
                        .closest( '.variable_pricing' )
                        .find( '.dokan-product-less-price-alert' )
                        .removeClass( 'dokan-hide' );
                    $( 'input[type=submit]' ).attr( 'disabled', 'disabled' );
                } else {
                    $element
                        .closest( '.variable_pricing' )
                        .find( '.dokan-product-less-price-alert' )
                        .addClass( 'dokan-hide' );
                    $element
                        .closest( '.variable_pricing' )
                        .find( '.save-variation-changes' )
                        .removeAttr( 'disabled' );
                    $( 'input[type=submit]' ).removeAttr( 'disabled' );
                }
            };

            // variable product price error checking
            const dokan_show_variable_product_earning_suggestion = function (
                item
            ) {
                let sale_price = 0;
                let regular_price = 0;

                const product_id = $( '#dokan-edit-product-id' ).val();

                if (
                    $( item )
                        .attr( 'name' )
                        .indexOf( 'variable_sale_price' ) !== -1
                ) {
                    sale_price = $( item ).val();
                    regular_price = $(
                        `input.dokan-product-regular-price-variable[name="${ $(
                            item
                        )
                            .attr( 'name' )
                            .replace(
                                'variable_sale_price',
                                'variable_regular_price'
                            ) }"]`
                    ).val();
                } else {
                    regular_price = $( item ).val();
                    sale_price = $(
                        `input.dokan-product-sales-price-variable[name="${ $(
                            item
                        )
                            .attr( 'name' )
                            .replace(
                                'variable_regular_price',
                                'variable_sale_price'
                            ) }"]`
                    ).val();
                }

                const $element = $( item );
                const earning_suggestion = $element
                    .closest( '.variable_pricing' )
                    .find( 'span.vendor-price' );
                const category_ids = $( 'input[name="chosen_product_cat[]"]' )
                    .map( function () {
                        return $( this ).val();
                    } )
                    .get();
                const priceAmount = sale_price ? sale_price : regular_price;
                earning_suggestion.html( 'Calculating' );

                jQuery
                    .ajax( {
                        url: window.dokan.rest.root + `dokan/v1/commission`,
                        beforeSend( xhr ) {
                            xhr.setRequestHeader(
                                'X-WP-Nonce',
                                window.dokan.rest.nonce
                            );
                        },
                        type: 'GET',
                        data: {
                            product_id,
                            amount: priceAmount
                                ? Dokan_Product_Variation_Actions.unformatMoney(
                                      priceAmount
                                  )
                                : 0,
                            // vendor_id
                            category_ids,
                            context: 'seller',
                        },
                    } )
                    .done( ( response ) => {
                        if ( ! isNaN( response ) ) {
                            earning_suggestion.html(
                                Dokan_Product_Variation_Actions.formatMoney(
                                    response
                                )
                            );
                            dokan_disable_variable_saving_button( $element );
                        }

                        if ( typeof callback === 'function' ) {
                            callback();
                        }
                    } );

                dokan_disable_variable_saving_button( $element );
            };

            wp.hooks.addAction(
                'dokan_selected_multistep_category',
                'dokan-get-variable-product-earning-suggestion',
                function () {
                    const productType = $( 'select#product_type' ).val();
                    if (
                        productType === 'simple' ||
                        productType === 'external' ||
                        productType === 'grouped' ||
                        productType === 'subscription'
                    ) {
                        return;
                    }
                    $(
                        'input.dokan-subscription-product-variable, input.dokan-product-variable'
                    ).each( function () {
                        const item = $( this );
                        dokan_show_variable_product_earning_suggestion( item );
                    } );
                }
            );

            $(
                'input.dokan-product-regular-price-variable, input.dokan-product-sales-price-variable'
            ).on(
                'keyup',
                _.debounce( ( e ) => {
                    const item = $( e.currentTarget );
                    dokan_show_variable_product_earning_suggestion( item );
                }, 750 )
            );

            // Datepicker fields
            $( '.dokan-start-date' ).datepicker( {
                defaultDate: '',
                dateFormat: 'yy-mm-dd',
                numberOfMonths: 1,
                onSelect( selectedDate ) {
                    const date = new Date( selectedDate );
                    date.setDate( date.getDate() + 1 );
                    $( '.dokan-end-date' ).datepicker( 'option', {
                        minDate: date,
                    } );
                },
            } );

            $( '.dokan-end-date' ).datepicker( {
                defaultDate: '',
                dateFormat: 'yy-mm-dd',
                numberOfMonths: 1,
                onSelect( selectedDate ) {
                    const date = new Date( selectedDate );
                    date.setDate( date.getDate() - 1 );
                    $( 'dokan-start-date' ).datepicker( 'option', {
                        maxDate: date,
                    } );
                },
            } );

            // Allow sorting
            $( '.dokan-variations-container', wrapper ).sortable( {
                items: '.dokan-product-variation-itmes',
                cursor: 'move',
                axis: 'y',
                handle: '.sort',
                scrollSensitivity: 40,
                forcePlaceholderSize: true,
                helper: 'clone',
                opacity: 0.65,
                stop() {
                    Dokan_Product_Variation_Actions.variation_row_indexes();
                },
            } );
        },

        /**
         * Run actions when added a variation
         *
         * @param {Object} event
         * @param {Int}    qty
         */
        variation_added( event, qty ) {
            if ( 1 === qty ) {
                Dokan_Product_Variation_Actions.variations_loaded( null, true );
            }
        },

        /**
         * Lets the user manually input menu order to move items around pages
         * @param event
         */
        async set_menu_order( event ) {
            event.preventDefault();
            const $menu_order = $( this )
                .closest( '.dokan-product-variation-itmes' )
                .find( '.variation_menu_order' );
            const result = await dokan_sweetalert(
                dokan.i18n_enter_menu_order,
                {
                    action: 'prompt',
                    input: 'number',
                    inputValue: $menu_order.val(),
                }
            );
            const value = result.value;

            if ( value != null ) {
                // Set value, save changes and reload view
                $menu_order.val( parseInt( value, 10 ) ).trigger( 'change' );
                Dokan_Product_Variation_Ajax.save_variations();
            }
        },

        /**
         * Set menu order
         */
        variation_row_indexes() {
            const wrapper = $( '#dokan-variable-product-options' ).find(
                    '.dokan-variations-container'
                ),
                current_page = parseInt( wrapper.attr( 'data-page' ), 10 ),
                offset = parseInt(
                    ( current_page - 1 ) * dokan.variations_per_page,
                    10
                );

            $(
                '.dokan-variations-container .dokan-product-variation-itmes'
            ).each( function ( index, el ) {
                $( '.variation_menu_order', el )
                    .val(
                        parseInt(
                            $( el ).index(
                                '.dokan-variations-container .dokan-product-variation-itmes'
                            ),
                            10
                        ) +
                            1 +
                            offset
                    )
                    .trigger( 'change' );
            } );
        },
    };

    /**
     * Product variations metabox ajax methods
     */
    var Dokan_Product_Variation_Ajax = {
        /**
         * Initialize variations ajax methods
         */
        init() {
            this.load_variations();
            this.initial_load();

            $( '#dokan-variable-product-options' )
                .on(
                    'click',
                    'button.save-variation-changes',
                    this.save_variations
                )
                .on(
                    'click',
                    'button.cancel-variation-changes',
                    this.cancel_variations
                )
                .on( 'click', '.remove_variation', this.remove_variation );

            $( document.body )
                .on(
                    'change',
                    '#dokan-variable-product-options .dokan-variations-container :input',
                    this.input_changed
                )
                .on(
                    'change',
                    '.dokan-variations-defaults select',
                    this.defaults_changed
                );

            $( 'form.dokan-product-edit-form' ).on(
                'submit',
                this.save_on_submit
            );

            $( '#dokan-variable-product-options' ).on(
                'click',
                'a.do_variation_action',
                this.do_variation_action
            );
        },

        /**
         * Check if have some changes before leave the page
         *
         * @return {Bool}
         */
        async check_for_changes() {
            const need_update = $( '#dokan-variable-product-options' ).find(
                '.dokan-variations-container .variation-needs-update'
            );

            if ( 0 < need_update.length ) {
                const isEditVariation = await dokan_sweetalert(
                    dokan.i18n_edited_variations,
                    {
                        action: 'confirm',
                        icon: 'warning',
                    }
                );

                if (
                    'undefined' !== isEditVariation &&
                    isEditVariation.isConfirmed
                ) {
                    Dokan_Product_Variation_Ajax.save_changes();
                } else {
                    need_update.removeClass( 'variation-needs-update' );
                    return false;
                }
            }

            return true;
        },

        /**
         * Block edit screen
         */
        block() {
            $( '.dokan-product-variation-wrapper' ).block( {
                message: null,
                fadeIn: 100,
                fadeOut: 2000,
                overlayCSS: {
                    background: '#fff',
                    opacity: 0.6,
                },
            } );
        },

        /**
         * Unblock edit screen
         */
        unblock() {
            $( '.dokan-product-variation-wrapper' ).unblock();
        },

        /**
         * Initial load variations
         *
         * @return {Bool}
         */
        initial_load() {
            if (
                0 ===
                $( '#dokan-variable-product-options' ).find(
                    '.dokan-variations-container .dokan-product-variation-itmes'
                ).length
            ) {
                Dokan_Product_Variation_PageNav.go_to_page();
            }
        },

        /**
         * Load variations via Ajax
         *
         * @param {Int} page     (default: 1)
         * @param {Int} per_page (default: 10)
         */
        load_variations( page, per_page ) {
            page = page || 1;
            per_page = per_page || dokan.variations_per_page;

            const wrapper = $( '#dokan-variable-product-options' ).find(
                '.dokan-variations-container'
            );

            Dokan_Product_Variation_Ajax.block();

            $.ajax( {
                url: dokan.ajaxurl,
                data: {
                    action: 'dokan_load_variations',
                    security: dokan.load_variations_nonce,
                    product_id: $( '#dokan-edit-product-id' ).val(),
                    attributes: wrapper.data( 'attributes' ),
                    page,
                    per_page,
                },
                type: 'POST',
                success( response ) {
                    wrapper
                        .empty()
                        .append( response )
                        .attr( 'data-page', page );

                    $( '.dokan-product-variation-wrapper' ).trigger(
                        'dokan_variations_loaded'
                    );
                    // $( '.dokan-product-variation-wrapper' ).trigger( 'dokan_variations_toggle_init' );

                    Dokan_Product_Variation_Ajax.unblock();
                },
            } );
        },

        /**
         * Ger variations fields and convert to object
         *
         * @param {Object} fields
         *
         * @return {Object}
         */
        get_variations_fields( fields ) {
            const data = $( ':input', fields ).serializeJSON();

            $( '.dokan-variations-defaults select' ).each(
                function ( index, element ) {
                    const select = $( element );
                    data[ select.attr( 'name' ) ] = select.val();
                }
            );

            return data;
        },

        /**
         * Save variations changes
         *
         * @param {Function} callback Called once saving is complete
         */
        save_changes( callback ) {
            let wrapper = $( '#dokan-variable-product-options' ).find(
                    '.dokan-variations-container'
                ),
                need_update = $( '.variation-needs-update', wrapper ),
                data = {};

            // Save only with products need update.
            if ( 0 < need_update.length ) {
                Dokan_Product_Variation_Ajax.block();

                data =
                    Dokan_Product_Variation_Ajax.get_variations_fields(
                        need_update
                    );
                data.action = 'dokan_save_variations';
                data.security = dokan.save_variations_nonce;
                data.product_id = $( '#dokan-edit-product-id' ).val();
                data.product_type = $( '#product_type' ).val();

                $.ajax( {
                    url: dokan.ajaxurl,
                    data,
                    type: 'POST',
                    success( response ) {
                        // Allow change page, delete and add new variations
                        need_update.removeClass( 'variation-needs-update' );
                        $(
                            'button.cancel-variation-changes, button.save-variation-changes'
                        ).attr( 'disabled', 'disabled' );

                        $( '.dokan-product-variation-wrapper' ).trigger(
                            'dokan_variations_saved'
                        );

                        if ( typeof callback === 'function' ) {
                            callback( response );
                        }

                        Dokan_Product_Variation_Ajax.unblock();
                    },
                } );
            }
        },

        /**
         * Save variations
         *
         * @return {Bool}
         */
        save_variations() {
            $( '#dokan-variable-product-options' ).trigger(
                'dokan_variations_save_variations_button'
            );

            Dokan_Product_Variation_Ajax.save_changes( function ( error ) {
                const wrapper = $( '#dokan-variable-product-options' ).find(
                        '.dokan-variations-container'
                    ),
                    current = wrapper.attr( 'data-page' );

                $( '#dokan-variable-product-options' )
                    .find( '#dokan_errors' )
                    .remove();

                if ( error ) {
                    wrapper.before( error );
                }

                $( '.dokan-variations-defaults select' ).each( function () {
                    $( this ).attr( 'data-current', $( this ).val() );
                } );

                Dokan_Product_Variation_PageNav.go_to_page( current );
            } );

            return false;
        },

        /**
         * Save on post form submit
         * @param e
         */
        save_on_submit( e ) {
            const need_update = $( '#dokan-variable-product-options' ).find(
                '.dokan-variations-container .variation-needs-update'
            );

            if ( 0 < need_update.length ) {
                e.preventDefault();
                $( '#dokan-variable-product-options' ).trigger(
                    'dokan_variations_save_variations_on_submit'
                );
                Dokan_Product_Variation_Ajax.save_changes(
                    Dokan_Product_Variation_Ajax.save_on_submit_done
                );
            }
        },

        /**
         * After saved, continue with form submission
         */
        save_on_submit_done() {
            $( 'form.dokan-product-edit-form' ).submit();
        },

        /**
         * Discart changes.
         *
         * @return {Bool}
         */
        cancel_variations() {
            const current = parseInt(
                $( '#dokan-variable-product-options' )
                    .find( '.dokan-variations-container' )
                    .attr( 'data-page' ),
                10
            );

            $( '#dokan-variable-product-options' )
                .find( '.dokan-variations-container .variation-needs-update' )
                .removeClass( 'variation-needs-update' );
            $( '.dokan-variations-defaults select' ).each( function () {
                $( this ).val( $( this ).attr( 'data-current' ) );
            } );

            Dokan_Product_Variation_PageNav.go_to_page( current );

            return false;
        },

        /**
         * Add variation
         *
         * @return {Bool}
         */
        add_variation() {
            Dokan_Product_Variation_Ajax.block();

            const data = {
                action: 'dokan_add_variation',
                post_id: $( '#dokan-edit-product-id' ).val(),
                loop: $( '.dokan-product-variation-itmes' ).length,
                security: dokan.add_variation_nonce,
            };

            $.post( dokan.ajaxurl, data, function ( response ) {
                const variation = $( response );
                variation.addClass( 'variation-needs-update' );

                $( '#dokan-variable-product-options' )
                    .find( '.dokan-variations-container' )
                    .prepend( variation );
                $(
                    'button.cancel-variation-changes, button.save-variation-changes'
                ).removeAttr( 'disabled' );
                $( '.dokan-product-variation-wrapper' ).trigger(
                    'dokan_variations_added',
                    1
                );

                const product_type = $( '#product_type' ).val();
                const is_virtual = $( 'input#_virtual:checked' ).length;
                const is_downloadable = $(
                    'input#_downloadable:checked'
                ).length;

                $( 'select#product_type' ).trigger( 'change' );

                $( 'input.variable_is_virtual' ).trigger( 'change' );

                Dokan_Product_Variation_Ajax.unblock();
            } );

            return false;
        },

        /**
         * Remove variation
         *
         * @param  e
         * @return {Bool}
         */
        async remove_variation( e ) {
            e.preventDefault();

            Dokan_Product_Variation_Ajax.check_for_changes();

            const isRemoved = await dokan_sweetalert(
                dokan.i18n_remove_variation,
                {
                    action: 'confirm',
                    icon: 'warning',
                }
            );

            if ( 'undefined' !== isRemoved && isRemoved.isConfirmed ) {
                const variation = $( this ).attr( 'rel' ),
                    variation_ids = [],
                    data = {
                        action: 'dokan_remove_variation',
                    };

                Dokan_Product_Variation_Ajax.block();

                if ( 0 < variation ) {
                    variation_ids.push( variation );

                    data.variation_ids = variation_ids;
                    data.security = dokan.delete_variations_nonce;

                    $.post( dokan.ajaxurl, data, function () {
                        let wrapper = $(
                                '#dokan-variable-product-options'
                            ).find( '.dokan-variations-container' ),
                            current_page = parseInt(
                                wrapper.attr( 'data-page' ),
                                10
                            ),
                            total_pages = Math.ceil(
                                ( parseInt( wrapper.attr( 'data-total' ), 10 ) -
                                    1 ) /
                                    dokan.variations_per_page
                            ),
                            page = 1;

                        $( '.dokan-product-variation-wrapper' ).trigger(
                            'dokan_variations_removed'
                        );

                        if (
                            current_page === total_pages ||
                            current_page <= total_pages
                        ) {
                            page = current_page;
                        } else if (
                            current_page > total_pages &&
                            0 !== total_pages
                        ) {
                            page = total_pages;
                        }

                        Dokan_Product_Variation_PageNav.go_to_page( page, -1 );
                    } );
                } else {
                    Dokan_Product_Variation_Ajax.unblock();
                }
            }

            return false;
        },

        /**
         * Link all variations (or at least try :p)
         *
         * @return {Bool}
         */
        async link_all_variations() {
            Dokan_Product_Variation_Ajax.check_for_changes();

            const isAllVariation = await dokan_sweetalert(
                dokan.i18n_link_all_variations,
                {
                    action: 'confirm',
                    icon: 'warning',
                }
            );

            if (
                'undefined' !== isAllVariation &&
                isAllVariation.isConfirmed
            ) {
                Dokan_Product_Variation_Ajax.block();

                const data = {
                    action: 'dokan_link_all_variations',
                    post_id: $( '#dokan-edit-product-id' ).val(),
                    security: dokan.link_variation_nonce,
                };

                $.post( dokan.ajaxurl, data, function ( response ) {
                    const count = parseInt( response, 10 );

                    if ( 1 === count ) {
                        dokan_sweetalert(
                            count + ' ' + dokan.i18n_variation_added,
                            { icon: 'info' }
                        );
                    } else if ( 0 === count || count > 1 ) {
                        dokan_sweetalert(
                            count + ' ' + dokan.i18n_variation_added,
                            { icon: 'info' }
                        );
                    } else {
                        dokan_sweetalert( dokan.i18n_no_variations_added, {
                            icon: 'info',
                        } );
                    }

                    if ( count > 0 ) {
                        Dokan_Product_Variation_PageNav.go_to_page( 1, count );
                        $( '.dokan-product-variation-wrapper' ).trigger(
                            'dokan_variations_added',
                            count
                        );
                    } else {
                        Dokan_Product_Variation_Ajax.unblock();
                    }
                } );
            }

            return false;
        },

        /**
         * Add new class when have changes in some input
         */
        input_changed() {
            $( this )
                .closest( '.dokan-product-variation-itmes' )
                .addClass( 'variation-needs-update' );

            $(
                'button.cancel-variation-changes, button.save-variation-changes'
            ).removeAttr( 'disabled' );

            $( '.dokan-product-variation-wrapper' ).trigger(
                'dokan_variations_input_changed'
            );
        },

        /**
         * Added new .variation-needs-update class when defaults is changed
         */
        defaults_changed() {
            $( this )
                .closest( '#dokan-variable-product-options' )
                .find( '.dokan-product-variation-itmes:first' )
                .addClass( 'variation-needs-update' );

            $(
                'button.cancel-variation-changes, button.save-variation-changes'
            ).removeAttr( 'disabled' );

            $( '#dokan-variable-product-options' ).trigger(
                'dokan_variations_defaults_changed'
            );
        },

        /**
         * Actions
         */
        async do_variation_action() {
            let do_variation_action = $( 'select.variation-actions' ).val(),
                data = {},
                changes = 0,
                value;
            const variable_product = $( '.variable_product_wise_activation' );

            switch ( do_variation_action ) {
                case 'add_variation':
                    Dokan_Product_Variation_Ajax.add_variation();
                    return;
                case 'link_all_variations':
                    Dokan_Product_Variation_Ajax.link_all_variations();
                    return;
                case 'delete_all':
                    const isDelAll = await dokan_sweetalert(
                        dokan.i18n_delete_all_variations,
                        {
                            action: 'confirm',
                            icon: 'warning',
                        }
                    );

                    if ( 'undefined' !== isDelAll && isDelAll.isConfirmed ) {
                        const isConfirm = await dokan_sweetalert(
                            dokan.i18n_last_warning,
                            {
                                action: 'confirm',
                                icon: 'warning',
                            }
                        );

                        if (
                            'undefined' !== isConfirm &&
                            isConfirm.isConfirmed
                        ) {
                            data.allowed = true;
                            changes =
                                parseInt(
                                    $( '#dokan-variable-product-options' )
                                        .find( '.dokan-variations-container' )
                                        .attr( 'data-total' ),
                                    10
                                ) * -1;
                        }
                    }
                    break;
                case 'variable_regular_price_increase':
                case 'variable_regular_price_decrease':
                case 'variable_sale_price_increase':
                case 'variable_sale_price_decrease':
                    const result = await dokan_sweetalert(
                        dokan.i18n_enter_a_value_fixed_or_percent,
                        {
                            action: 'prompt',
                            input: 'text',
                        }
                    );
                    value = result.value;

                    if ( value != null ) {
                        if ( value.indexOf( '%' ) >= 0 ) {
                            data.value =
                                accounting.unformat(
                                    value.replace( /\%/, '' ),
                                    dokan.mon_decimal_point
                                ) + '%';
                        } else {
                            data.value = accounting.unformat(
                                value,
                                dokan.mon_decimal_point
                            );
                        }
                    }
                    break;
                case 'variable_regular_price':
                case 'variable_sale_price':
                case 'variable_stock':
                case 'variable_weight':
                case 'variable_length':
                case 'variable_width':
                case 'variable_height':
                case 'variable_download_limit':
                case 'variable_download_expiry':
                    const resultOfValues = await dokan_sweetalert(
                        dokan.i18n_enter_a_value,
                        {
                            action: 'prompt',
                            input: 'text',
                        }
                    );
                    value = resultOfValues.value;

                    if ( value != null ) {
                        data.value = value;
                    }
                    break;
                case 'variable_sale_schedule':
                    let scheduleResult = await dokan_sweetalert(
                        dokan.i18n_scheduled_sale_start,
                        {
                            action: 'prompt',
                            input: 'text',
                        }
                    );
                    data.date_from = scheduleResult.value;

                    scheduleResult = await dokan_sweetalert(
                        dokan.i18n_scheduled_sale_end,
                        {
                            action: 'prompt',
                            input: 'text',
                        }
                    );
                    data.date_to = scheduleResult.value;

                    if ( null === data.date_from ) {
                        data.date_from = false;
                    }

                    if ( null === data.date_to ) {
                        data.date_to = false;
                    }
                    break;

                // This is for min max module
                case 'variable_min_quantity':
                case 'variable_max_quantity':
                case 'variable_min_amount':
                case 'variable_max_amount':
                    const quantityAmountResult = await dokan_sweetalert(
                        dokan.i18n_enter_a_value,
                        {
                            action: 'prompt',
                            input: 'text',
                        }
                    );
                    value = quantityAmountResult.value;
                    if ( value == null || value === '' || value < 1 ) {
                        variable_product.prop( 'checked', false );
                        dokan_sweetalert(
                            dokan.dokan_i18n_negative_value_not_approved,
                            { icon: 'error' }
                        );
                        return false; // To avoid ajax call, return false.
                    }

                    $( '.' + do_variation_action ).val( value );
                    variable_product.prop( 'checked', true );
                    dokan_sweetalert( dokan.dokan_i18n_value_set_successfully, {
                        icon: 'success',
                    } );

                    return false; // To avoid ajax call, return false.
                // This is for min max module end.
                case 'min_max_deactivate_for_all':
                    variable_product.prop( 'checked', false );
                    dokan_sweetalert(
                        dokan.dokan_i18n_deactivated_successfully,
                        { icon: 'success' }
                    );
                    return false; // To avoid ajax call, return false.
                default:
                    $( 'select.variation-actions' ).trigger(
                        do_variation_action
                    );
                    data = $( 'select.variation-actions' ).triggerHandler(
                        do_variation_action + '_ajax_data',
                        data
                    );
                    break;
            }

            if ( 'delete_all' === do_variation_action && data.allowed ) {
                $( '#dokan-variable-product-options' )
                    .find( '.variation-needs-update' )
                    .removeClass( 'variation-needs-update' );
            } else {
                Dokan_Product_Variation_Ajax.check_for_changes();
            }

            Dokan_Product_Variation_Ajax.block();

            $.ajax( {
                url: dokan.ajaxurl,
                data: {
                    action: 'dokan_bulk_edit_variations',
                    security: dokan.bulk_edit_variations_nonce,
                    product_id: $( '#dokan-edit-product-id' ).val(),
                    product_type: $( '#product_type' ).val(),
                    bulk_action: do_variation_action,
                    data,
                },
                type: 'POST',
                success() {
                    Dokan_Product_Variation_PageNav.go_to_page( 1, changes );
                },
            } );
        },
    };

    /**
     * Product variations pagenav
     */
    var Dokan_Product_Variation_PageNav = {
        /**
         * Initialize products variations meta box
         */
        init() {
            $( document.body )
                .on( 'dokan_variations_added', this.update_single_quantity )
                .on(
                    'change',
                    '.dokan-variations-pagenav .page-selector',
                    this.page_selector
                )
                .on(
                    'click',
                    '.dokan-variations-pagenav .first-page',
                    this.first_page
                )
                .on(
                    'click',
                    '.dokan-variations-pagenav .prev-page',
                    this.prev_page
                )
                .on(
                    'click',
                    '.dokan-variations-pagenav .next-page',
                    this.next_page
                )
                .on(
                    'click',
                    '.dokan-variations-pagenav .last-page',
                    this.last_page
                );
        },

        /**
         * Set variations count
         *
         * @param {Int} qty
         *
         * @return {Int}
         */
        update_variations_count( qty ) {
            const wrapper = $( '#dokan-variable-product-options' ).find(
                    '.dokan-variations-container'
                ),
                total = parseInt( wrapper.attr( 'data-total' ), 10 ) + qty,
                displaying_num = $(
                    '.dokan-variations-pagenav .displaying-num'
                );

            // Set the new total of variations
            wrapper.attr( 'data-total', total );

            if ( 1 === total ) {
                displaying_num.text(
                    dokan.i18n_variation_count_single.replace( '%qty%', total )
                );
            } else {
                displaying_num.text(
                    dokan.i18n_variation_count_plural.replace( '%qty%', total )
                );
            }

            return total;
        },

        /**
         * Update variations quantity when add a new variation
         *
         * @param {Object} event
         * @param {Int}    qty
         */
        update_single_quantity( event, qty ) {
            if ( 1 === qty ) {
                const page_nav = $( '.dokan-variations-pagenav' );

                Dokan_Product_Variation_PageNav.update_variations_count( qty );

                if ( page_nav.is( ':hidden' ) ) {
                    $( 'option, optgroup', 'select.variation-actions' ).show();
                    $( 'select.variation-actions' ).val( 'add_variation' );
                    $( '#dokan-variable-product-options' )
                        .find( '.dokan-variation-action-toolbar' )
                        .show();
                    page_nav.show();
                    $( '.pagination-links', page_nav ).hide();
                }
            }
        },

        /**
         * Set the pagenav fields
         *
         * @param {Int} qty
         */
        set_paginav( qty ) {
            let wrapper = $( '#dokan-variable-product-options' ).find(
                    '.dokan-variations-container'
                ),
                new_qty =
                    Dokan_Product_Variation_PageNav.update_variations_count(
                        qty
                    ),
                toolbar = $( '#dokan-variable-product-options' ).find(
                    '.dokan-variation-action-toolbar'
                ),
                variation_action = $( 'select.variation-actions' ),
                page_nav = $( '.dokan-variations-pagenav' ),
                displaying_links = $( '.pagination-links', page_nav ),
                total_pages = Math.ceil( new_qty / dokan.variations_per_page ),
                options = '';

            // Set the new total of pages
            wrapper.attr( 'data-total_pages', total_pages );

            $( '.total-pages', page_nav ).text( total_pages );

            // Set the new pagenav options
            for ( let i = 1; i <= total_pages; i++ ) {
                options += '<option value="' + i + '">' + i + '</option>';
            }

            $( '.page-selector', page_nav ).empty().html( options );

            // Show/hide pagenav
            if ( 0 === new_qty ) {
                toolbar.not( '.toolbar-top, .toolbar-buttons' ).hide();
                page_nav.hide();
                $( 'option, optgroup', variation_action ).hide();
                $( 'select.variation-actions' ).val( 'add_variation' );
                $( 'option[data-global="true"]', variation_action ).show();
            } else {
                toolbar.show();
                page_nav.show();
                $( 'option, optgroup', variation_action ).show();
                $( 'select.variation-actions' ).val( 'add_variation' );

                // Show/hide links
                if ( 1 === total_pages ) {
                    displaying_links.hide();
                } else {
                    displaying_links.show();
                }
            }
        },

        /**
         * Check button if enabled and if don't have changes
         *
         * @param  current
         * @return {Bool}
         */
        check_is_enabled( current ) {
            return ! $( current ).hasClass( 'disabled' );
        },

        /**
         * Change "disabled" class on pagenav
         * @param selected
         * @param total
         */
        change_classes( selected, total ) {
            const first_page = $( '.dokan-variations-pagenav .first-page' ),
                prev_page = $( '.dokan-variations-pagenav .prev-page' ),
                next_page = $( '.dokan-variations-pagenav .next-page' ),
                last_page = $( '.dokan-variations-pagenav .last-page' );

            if ( 1 === selected ) {
                first_page.addClass( 'disabled' );
                prev_page.addClass( 'disabled' );
            } else {
                first_page.removeClass( 'disabled' );
                prev_page.removeClass( 'disabled' );
            }

            if ( total === selected ) {
                next_page.addClass( 'disabled' );
                last_page.addClass( 'disabled' );
            } else {
                next_page.removeClass( 'disabled' );
                last_page.removeClass( 'disabled' );
            }
        },

        /**
         * Set page
         * @param page
         */
        set_page( page ) {
            $( '.dokan-variations-pagenav .page-selector' )
                .val( page )
                .first()
                .trigger( 'change' );
        },

        /**
         * Navigate on variations pages
         *
         * @param {Int} page
         * @param {Int} qty
         */
        go_to_page( page, qty ) {
            page = page || 1;
            qty = qty || 0;

            Dokan_Product_Variation_PageNav.set_paginav( qty );
            Dokan_Product_Variation_PageNav.set_page( page );
        },

        /**
         * Paginav pagination selector
         */
        page_selector() {
            const selected = parseInt( $( this ).val(), 10 ),
                wrapper = $( '#dokan-variable-product-options' ).find(
                    '.dokan-variations-container'
                );

            $( '.dokan-variations-pagenav .page-selector' ).val( selected );

            Dokan_Product_Variation_Ajax.check_for_changes();
            Dokan_Product_Variation_PageNav.change_classes(
                selected,
                parseInt( wrapper.attr( 'data-total_pages' ), 10 )
            );
            Dokan_Product_Variation_Ajax.load_variations( selected );
        },

        /**
         * Go to first page
         *
         * @return {Bool}
         */
        first_page() {
            if ( Dokan_Product_Variation_PageNav.check_is_enabled( this ) ) {
                Dokan_Product_Variation_PageNav.set_page( 1 );
            }

            return false;
        },

        /**
         * Go to previous page
         *
         * @return {Bool}
         */
        prev_page() {
            if ( Dokan_Product_Variation_PageNav.check_is_enabled( this ) ) {
                const wrapper = $( '#dokan-variable-product-options' ).find(
                        '.dokan-variations-container'
                    ),
                    prev_page = parseInt( wrapper.attr( 'data-page' ), 10 ) - 1,
                    new_page = 0 < prev_page ? prev_page : 1;

                Dokan_Product_Variation_PageNav.set_page( new_page );
            }

            return false;
        },

        /**
         * Go to next page
         *
         * @return {Bool}
         */
        next_page() {
            if ( Dokan_Product_Variation_PageNav.check_is_enabled( this ) ) {
                const wrapper = $( '#dokan-variable-product-options' ).find(
                        '.dokan-variations-container'
                    ),
                    total_pages = parseInt(
                        wrapper.attr( 'data-total_pages' ),
                        10
                    ),
                    next_page = parseInt( wrapper.attr( 'data-page' ), 10 ) + 1,
                    new_page =
                        total_pages >= next_page ? next_page : total_pages;

                Dokan_Product_Variation_PageNav.set_page( new_page );
            }

            return false;
        },

        /**
         * Go to last page
         *
         * @return {Bool}
         */
        last_page() {
            if ( Dokan_Product_Variation_PageNav.check_is_enabled( this ) ) {
                const last_page = $( '#dokan-variable-product-options' )
                    .find( '.dokan-variations-container' )
                    .attr( 'data-total_pages' );

                Dokan_Product_Variation_PageNav.set_page( last_page );
            }

            return false;
        },
    };

    /**
     * Product variation image and sale dates
     */
    var Dokan_Product_Variation_Fields = {
        /**
         * Initialize the image and sale date fields of the variation rows
         */
        init() {
            $( '.dokan-attribute-variation-options' )
                .on( 'click', '.upload_image_button', this.set_image )
                .on(
                    'click',
                    '.sale_price_dates_from, .sale_price_dates_to',
                    this.pick_sale_date
                );
        },

        /**
         * Mark a variation as changed
         *
         * @param {Object} $element An element of the variation row
         */
        variation_changed( $element ) {
            $element
                .closest( '.dokan-product-variation-itmes' )
                .addClass( 'variation-needs-update' );
            $(
                'button.cancel-variation-changes, button.save-variation-changes'
            ).removeAttr( 'disabled' );
            $( '.dokan-product-variation-wrapper' ).trigger(
                'dokan_variations_input_changed'
            );
        },

        /**
         * Set or remove the image of a variation
         *
         * @param {Object} event
         */
        set_image( event ) {
            // A Dokan Pro that still binds this button on the body must not open a second media frame.
            event.preventDefault();
            event.stopPropagation();

            const $button = $( this ),
                $wrapper = $button.closest( '.upload_image' ),
                variation_id = $button.attr( 'rel' );

            if ( $button.is( '.dokan-img-remove' ) ) {
                $wrapper.find( '.upload_image_id' ).val( '' );
                $wrapper
                    .find( 'img' )
                    .attr( 'src', dokan.dokan_placeholder_img_src );
                $button.removeClass( 'dokan-img-remove' );
                Dokan_Product_Variation_Fields.variation_changed( $button );

                return;
            }

            wp.media.model.settings.post.id = variation_id;
            wp.media.model.settings.type = 'dokan';

            const frame = ( wp.media.frames.variable_image = wp.media( {
                title: dokan.i18n_choose_image,
                button: {
                    text: dokan.i18n_set_image,
                },
            } ) );

            frame.on( 'select', function () {
                const attachment = frame
                    .state()
                    .get( 'selection' )
                    .first()
                    .toJSON();

                $wrapper.find( '.upload_image_id' ).val( attachment.id );
                $wrapper.find( 'img' ).attr( 'src', attachment.url );
                $button.addClass( 'dokan-img-remove' );
                Dokan_Product_Variation_Fields.variation_changed( $button );
            } );

            frame.open();
        },

        /**
         * Open the date picker of a sale date, limited by the other date of the same variation
         */
        pick_sale_date() {
            const $input = $( this );

            if ( $input.hasClass( 'hasDatepicker' ) ) {
                return;
            }

            const is_from = $input.hasClass( 'sale_price_dates_from' ),
                $other = $input
                    .closest( '.sale_price_dates_fields' )
                    .find(
                        is_from
                            ? '.sale_price_dates_to'
                            : '.sale_price_dates_from'
                    ),
                limit = is_from ? 'minDate' : 'maxDate',
                options = {
                    defaultDate: '',
                    dateFormat: 'yy-mm-dd',
                    numberOfMonths: 1,
                };

            $input.datepicker(
                $.extend( {}, options, {
                    onSelect( selected_date ) {
                        const date = new Date( selected_date );

                        date.setDate( date.getDate() + 1 );

                        if ( ! $other.hasClass( 'hasDatepicker' ) ) {
                            $other.datepicker( options );
                        }

                        $other.datepicker( 'option', limit, date );
                        $input.trigger( 'change' );
                    },
                } )
            );

            $input.datepicker( 'show' );
        },
    };

    // On DOM ready
    $( function () {
        if ( $( '#dokan-variable-product-options' ).length ) {
            Dokan_Product_Variation_Actions.init();
            Dokan_Product_Variation_Ajax.init();
            Dokan_Product_Variation_PageNav.init();
            Dokan_Product_Variation_Fields.init();
        }
    } );
} );

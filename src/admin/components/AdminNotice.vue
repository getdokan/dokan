<template>
    <div class="notice dokan-admin-notices-wrap" v-show="notices && notices.length">
        <div class="dokan-admin-notices" v-if="notices && notices.length">
            <transition-group name="fade" tag="div" class="dokan-notice-slides leading-[1.5em] box-content">
                <template v-for="(notice, index) in notices">
                    <div class="dokan-admin-notice" :key="index" v-show="(index + 1) === current_notice" :class="`dokan-${notice.type}`" @mouseenter="stopAutoSlide" @mouseleave="startAutoSlide">
                        <div class="notice-content">
                            <div class="logo-wrap">
                                <img src="../../../assets/src/images/dokan-notice-logo.svg" alt="Dokan Logo" class="dokan-logo" v-if="!notice.hide_logo">
                            </div>
                            <div class="dokan-message">
                                <h3 v-if="notice.title" class="dokan-message-title">{{ notice.title }}</h3>
                                <div v-if="notice.description" v-html="notice.description" class="dokan-message-content"></div>
                                <template v-if="notice.actions && notice.actions.length">
                                    <div class="dokan-notice-actions">
                                        <template v-for="action in notice.actions">
                                            <a v-if="action.action && !action.ajax_data" class="dokan-btn" :class="[`dokan-btn-${action.type}`, action.class]" :target="action.target ? action.target : '_self'" :href="action.action">{{ action.text }}</a>
                                            <button :disabled="loading" v-else class="dokan-btn" :class="[`dokan-btn-${action.type}`, action.class]" @click="handleAction(action, index)">{{ loading ? button_text : action.text }}</button>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
            </transition-group>
            <div class="slide-notice" v-show="notices.length > 1">
                <span class="prev" :class="{ active: current_notice > 1 }" @click="prevNotice()">
                    <svg width="8" height="13" viewBox="0 0 8 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M0.791129 6.10203L6.4798 0.415254C6.72942 0.166269 7.13383 0.166269 7.38408 0.415254C7.63369 0.664239 7.63369 1.06866 7.38408 1.31764L2.14663 6.5532L7.38345 11.7888C7.63306 12.0377 7.63306 12.4422 7.38345 12.6918C7.13383 12.9408 6.72879 12.9408 6.47917 12.6918L0.790498 7.005C0.544665 6.75859 0.544666 6.34781 0.791129 6.10203Z" fill="#DADFE4"/>
                    </svg>
                </span>
                <span class="notice-count"><span class="current-notice" :class="{ active: current_notice > 1 }">{{ current_notice }}</span> of <span class="total-notice" :class="{ active: current_notice < notices.length }">{{ notices.length }}</span></span>
                <span class="next" :class="{ active: current_notice < notices.length }" @click="nextNotice()">
                    <svg width="8" height="13" viewBox="0 0 8 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M7.43934 6.10203L1.75067 0.415254C1.50105 0.166269 1.09664 0.166269 0.846391 0.415254C0.596776 0.664239 0.596776 1.06866 0.846391 1.31764L6.08384 6.5532L0.847021 11.7888C0.597406 12.0377 0.597406 12.4422 0.847021 12.6918C1.09664 12.9408 1.50168 12.9408 1.7513 12.6918L7.43997 7.005C7.6858 6.75859 7.6858 6.34781 7.43934 6.10203Z" fill="#DADFE4"/>
                    </svg>
                </span>
            </div>
        </div>
    </div>
</template>

<script>
import $ from 'jquery';
import Mixin from '../../utils/Mixin';

export default {
    name: "AdminNotice",
    mixins: [ Mixin ],

    props: {
        endpoint: {
            type: String,
            default: 'admin'
        },
        interval: {
            type: Number,
            default: 5000
        },
        scope: {
            type: String,
            default: ''
        }
    },

    data() {
        return {
            timer: null,
            notices: [],
            loading: false,
            button_text: '',
            current_notice: 1,
            task_completed: false,
            refresh_timer: null
        }
    },

    computed: {
        // A notice can ask for the notices to be fetched again, e.g. while the data update runs.
        refreshInterval() {
            const notice = this.notices.find( ( item ) => item.refresh_interval );

            return notice ? notice.refresh_interval : 0;
        }
    },

    watch: {
        refreshInterval( seconds ) {
            clearInterval( this.refresh_timer );

            this.$nextTick( () => {
                // The React dashboard keeps a hidden copy of these notices, which must not poll or toast.
                if ( seconds && this.$el.offsetParent ) {
                    this.refresh_timer = setInterval( () => this.fetch(), seconds * 1000 );
                }
            } );
        }
    },

    created() {
        this.fetch();
    },

    methods: {
        fetch() {
            const notice_scope = this.scope ? `?scope=${this.scope}` : '';
            $.ajax( {
                url: `${dokan_promo.rest.root}${dokan_promo.rest.version}/admin/notices/${this.endpoint}${notice_scope}`,
                method: 'get',
                beforeSend: function ( xhr ) {
                    xhr.setRequestHeader( 'X-WP-Nonce', dokan_promo.rest.nonce );
                },
            } ).done( response => {
                // Add close action to notices with show_close_button
                const notices = response
                    .filter( notice => notice.description || notice.title )
                    .map( notice => {
                        if ( notice.show_close_button ) {
                            const closeAction = {
                                type: 'secondary',
                                class: 'dokan-notice-close',
                                text: this.__( 'Dismiss', 'dokan-lite' ),
                                loading_text: this.__( 'Dismissing...', 'dokan-lite' ),
                                completed_text: this.__( 'Dismissed', 'dokan-lite' ),
                                ...( notice.close_url ? { action: notice.close_url } : {} ),
                                ...( notice.ajax_data ? { ajax_data: notice.ajax_data } : {} )
                            };
                            return {
                                ...notice,
                                actions: [ ...( notice.actions || [] ), closeAction ]
                            };
                        }
                        return notice;
                    } );

                clearInterval( this.timer );
                this.notices = notices;
                this.current_notice = Math.min( this.current_notice, notices.length ) || 1;
                this.startAutoSlide();
                this.$nextTick( () => this.showToasts( notices ) );
            } );
        },

        // Toast each notice this browser has not toasted yet, e.g. the data update started or completed.
        showToasts( notices ) {
            const dokanUI = window.dokan && window.dokan.dokanUI;

            // The React dashboard keeps a hidden copy of these notices, which must not toast.
            if ( ! dokanUI || ! this.$el.offsetParent ) {
                return;
            }

            this.getNewToasts( notices ).forEach( ( notice ) => {
                this.mountToaster( dokanUI );
                // dokan-ui's useToast is a plain function, so it can be called outside React.
                dokanUI.useToast()( {
                    type: 'success' === notice.type ? 'success' : 'info',
                    title: notice.toast,
                } );
            } );
        },

        // Remember the toasts on screen, so each one shows once on whichever admin page is open.
        getNewToasts( notices ) {
            const key = `dokan_notice_toasts_${ this.endpoint }_${ this.scope }`;
            const toasts = notices.filter( ( notice ) => notice.toast );

            try {
                const shown = JSON.parse( localStorage.getItem( key ) || '[]' );

                localStorage.setItem( key, JSON.stringify( toasts.map( ( notice ) => notice.toast ) ) );

                return toasts.filter( ( notice ) => ! shown.includes( notice.toast ) );
            } catch ( e ) {
                return [];
            }
        },

        // Mount the dokan-ui toaster the React pages use, once per page.
        mountToaster( dokanUI ) {
            if ( document.getElementById( 'dokan-notice-toaster' ) ) {
                return;
            }

            const container = document.createElement( 'div' );

            container.id = 'dokan-notice-toaster';
            container.className = 'dokan-layout';
            document.body.appendChild( container );
            wp.element.createRoot( container ).render( wp.element.createElement( dokanUI.DokanToaster ) );
        },

        slideNotice( n ) {
            this.current_notice += n;
            let len = this.notices.length;
            if ( this.current_notice < 1 ) {
                this.current_notice = len;
            }
            if ( this.current_notice > len ) {
                this.current_notice = 1;
            }
        },

        nextNotice() {
            this.stopAutoSlide();
            this.slideNotice( 1 );
        },

        prevNotice() {
            this.stopAutoSlide();
            this.slideNotice( -1 );
        },

        startAutoSlide() {
            if ( ! this.loading && this.notices.length > 1 ) {
                this.timer = setInterval(() => {
                    this.slideNotice(1);
                }, this.interval);
            }
        },

        stopAutoSlide() {
            if ( ! this.loading && this.notices.length > 1 ) {
                clearInterval( this.timer );
                this.timer = null;
            }
        },

        handleAction( action, index ) {
            if ( action.confirm_message ) {
                Swal.fire( {
                    title: this.__( 'Are you sure?', 'dokan-lite' ),
                    icon: 'warning',
                    html: action.confirm_message,
                    showCancelButton: true,
                    confirmButtonText: action.text,
                    cancelButtonText: this.__( 'Cancel', 'dokan-lite' ),
                } ).then( ( response ) => {
                    if ( response.value ) {
                        this.handleRequest( action, index );
                    }
                } );
            } else {
                this.handleRequest( action, index );
            }
        },

        handleRequest( action, index ) {
            this.loading = true;
            this.button_text = action.loading_text ? action.loading_text : this.__( 'Loading...', 'dokan-lite' );

            // Handle AJAX request if ajax_data exists
            const ajaxPromise = action.ajax_data
                ? $.ajax({
                    url: dokan_promo.ajaxurl,
                    method: 'post',
                    dataType: 'json',
                    data: action.ajax_data,
                })
                : Promise.resolve();

            ajaxPromise
                .always(() => {
                    this.loading = false;
                })
                .then(() => {
                    this.button_text = action.completed_text ? action.completed_text : action.text;
                    this.task_completed = true;

                    // Fetch the notices again instead of reloading the page.
                    if ( action.refresh ) {
                        this.fetch();
                        return;
                    }

                    // Remove notice and slide to next
                    this.notices.splice(index, 1);
                    this.slideNotice(1);

                    // Redirect to close_url if provided
                    if (action.action) {
                        window.location.href = action.action;
                    }

                    if ( action.reload ) {
                        window.location.reload();
                    }
                });
        }
    }
}
</script>
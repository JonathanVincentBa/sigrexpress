/**
 * SweetAlert2 Laravel Integration - Custom JavaScript
 *
 * Provides helper utilities and framework integration listeners
 * (Livewire v4, plain browser events) for server-triggered alerts.
 */

(function (global) {
    if (typeof global.SweetAlertLaravel !== 'undefined') {
        return;
    }

    const SweetAlertLaravel = {
        close: function() {
            if (typeof global.Swal !== 'undefined') {
                global.Swal.close();
            }
        },
        confirm: function() {
            if (typeof global.Swal !== 'undefined' && global.Swal.isVisible()) {
                global.Swal.clickConfirm();
            }
        },
        cancel: function() {
            if (typeof global.Swal !== 'undefined' && global.Swal.isVisible()) {
                global.Swal.clickCancel();
            }
        },
        deny: function() {
            if (typeof global.Swal !== 'undefined' && global.Swal.isVisible()) {
                global.Swal.clickDeny();
            }
        },
        isVisible: function() {
            return typeof global.Swal !== 'undefined' && global.Swal.isVisible();
        },
        fire: function(config) {
            if (typeof global.Swal !== 'undefined') {
                return global.Swal.fire(config);
            }

            return Promise.resolve();
        }
    };

    global.SweetAlertLaravel = SweetAlertLaravel;
})(window);

/*
 * The Livewire and browser-event bridges used to live here, but this file is
 * only on the page once its assets have been published *and* the directive has
 * decided to load them — which it does not do on a page with no pending alert.
 * A Livewire alert has no pending alert by definition, so the listeners were
 * never registered and the alert never appeared.
 *
 * They are emitted inline by the @sweetAlert directive instead, which also
 * loads SweetAlert2 on demand when an event arrives. Keeping a second copy here
 * would fire every Livewire alert twice.
 */

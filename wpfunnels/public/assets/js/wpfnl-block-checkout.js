/**
 * Keep the WooCommerce Checkout block in step with WPFunnels order bumps.
 *
 * Order bumps change the cart over admin-ajax and then ask the classic
 * checkout to refresh (`update_checkout`). The Checkout block keeps its own
 * copy of the cart in the `wc/store/cart` data store, so on a block checkout
 * step that refresh is turned into a cart reload for the block.
 *
 * @since 3.13.12
 */
(function ($, wp) {
    'use strict'

    var STORE = 'wc/store/cart'

    /**
     * Reload the Checkout block's cart.
     *
     * @return {boolean} Whether the block's cart store was there to reload.
     */
    function refreshBlockCart() {
        if (!wp || !wp.data || !wp.data.dispatch) {
            return false
        }

        var store = wp.data.dispatch(STORE)
        if (!store) {
            return false
        }

        if (typeof store.invalidateResolutionForStore === 'function') {
            store.invalidateResolutionForStore()
            return true
        }

        return false
    }

    $(document.body).on('update_checkout', function () {
        if (!$('.wpfnl-block-checkout').length) {
            return
        }

        // Nothing to reload (the block has not loaded): fall back to a page
        // reload so the shopper never pays for a cart they cannot see.
        if (!refreshBlockCart()) {
            window.location.reload()
        }
    })

    window.wpfnlBlockCheckout = { refreshBlockCart: refreshBlockCart }
})(window.jQuery, window.wp)

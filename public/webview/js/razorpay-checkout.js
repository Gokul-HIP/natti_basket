/**
 * Razorpay Checkout bridge for the /w webview checkout.
 *
 * The server creates the Razorpay order and owns every amount; this file only opens the modal for the
 * order the server returned and hands the result back to the Livewire component, which verifies the
 * signature on the server. Nothing is read from or written to browser storage.
 */
(function () {
  'use strict';

  if (typeof window.webviewOpenRazorpay === 'function') {
    return;
  }

  var CHECKOUT_SCRIPT_URL = 'https://checkout.razorpay.com/v1/checkout.js';
  var LOAD_TIMEOUT_MS = 12000;
  var opening = false;

  function loadRazorpay() {
    return new Promise(function (resolve, reject) {
      if (window.Razorpay) {
        resolve(window.Razorpay);
        return;
      }

      var existing = document.querySelector('script[data-razorpay-checkout]');
      var script = existing;

      if (!script) {
        script = document.createElement('script');
        script.src = CHECKOUT_SCRIPT_URL;
        script.async = true;
        script.setAttribute('data-razorpay-checkout', '1');
        document.body.appendChild(script);
      }

      var timer = window.setTimeout(function () {
        reject(new Error('Timed out loading Razorpay Checkout.'));
      }, LOAD_TIMEOUT_MS);

      script.addEventListener('load', function () {
        window.clearTimeout(timer);
        resolve(window.Razorpay);
      }, { once: true });

      script.addEventListener('error', function () {
        window.clearTimeout(timer);
        if (script.parentNode) {
          script.parentNode.removeChild(script);
        }
        reject(new Error('Unable to load Razorpay Checkout.'));
      }, { once: true });
    });
  }

  /**
   * @param {{keyId: string, orderId: string, amount: number, currency?: string, reference?: string,
   *          brand?: string, name?: string, contact?: string}} payload
   * @param {{confirmRazorpayPayment: Function, paymentDismissed: Function, paymentFailed: Function}} wire
   */
  window.webviewOpenRazorpay = function (payload, wire) {
    if (!payload || !payload.keyId || !payload.orderId || !wire) {
      if (wire && typeof wire.paymentFailed === 'function') {
        wire.paymentFailed();
      }
      return;
    }

    if (opening) {
      return;
    }

    opening = true;

    loadRazorpay().then(function (Razorpay) {
      var checkout = new Razorpay({
        key: payload.keyId,
        order_id: payload.orderId,
        amount: payload.amount,
        currency: payload.currency || 'INR',
        name: payload.brand || 'Naati Fresh',
        description: payload.reference ? 'Order payment ' + payload.reference : 'Order payment',
        prefill: {
          name: payload.name || '',
          contact: payload.contact || ''
        },
        theme: { color: '#1a4a2e' },
        modal: {
          ondismiss: function () {
            opening = false;
            wire.paymentDismissed();
          }
        },
        handler: function (response) {
          opening = false;
          wire.confirmRazorpayPayment(
            response.razorpay_payment_id,
            response.razorpay_order_id,
            response.razorpay_signature
          );
        }
      });

      checkout.on('payment.failed', function () {
        opening = false;
        wire.paymentFailed();
      });

      checkout.open();
    }).catch(function () {
      opening = false;
      wire.paymentFailed();
    });
  };
})();

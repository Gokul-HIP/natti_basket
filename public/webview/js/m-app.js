(function () {
  'use strict';

  var base = document.body ? (document.body.getAttribute('data-m-base') || '') : '';
  if (!base) {
    return;
  }

  var pendingTimers = Object.create(null);
  var pendingTargets = Object.create(null);
  var lastKnownCart = Object.create(null);

  function toast(message) {
    var root = document.getElementById('m-toast-root');
    if (!root || !message) return;
    var el = document.createElement('div');
    el.className = 'toast';
    el.textContent = message;
    root.innerHTML = '';
    root.appendChild(el);
    window.setTimeout(function () {
      if (el.parentNode) el.parentNode.removeChild(el);
    }, 3200);
  }

  function apiUrl(path) {
    return base.replace(/\/$/, '') + '/api/' + String(path || '').replace(/^\//, '');
  }

  function apiFetch(path, method, body) {
    var opts = {
      method: method || 'GET',
      credentials: 'omit',
      headers: { 'Accept': 'application/json' }
    };
    if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    return fetch(apiUrl(path), opts).then(function (res) {
      return res.json().then(function (data) {
        if (!res.ok || data.ok === false) {
          throw new Error(data.message || 'Something went wrong.');
        }
        return data;
      });
    });
  }

  function formatPaise(paise) {
    var n = Math.round(Number(paise || 0));
    var sign = n < 0 ? '-' : '';
    var abs = Math.abs(n);
    if (abs % 100 === 0) {
      return sign + '₹' + Math.floor(abs / 100).toLocaleString('en-IN');
    }
    return sign + '₹' + (abs / 100).toFixed(2);
  }

  function fadeOutAndRemove(el) {
    if (!el) return;
    el.style.transition = 'opacity 180ms ease, transform 180ms ease';
    el.style.opacity = '0';
    el.style.transform = 'translateY(-4px)';
    window.setTimeout(function () {
      if (el.parentNode) el.parentNode.removeChild(el);
      var hasCartLine = document.querySelector('[data-m-cart-line], [data-m-cart-basket-line]');
      if (!hasCartLine) {
        var body = document.querySelector('[data-m-cart-body]');
        var empty = document.querySelector('[data-m-cart-empty]');
        if (body) body.hidden = true;
        if (empty) empty.hidden = false;
      }
    }, 190);
  }

  function applySummary(data) {
    if (!data || typeof data !== 'object') return;
    var count = Number(data.cart_count || 0);

    // Header badge
    document.querySelectorAll('[data-m-cart-badge]').forEach(function (el) {
      el.textContent = String(count);
      el.hidden = count < 1;
    });

    // Cart page header chip
    var chip = document.querySelector('[data-m-cart-chip]');
    var chipText = document.querySelector('[data-m-cart-chip-text]');
    if (chip && chipText) {
      chip.hidden = count < 1;
      chipText.textContent = count + ' ' + (count === 1 ? 'item' : 'items') + ' harvested this morning';
    }

    // Shop sticky View Basket / Checkout bar
    var barTotal = document.querySelector('[data-m-bar-total]');
    var barHint = document.querySelector('[data-m-bar-hint]');
    var barLink = document.querySelector('[data-m-bar-link]');
    var barDisabled = document.querySelector('[data-m-bar-disabled]');
    if (barTotal) barTotal.textContent = data.grand_total_formatted || formatPaise(data.grand_total_paise);
    if (barHint) {
      barHint.textContent = data.hint || '';
      barHint.classList.toggle('is-warn', !data.checkout_enabled);
    }
    if (barLink) barLink.hidden = !data.checkout_enabled;
    if (barDisabled) barDisabled.hidden = Boolean(data.checkout_enabled);

    // Cart Order Summary
    var subEl = document.querySelector('[data-m-subtotal]');
    if (subEl) subEl.textContent = data.merchandise_subtotal_formatted || formatPaise(data.merchandise_subtotal_paise);

    var dealRow = document.querySelector('[data-m-deal-row]');
    var dealEl = document.querySelector('[data-m-deal]');
    if (dealRow && dealEl) {
      var hasDeal = Number(data.deal_discount_paise || 0) > 0;
      dealRow.hidden = !hasDeal;
      dealEl.textContent = '−' + (data.deal_discount_formatted || formatPaise(data.deal_discount_paise));
    }

    var couponRow = document.querySelector('[data-m-coupon-row]');
    var couponEl = document.querySelector('[data-m-coupon]');
    if (couponRow && couponEl) {
      var hasCoupon = Number(data.coupon_discount_paise || 0) > 0;
      couponRow.hidden = !hasCoupon;
      couponEl.textContent = '−' + (data.coupon_discount_formatted || formatPaise(data.coupon_discount_paise));
    }

    var itemCountEl = document.querySelector('[data-m-item-count]');
    if (itemCountEl) itemCountEl.textContent = String(Number(data.total_quantity || 0));

    var delEl = document.querySelector('[data-m-delivery]');
    if (delEl && data.delivery_label) delEl.textContent = data.delivery_label;

    var totalEl = document.querySelector('[data-m-total]');
    if (totalEl) totalEl.textContent = data.grand_total_formatted || formatPaise(data.grand_total_paise);

    var minNote = document.querySelector('[data-m-min-note]');
    var minRem = document.querySelector('[data-m-min-remaining]');
    if (minNote) minNote.hidden = !data.below_minimum;
    if (minRem) minRem.textContent = data.remaining_to_minimum_formatted || formatPaise(data.remaining_to_minimum_paise);

    var procLink = document.querySelector('[data-m-proceed-link]');
    var procDis = document.querySelector('[data-m-proceed-disabled]');
    if (procLink) procLink.hidden = !data.checkout_enabled;
    if (procDis) procDis.hidden = Boolean(data.checkout_enabled);

    // Sync server line ids & totals onto shop/cart DOM
    (data.lines || []).forEach(function (line) {
      lastKnownCart[line.product_package_id] = line;
      var card = document.querySelector('[data-m-product-card="' + line.product_id + '"][data-m-pack-id="' + line.product_package_id + '"]');
      if (card) {
        card.setAttribute('data-m-line-id', String(line.id));
        setCardQtyUI(card, line.quantity);
      }
      var lineEl = document.querySelector('[data-m-cart-line="' + line.id + '"]');
      if (lineEl) {
        var qv = lineEl.querySelector('[data-m-qty-val]');
        var lt = lineEl.querySelector('[data-m-line-total]');
        if (qv) qv.textContent = String(line.quantity);
        if (lt) lt.textContent = line.line_total_formatted || formatPaise(line.line_total_paise);
      }
    });

    (data.basket_lines || []).forEach(function (bline) {
      var bStepper = document.querySelector('[data-m-basket-stepper="' + bline.weekly_basket_id + '"]');
      if (bStepper) bStepper.setAttribute('data-line-id', String(bline.id));
      var bLineEl = document.querySelector('[data-m-cart-basket-line="' + bline.id + '"]');
      if (bLineEl) {
        var qv = bLineEl.querySelector('[data-m-qty-val]');
        var lt = bLineEl.querySelector('[data-m-line-total]');
        if (qv) qv.textContent = String(bline.quantity);
        if (lt) lt.textContent = bline.line_total_formatted || formatPaise(bline.line_total_paise);
      }
    });
  }

  function setCardQtyUI(card, qty) {
    var stepper = card.querySelector('[data-m-stepper]');
    var addBtn = card.querySelector('[data-m-item-add]');
    var val = stepper ? stepper.querySelector('[data-m-qty-val]') : null;
    if (qty > 0) {
      if (addBtn) addBtn.hidden = true;
      if (stepper) stepper.hidden = false;
      if (val) val.textContent = String(qty);
      var plusBtn = stepper ? stepper.querySelector('[data-m-item-delta="1"]') : null;
      var maxUnits = Number(card.getAttribute('data-m-max-units') || 999);
      if (plusBtn) plusBtn.disabled = qty >= maxUnits;
    } else {
      if (stepper) stepper.hidden = true;
      if (addBtn) addBtn.hidden = false;
      if (val) val.textContent = '0';
    }
  }

  function setBasketCardQtyUI(card, qty) {
    var basketId = card.getAttribute('data-m-basket-card');
    var stepper = card.querySelector('[data-m-basket-stepper="' + basketId + '"]');
    var addBtn = card.querySelector('[data-m-basket-add="' + basketId + '"]');
    var val = stepper ? stepper.querySelector('[data-m-qty-val]') : null;
    if (qty > 0) {
      if (addBtn) addBtn.hidden = true;
      if (stepper) stepper.hidden = false;
      if (val) val.textContent = String(qty);
      var plusBtn = stepper ? stepper.querySelector('[data-m-basket-delta="1"]') : null;
      var maxUnits = Number(card.getAttribute('data-m-basket-max') || 999);
      if (plusBtn) plusBtn.disabled = qty >= maxUnits;
    } else {
      if (stepper) stepper.hidden = true;
      if (addBtn) addBtn.hidden = false;
      if (val) val.textContent = '0';
    }
  }

  // M1j: Fly-to-basket animation (max 3 clones, WAAPI transform+opacity, reduced-motion safe)
  var activeFlyClones = 0;

  function pulseBasketTarget() {
    var badge = document.querySelector('[data-m-cart-badge]');
    if (badge) {
      badge.classList.remove('m-badge-bump');
      void badge.offsetWidth;
      badge.classList.add('m-badge-bump');
    }
    var bar = document.getElementById('cart-bar');
    if (bar && !bar.hidden) {
      bar.classList.remove('m-bar-pulse');
      void bar.offsetWidth;
      bar.classList.add('m-bar-pulse');
    }
  }

  function flyToBasket(sourceEl) {
    if (!sourceEl) return;
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || activeFlyClones >= 3) {
      pulseBasketTarget();
      return;
    }

    var cartLink = document.querySelector('[data-count-link="cart"]');
    var bar = document.getElementById('cart-bar');
    var targetEl = null;
    if (cartLink) {
      var cr = cartLink.getBoundingClientRect();
      if (cr.width > 0 && cr.bottom > 0 && cr.top < (window.innerHeight || document.documentElement.clientHeight)) {
        targetEl = cartLink;
      }
    }
    if (!targetEl && bar && !bar.hidden) {
      targetEl = bar.querySelector('[data-m-bar-total]') || bar;
    }
    if (!targetEl) {
      pulseBasketTarget();
      return;
    }

    var card = sourceEl.closest('[data-m-product-card], [data-m-basket-card], li, .gift-card');
    var img = card ? card.querySelector('img') : null;
    var startRect = (img || sourceEl).getBoundingClientRect();
    var targetRect = targetEl.getBoundingClientRect();
    if (!startRect.width && !startRect.height) {
      pulseBasketTarget();
      return;
    }

    var startSize = Math.min(72, Math.max(36, Math.min(startRect.width || 44, startRect.height || 44)));
    var startX = startRect.left + (startRect.width - startSize) / 2;
    var startY = startRect.top + (startRect.height - startSize) / 2;
    var endSize = 24;
    var endX = targetRect.left + (targetRect.width - endSize) / 2;
    var endY = targetRect.top + (targetRect.height - endSize) / 2;

    var clone;
    if (img && img.currentSrc) {
      clone = document.createElement('img');
      clone.src = img.currentSrc;
      clone.alt = '';
      clone.className = 'm-fly-clone';
      clone.style.width = startSize + 'px';
      clone.style.height = startSize + 'px';
    } else {
      clone = document.createElement('div');
      clone.className = 'm-fly-dot';
      startSize = 22;
      startX = startRect.left + (startRect.width - startSize) / 2;
      startY = startRect.top + (startRect.height - startSize) / 2;
    }
    clone.setAttribute('aria-hidden', 'true');
    clone.style.transform = 'translate3d(' + startX + 'px, ' + startY + 'px, 0) scale(1)';
    document.body.appendChild(clone);
    activeFlyClones += 1;

    var midX = (startX + endX) / 2;
    var midY = Math.min(startY, endY) - Math.max(48, Math.abs(startY - endY) * 0.25);
    var endScale = endSize / startSize;
    var cleaned = false;

    function cleanup() {
      if (cleaned) return;
      cleaned = true;
      if (clone.parentNode) clone.parentNode.removeChild(clone);
      activeFlyClones = Math.max(0, activeFlyClones - 1);
      pulseBasketTarget();
    }

    var safety = window.setTimeout(cleanup, 1000);
    if (typeof clone.animate === 'function') {
      var anim = clone.animate([
        { transform: 'translate3d(' + startX + 'px, ' + startY + 'px, 0) scale(1)', opacity: 1 },
        { transform: 'translate3d(' + midX + 'px, ' + midY + 'px, 0) scale(' + (0.72).toFixed(2) + ')', opacity: 0.95, offset: 0.5 },
        { transform: 'translate3d(' + endX + 'px, ' + endY + 'px, 0) scale(' + endScale.toFixed(2) + ')', opacity: 0.15 }
      ], {
        duration: 620,
        easing: 'ease-in-out',
        fill: 'forwards'
      });
      anim.onfinish = function () {
        window.clearTimeout(safety);
        cleanup();
      };
      anim.oncancel = function () {
        window.clearTimeout(safety);
        cleanup();
      };
    } else {
      window.clearTimeout(safety);
      cleanup();
    }
  }

  // Coalesced optimistic update (250ms debounce)
  function schedule(key, fn, delay) {
    if (pendingTimers[key]) window.clearTimeout(pendingTimers[key]);
    pendingTimers[key] = window.setTimeout(function () {
      delete pendingTimers[key];
      fn();
    }, delay || 250);
  }

  document.addEventListener('click', function (e) {
    // Pack size selector on shop card (no request needed)
    var packBtn = e.target.closest('[data-m-select-pack]');
    if (packBtn) {
      e.preventDefault();
      var card = packBtn.closest('[data-m-product-card]');
      if (!card) return;
      card.querySelectorAll('[data-m-select-pack]').forEach(function (b) {
        var active = b === packBtn;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      var pkgId = packBtn.getAttribute('data-package-id');
      var lineId = packBtn.getAttribute('data-line-id') || '0';
      var maxUnits = packBtn.getAttribute('data-max-units') || '0';
      var cached = lastKnownCart[pkgId];
      var qty = cached ? Number(cached.quantity) : Number(packBtn.getAttribute('data-qty') || 0);
      if (cached) lineId = String(cached.id);

      card.setAttribute('data-m-pack-id', pkgId);
      card.setAttribute('data-m-line-id', lineId);
      card.setAttribute('data-m-max-units', maxUnits);

      var priceEl = card.querySelector('[data-m-price]');
      var unitEl = card.querySelector('[data-m-unit]');
      var mrpEl = card.querySelector('[data-m-mrp]');
      var metaEl = card.querySelector('[data-m-meta]');
      var label = packBtn.getAttribute('data-label') || '';
      var cat = packBtn.getAttribute('data-category') || '';
      if (priceEl) priceEl.textContent = packBtn.getAttribute('data-price') || '';
      if (unitEl) unitEl.textContent = '/ ' + label;
      if (mrpEl) {
        var mrp = packBtn.getAttribute('data-mrp') || '';
        mrpEl.textContent = mrp;
        mrpEl.hidden = mrp === '';
      }
      if (metaEl) metaEl.textContent = [cat, label].filter(Boolean).join(' • ');
      card.querySelectorAll('[data-m-item-add], [data-m-item-delta]').forEach(function (btn) {
        btn.setAttribute('data-package-id', pkgId);
      });
      setCardQtyUI(card, qty);
      return;
    }

    // Shop product Add button (optimistic)
    var itemAdd = e.target.closest('[data-m-item-add]');
    if (itemAdd) {
      e.preventDefault();
      var pId = Number(itemAdd.getAttribute('data-product-id'));
      var pkId = Number(itemAdd.getAttribute('data-package-id'));
      var pCard = itemAdd.closest('[data-m-product-card]');
      if (pCard) setCardQtyUI(pCard, 1);

      apiFetch('cart/items', 'POST', { product_id: pId, product_package_id: pkId, quantity: 1 })
        .then(function (data) {
          applySummary(data);
          flyToBasket(itemAdd);
          toast(data.message || 'Added to your basket.');
        })
        .catch(function (err) {
          if (pCard) setCardQtyUI(pCard, 0);
          toast(err.message);
        });
      return;
    }

    // Shop product stepper +/- (optimistic + 250ms coalesce)
    var itemDelta = e.target.closest('[data-m-item-delta]');
    if (itemDelta) {
      e.preventDefault();
      var dCard = itemDelta.closest('[data-m-product-card]');
      if (!dCard) return;
      var delta = Number(itemDelta.getAttribute('data-m-item-delta'));
      var dpId = Number(dCard.getAttribute('data-m-product-card'));
      var dpkId = Number(dCard.getAttribute('data-m-pack-id'));
      var key = 'pkg:' + dpkId;
      var currentQty = pendingTargets[key] !== undefined
        ? pendingTargets[key]
        : Number((dCard.querySelector('[data-m-qty-val]') || {}).textContent || 0);
      var prevQty = currentQty;
      var nextQty = Math.max(0, currentQty + delta);
      pendingTargets[key] = nextQty;
      setCardQtyUI(dCard, nextQty);

      schedule(key, function () {
        var target = pendingTargets[key];
        delete pendingTargets[key];
        var lid = Number(dCard.getAttribute('data-m-line-id') || 0);
        var req = lid > 0
          ? apiFetch('cart/items/' + lid, target < 1 ? 'DELETE' : 'PATCH', target < 1 ? undefined : { quantity: target })
          : apiFetch('cart/items', 'POST', { product_id: dpId, product_package_id: dpkId, quantity: target });
        req.then(function (data) {
          if (target < 1) {
            dCard.setAttribute('data-m-line-id', '0');
            delete lastKnownCart[dpkId];
          }
          applySummary(data);
          if (delta > 0) flyToBasket(itemDelta);
        }).catch(function (err) {
          setCardQtyUI(dCard, prevQty);
          toast(err.message);
        });
      }, 250);
      return;
    }

    // Weekly basket Add (optimistic)
    var bAdd = e.target.closest('[data-m-basket-add]');
    if (bAdd) {
      e.preventDefault();
      var bId = Number(bAdd.getAttribute('data-m-basket-add'));
      var bCard = bAdd.closest('[data-m-basket-card]');
      if (bCard) setBasketCardQtyUI(bCard, 1);
      apiFetch('cart/baskets', 'POST', { basket_id: bId })
        .then(function (data) {
          applySummary(data);
          flyToBasket(bAdd);
          toast(data.message || 'Weekly basket added.');
        })
        .catch(function (err) {
          if (bCard) setBasketCardQtyUI(bCard, 0);
          toast(err.message);
        });
      return;
    }

    // Weekly basket stepper +/- (optimistic + 250ms coalesce)
    var bDelta = e.target.closest('[data-m-basket-delta]');
    if (bDelta) {
      e.preventDefault();
      var bdCard = bDelta.closest('[data-m-basket-card]');
      if (!bdCard) return;
      var bbId = Number(bDelta.getAttribute('data-basket-id'));
      var bKey = 'basket:' + bbId;
      var bCur = pendingTargets[bKey] !== undefined
        ? pendingTargets[bKey]
        : Number((bdCard.querySelector('[data-m-qty-val]') || {}).textContent || 0);
      var bPrev = bCur;
      var bNext = Math.max(0, bCur + Number(bDelta.getAttribute('data-m-basket-delta')));
      pendingTargets[bKey] = bNext;
      setBasketCardQtyUI(bdCard, bNext);

      schedule(bKey, function () {
        var target = pendingTargets[bKey];
        delete pendingTargets[bKey];
        var stepper = bdCard.querySelector('[data-m-basket-stepper]');
        var blid = Number(stepper ? stepper.getAttribute('data-line-id') : 0);
        if (!blid) return;
        apiFetch('cart/baskets/' + blid, target < 1 ? 'DELETE' : 'PATCH', target < 1 ? undefined : { quantity: target })
          .then(function (data) {
            if (target < 1 && stepper) stepper.setAttribute('data-line-id', '0');
            applySummary(data);
            if (Number(bDelta.getAttribute('data-m-basket-delta')) > 0) flyToBasket(bDelta);
          })
          .catch(function (err) {
            setBasketCardQtyUI(bdCard, bPrev);
            toast(err.message);
          });
      }, 250);
      return;
    }

    // Cart page line stepper +/- (optimistic + 250ms coalesce + fade-out remove)
    var cDelta = e.target.closest('[data-m-cart-line-delta]');
    if (cDelta) {
      e.preventDefault();
      var clId = Number(cDelta.getAttribute('data-line-id'));
      var clEl = document.querySelector('[data-m-cart-line="' + clId + '"]');
      if (!clEl) return;
      var clKey = 'cline:' + clId;
      var clCur = pendingTargets[clKey] !== undefined
        ? pendingTargets[clKey]
        : Number((clEl.querySelector('[data-m-qty-val]') || {}).textContent || 1);
      var clPrev = clCur;
      var clNext = Math.max(0, clCur + Number(cDelta.getAttribute('data-m-cart-line-delta')));
      pendingTargets[clKey] = clNext;
      var clVal = clEl.querySelector('[data-m-qty-val]');
      if (clVal) clVal.textContent = String(clNext);

      schedule(clKey, function () {
        var target = pendingTargets[clKey];
        delete pendingTargets[clKey];
        apiFetch('cart/items/' + clId, target < 1 ? 'DELETE' : 'PATCH', target < 1 ? undefined : { quantity: target })
          .then(function (data) {
            if (target < 1) fadeOutAndRemove(clEl);
            applySummary(data);
          })
          .catch(function (err) {
            if (clVal) clVal.textContent = String(clPrev);
            toast(err.message);
          });
      }, 250);
      return;
    }

    // Cart page line Remove button (fade-out)
    var cRem = e.target.closest('[data-m-cart-line-remove]');
    if (cRem) {
      e.preventDefault();
      var rId = Number(cRem.getAttribute('data-m-cart-line-remove'));
      var rEl = document.querySelector('[data-m-cart-line="' + rId + '"]');
      apiFetch('cart/items/' + rId, 'DELETE')
        .then(function (data) {
          fadeOutAndRemove(rEl);
          applySummary(data);
          toast(data.message || 'Item removed.');
        })
        .catch(function (err) { toast(err.message); });
      return;
    }

    // Cart page basket Remove / Delta
    var cbRem = e.target.closest('[data-m-cart-basket-remove]');
    if (cbRem) {
      e.preventDefault();
      var brId = Number(cbRem.getAttribute('data-m-cart-basket-remove'));
      var brEl = document.querySelector('[data-m-cart-basket-line="' + brId + '"]');
      apiFetch('cart/baskets/' + brId, 'DELETE')
        .then(function (data) {
          fadeOutAndRemove(brEl);
          applySummary(data);
          toast(data.message || 'Weekly basket removed.');
        })
        .catch(function (err) { toast(err.message); });
      return;
    }

    var cbDelta = e.target.closest('[data-m-cart-basket-delta]');
    if (cbDelta) {
      e.preventDefault();
      var cblId = Number(cbDelta.getAttribute('data-line-id'));
      var cblEl = document.querySelector('[data-m-cart-basket-line="' + cblId + '"]');
      if (!cblEl) return;
      var cblCur = Number((cblEl.querySelector('[data-m-qty-val]') || {}).textContent || 1);
      var cblNext = Math.max(0, cblCur + Number(cbDelta.getAttribute('data-m-cart-basket-delta')));
      var cblVal = cblEl.querySelector('[data-m-qty-val]');
      if (cblVal) cblVal.textContent = String(cblNext);
      apiFetch('cart/baskets/' + cblId, cblNext < 1 ? 'DELETE' : 'PATCH', cblNext < 1 ? undefined : { quantity: cblNext })
        .then(function (data) {
          if (cblNext < 1) fadeOutAndRemove(cblEl);
          applySummary(data);
        })
        .catch(function (err) {
          if (cblVal) cblVal.textContent = String(cblCur);
          toast(err.message);
        });
      return;
    }

    // Free gift claim (in-place)
    var claimGift = e.target.closest('[data-m-claim-gift]');
    if (claimGift) {
      e.preventDefault();
      var ruleId = Number(claimGift.getAttribute('data-rule-id'));
      claimGift.disabled = true;
      apiFetch('cart/gifts', 'POST', { rule_id: ruleId })
        .then(function (data) {
          claimGift.textContent = 'Added to Basket';
          applySummary(data);
          flyToBasket(claimGift);
          toast(data.message || 'Gift added to your basket.');
        })
        .catch(function (err) {
          claimGift.disabled = false;
          toast(err.message);
        });
      return;
    }

    // Address set default (in-place)
    var defAddr = e.target.closest('[data-m-default-address]');
    if (defAddr) {
      e.preventDefault();
      var addrId = Number(defAddr.getAttribute('data-address-id'));
      apiFetch('addresses/' + addrId + '/default', 'POST')
        .then(function (data) {
          document.querySelectorAll('[data-m-default-badge]').forEach(function (b) { b.remove(); });
          var card = defAddr.closest('[data-testid^="address-card-"]');
          if (card) {
            var title = card.querySelector('strong');
            if (title) {
              var badge = document.createElement('span');
              badge.className = 'badge';
              badge.setAttribute('data-m-default-badge', '1');
              badge.textContent = ' Default';
              title.appendChild(badge);
            }
          }
          toast(data.message || 'Default address updated.');
        })
        .catch(function (err) { toast(err.message); });
      return;
    }

    // Address delete (fade-out in-place)
    var delAddr = e.target.closest('[data-m-delete-address]');
    if (delAddr) {
      e.preventDefault();
      var dId = Number(delAddr.getAttribute('data-address-id'));
      var aCard = delAddr.closest('[data-testid^="address-card-"]');
      apiFetch('addresses/' + dId, 'DELETE')
        .then(function (data) {
          fadeOutAndRemove(aCard);
          toast(data.message || 'Address removed.');
        })
        .catch(function (err) { toast(err.message); });
      return;
    }

    // Address sheet open / close / pick (in-place, focus return, scroll lock)
    var openSheetBtn = e.target.closest('[data-m-open-sheet]');
    if (openSheetBtn) {
      e.preventDefault();
      var sheet = document.getElementById('address-sheet');
      if (sheet) {
        window.__mSheetOpener = openSheetBtn;
        sheet.hidden = false;
        sheet.classList.remove('is-closing');
        document.body.style.overflow = 'hidden';
        var panel = sheet.querySelector('.bsheet__panel');
        if (panel) panel.focus();
      }
      return;
    }

    var closeSheetBtn = e.target.closest('[data-m-close-sheet]');
    if (closeSheetBtn) {
      e.preventDefault();
      closeAddressSheet();
      return;
    }

    // Address sheet option pick (exact old .sheet-option button)
    var pickOption = e.target.closest('[data-m-pick-address]');
    if (pickOption) {
      e.preventDefault();
      var hiddenAddr = document.querySelector('[data-m-selected-address-input]');
      var pickedId = pickOption.getAttribute('data-address-id') || '0';
      if (hiddenAddr) hiddenAddr.value = pickedId;

      document.querySelectorAll('[data-m-pick-address]').forEach(function (opt) {
        var active = opt === pickOption;
        opt.classList.toggle('is-selected', active);
        opt.setAttribute('aria-checked', active ? 'true' : 'false');
      });

      var selName = document.querySelector('[data-m-sel-name]');
      var selMobile = document.querySelector('[data-m-sel-mobile]');
      var selAddr = document.querySelector('[data-m-sel-address]');
      var selType = document.querySelector('[data-m-sel-type]');
      var selDef = document.querySelector('[data-m-sel-default]');
      if (selName) selName.textContent = pickOption.getAttribute('data-name') || '';
      if (selMobile) selMobile.textContent = pickOption.getAttribute('data-mobile') || '';
      if (selAddr) selAddr.textContent = pickOption.getAttribute('data-address') || '';
      if (selType) selType.textContent = pickOption.getAttribute('data-label') || '';
      if (selDef) selDef.hidden = pickOption.getAttribute('data-default') !== '1';

      closeAddressSheet();
      refreshCheckoutSummary();
      return;
    }

    // Checkout date & slot chip selection (in-place)
    var dateBtn = e.target.closest('[data-m-date-btn]');
    if (dateBtn) {
      e.preventDefault();
      var iso = dateBtn.getAttribute('data-m-date-btn') || '';
      var hiddenDate = document.querySelector('[data-m-date-hidden]');
      if (hiddenDate) hiddenDate.value = iso;
      document.querySelectorAll('[data-m-date-btn]').forEach(function (b) {
        var active = b === dateBtn;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      return;
    }

    var slotBtn = e.target.closest('[data-m-slot-btn]');
    if (slotBtn) {
      e.preventDefault();
      var slot = slotBtn.getAttribute('data-m-slot-btn') || '';
      var hiddenSlot = document.querySelector('[data-m-slot-hidden]');
      if (hiddenSlot) hiddenSlot.value = slot;
      document.querySelectorAll('[data-m-slot-btn]').forEach(function (b) {
        var active = b === slotBtn;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-checked', active ? 'true' : 'false');
      });
      return;
    }

    // Coupon apply / remove on checkout (in-place via /api/checkout/coupon & /api/checkout/summary)
    var applyCoupon = e.target.closest('[data-m-apply-coupon]');
    if (applyCoupon) {
      e.preventDefault();
      var codeInput = document.getElementById('m-coupon-input');
      var code = applyCoupon.getAttribute('data-code') || (codeInput ? codeInput.value : '');
      var addrInput = document.querySelector('[data-m-selected-address-input]') || document.querySelector('input[name="customer_address_id"]:checked');
      apiFetch('checkout/coupon', 'POST', {
        code: code,
        customer_address_id: addrInput ? Number(addrInput.value) : 0
      })
        .then(function (data) {
          var hiddenCoupon = document.querySelector('[data-m-coupon-hidden]');
          if (hiddenCoupon) hiddenCoupon.value = data.code || '';
          refreshCheckoutSummary();
          toast(data.message || 'Coupon applied.');
        })
        .catch(function (err) {
          var msg = document.querySelector('[data-m-coupon-msg]');
          if (msg) {
            msg.textContent = err.message;
            msg.hidden = false;
          }
          toast(err.message);
        });
      return;
    }

    var removeCoupon = e.target.closest('[data-m-remove-coupon]');
    if (removeCoupon) {
      e.preventDefault();
      var hiddenC = document.querySelector('[data-m-coupon-hidden]');
      if (hiddenC) hiddenC.value = '';
      var ci = document.getElementById('m-coupon-input');
      if (ci) ci.value = '';
      refreshCheckoutSummary();
      toast('Coupon removed.');
      return;
    }

    // Wallet filter chips & Load more (in-place fragment swap + history.replaceState)
    var walletChip = e.target.closest('.wallet-filter-chip, [data-m-wallet-filter]');
    if (walletChip && walletChip.hasAttribute('href')) {
      e.preventDefault();
      var href = walletChip.getAttribute('href') || '';
      var fMatch = /[?&]filter=([^&]+)/.exec(href);
      var filter = fMatch ? decodeURIComponent(fMatch[1]) : 'all';
      loadWalletFragment(filter, 1);
      return;
    }

    var walletMore = e.target.closest('[data-m-wallet-more]');
    if (walletMore) {
      e.preventDefault();
      loadWalletFragment(
        walletMore.getAttribute('data-filter') || 'all',
        Number(walletMore.getAttribute('data-page') || 2)
      );
      return;
    }
  });

  function closeAddressSheet() {
    var sheet = document.getElementById('address-sheet');
    if (!sheet || sheet.hidden || sheet.classList.contains('is-closing')) return;

    var finish = function () {
      sheet.hidden = true;
      sheet.classList.remove('is-closing');
      document.body.style.overflow = '';
      if (window.__mSheetOpener && typeof window.__mSheetOpener.focus === 'function') {
        window.__mSheetOpener.focus();
      }
    };

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) {
      finish();
      return;
    }

    sheet.classList.add('is-closing');
    var done = false;
    var panel = sheet.querySelector('.bsheet__panel');
    var timer = window.setTimeout(function () {
      if (!done) { done = true; finish(); }
    }, 300);
    if (panel) {
      var onEnd = function () {
        if (!done) {
          done = true;
          window.clearTimeout(timer);
          finish();
        }
      };
      panel.addEventListener('animationend', onEnd, { once: true });
      panel.addEventListener('transitionend', onEnd, { once: true });
    }
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeAddressSheet();
    }
  });

  function refreshCheckoutSummary() {
    var form = document.getElementById('m-checkout-form');
    if (!form) return;
    var addr = form.querySelector('[data-m-selected-address-input]') || form.querySelector('input[name="customer_address_id"]:checked');
    var coupon = form.querySelector('[data-m-coupon-hidden]');
    var wallet = form.querySelector('input[name="use_wallet"]');

    document.querySelectorAll('[data-m-addr-card]').forEach(function (card) {
      var radio = card.querySelector('input[type="radio"]');
      card.classList.toggle('is-selected', Boolean(radio && radio.checked));
    });

    apiFetch('checkout/summary', 'POST', {
      customer_address_id: addr ? Number(addr.value) : 0,
      coupon_code: coupon ? coupon.value : '',
      use_wallet: Boolean(wallet && wallet.checked)
    }).then(function (data) {
      var pill = document.querySelector('[data-testid="header-address-pill"] span');
      if (pill && data.address_pill) pill.textContent = data.address_pill;

      var sub = document.querySelector('[data-m-co-subtotal]');
      if (sub) sub.textContent = data.subtotal_formatted;

      var dealRow = document.querySelector('[data-m-co-deal-row]');
      var deal = document.querySelector('[data-m-co-deal]');
      if (dealRow && deal) {
        dealRow.hidden = Number(data.deal_discount_paise || 0) <= 0;
        deal.textContent = '−' + data.deal_discount_formatted;
      }

      var cRow = document.querySelector('[data-m-co-coupon-row]');
      var cVal = document.querySelector('[data-m-co-coupon]');
      if (cRow && cVal) {
        cRow.hidden = Number(data.coupon_discount_paise || 0) <= 0;
        cVal.textContent = '−' + data.coupon_discount_formatted;
      }

      var cApplied = document.querySelector('[data-m-coupon-applied]');
      var cAppliedCode = document.querySelector('[data-m-coupon-applied-code]');
      var cEntry = document.querySelector('[data-m-coupon-entry]');
      var cMsg = document.querySelector('[data-m-coupon-msg]');
      var hasC = Boolean(data.coupon_code);
      if (cApplied) cApplied.hidden = !hasC;
      if (cAppliedCode) cAppliedCode.textContent = data.coupon_code || '';
      if (cEntry) cEntry.hidden = hasC;
      if (cMsg) {
        cMsg.textContent = data.coupon_removed_message || '';
        cMsg.hidden = !data.coupon_removed_message;
      }
      if (coupon) coupon.value = data.coupon_code || '';

      var del = document.querySelector('[data-m-co-delivery]');
      if (del) del.textContent = data.delivery_label;

      var wRow = document.querySelector('[data-m-co-wallet-row]');
      var wVal = document.querySelector('[data-m-co-wallet]');
      var wCap = document.querySelector('[data-m-wallet-cap]');
      var wBal = document.querySelector('[data-m-wallet-balance]');
      var wHint = document.querySelector('[data-m-wallet-hint]');
      var wBox = document.querySelector('[data-testid="checkout-wallet"]');
      var wInput = form.querySelector('input[name="use_wallet"]');
      var wApplied = Number(data.wallet_applied_paise || 0);
      var wUsable = Number(data.wallet_usable_paise || 0);
      if (wRow && wVal) {
        wRow.hidden = wApplied <= 0;
        wVal.textContent = '−' + data.wallet_applied_formatted;
      }
      if (wBal && data.wallet_balance_formatted) wBal.textContent = data.wallet_balance_formatted;
      if (wCap) wCap.textContent = data.wallet_cap_label || '';
      if (wHint) {
        wHint.textContent = data.wallet_hint || '';
        wHint.hidden = !data.wallet_hint;
      }
      if (wBox && data.wallet_state) wBox.setAttribute('data-state', data.wallet_state);
      if (wInput) {
        wInput.disabled = wUsable <= 0;
        if (wUsable <= 0) wInput.checked = false;
      }

      var payRow = document.querySelector('[data-m-co-payable-row]');
      if (payRow) payRow.hidden = wApplied <= 0;

      var payEl = document.querySelector('[data-m-co-payable]');
      if (payEl) payEl.textContent = data.payable_formatted;

      var payBtn = document.querySelector('[data-m-pay-btn]');
      var payLabel = document.querySelector('[data-m-pay-label]');
      var labelText = (wApplied > 0 && Number(data.payable_paise || 0) === 0)
        ? 'Place Order with Wallet'
        : 'Place Order & Pay';
      if (payLabel) {
        payLabel.textContent = labelText;
      } else if (payBtn) {
        payBtn.textContent = labelText;
      }
      if (payBtn) {
        payBtn.disabled = !data.pay_enabled;
      }
    }).catch(function (err) {
      toast(err.message);
    });
  }

  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-review-toggle]');
    if (!toggle) return;
    var card = toggle.closest('.summary-card');
    if (!card) return;
    var expanded = toggle.getAttribute('aria-expanded') === 'true';
    var nextExpanded = !expanded;
    card.querySelectorAll('[data-review-extra]').forEach(function (row) {
      row.hidden = !nextExpanded;
    });
    toggle.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
    var total = toggle.getAttribute('data-total-count') || '';
    toggle.textContent = nextExpanded ? 'Show less' : 'Show all ' + total + ' items';
  });

  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-m-pick-address]')) {
      var card = e.target.closest('[data-m-addr-card]');
      var hiddenAddr = document.querySelector('[data-m-selected-address-input]');
      if (card && hiddenAddr) {
        hiddenAddr.value = card.getAttribute('data-address-id') || '0';
        var selName = document.querySelector('[data-m-sel-name]');
        var selMobile = document.querySelector('[data-m-sel-mobile]');
        var selAddr = document.querySelector('[data-m-sel-address]');
        var selType = document.querySelector('[data-m-sel-type]');
        var selDef = document.querySelector('[data-m-sel-default]');
        if (selName) selName.textContent = card.getAttribute('data-name') || '';
        if (selMobile) selMobile.textContent = card.getAttribute('data-mobile') || '';
        if (selAddr) selAddr.textContent = card.getAttribute('data-address') || '';
        if (selType) selType.textContent = card.getAttribute('data-label') || '';
        if (selDef) selDef.hidden = card.getAttribute('data-default') !== '1';
      }
      closeAddressSheet();
      refreshCheckoutSummary();
      return;
    }

    if (e.target.matches('[data-m-checkout-refresh]')) {
      refreshCheckoutSummary();
    }
  });

  function loadWalletFragment(filter, page) {
    apiFetch('wallet/fragment?filter=' + encodeURIComponent(filter) + '&page=' + encodeURIComponent(page), 'GET')
      .then(function (data) {
        var card = document.querySelector('.wallet-history-card');
        if (card) {
          var existing = card.querySelector('.wallet-months, .wallet-empty');
          var existingPag = card.querySelector('.wallet-pagination');
          if (existingPag) existingPag.remove();
          if (existing) {
            var wrap = document.createElement('div');
            wrap.innerHTML = data.html || '';
            existing.replaceWith.apply(existing, Array.prototype.slice.call(wrap.childNodes));
          }
        }
        document.querySelectorAll('.wallet-filter-chip').forEach(function (chip) {
          var active = chip.getAttribute('data-testid') === 'wallet-filter-' + filter;
          chip.classList.toggle('is-active', active);
          chip.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (window.history && typeof window.history.replaceState === 'function') {
          var nextUrl = new URL(window.location.href);
          if (filter === 'all') {
            nextUrl.searchParams.delete('filter');
          } else {
            nextUrl.searchParams.set('filter', filter);
          }
          window.history.replaceState({}, '', nextUrl.toString());
        }
      })
      .catch(function (err) { toast(err.message); });
  }

  // Client-side instant search (no form submit, no reload, no URL jump)
  var searchInput = document.querySelector('[data-m-search-input]');
  var searchClear = document.querySelector('[data-m-search-clear]');
  if (searchInput) {
    var applySearchFilter = function () {
      var term = (searchInput.value || '').trim().toLowerCase();
      if (searchClear) searchClear.hidden = term === '';
      var totalVisible = 0;

      document.querySelectorAll('#catalog section.category').forEach(function (section) {
        var visibleInSection = 0;
        section.querySelectorAll('article.product-card').forEach(function (card) {
          var text = (card.textContent || '').toLowerCase();
          var match = term === '' || text.indexOf(term) !== -1;
          card.hidden = !match;
          if (match) {
            if (card.classList.contains('m-reveal')) card.classList.add('is-in');
            visibleInSection++;
          }
        });
        section.hidden = visibleInSection === 0;
        if (visibleInSection > 0) {
          var st = section.querySelector('.category__title.m-reveal');
          if (st) st.classList.add('is-in');
        }
        totalVisible += visibleInSection;
      });

      if (window.mScrollFxRefresh) window.mScrollFxRefresh();

      var emptyEl = document.querySelector('[data-m-search-empty]');
      if (emptyEl) {
        if (term !== '' && totalVisible === 0) {
          emptyEl.textContent = "No products match '" + searchInput.value.trim() + "'.";
          emptyEl.hidden = false;
        } else {
          emptyEl.hidden = true;
        }
      }
    };

    searchInput.addEventListener('input', function () {
      schedule('search', applySearchFilter, 200);
    });
    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applySearchFilter();
      }
    });
    if (searchClear) {
      searchClear.addEventListener('click', function () {
        searchInput.value = '';
        applySearchFilter();
        searchInput.focus();
      });
    }
  }

  // Address cascading selects
  var citySelect = document.getElementById('m-city-id');
  var areaSelect = document.getElementById('m-area-id');
  var pincodeSelect = document.getElementById('m-service-area-id');

  if (citySelect && areaSelect && pincodeSelect) {
    citySelect.addEventListener('change', function () {
      areaSelect.innerHTML = '<option value="">Select area</option>';
      pincodeSelect.innerHTML = '<option value="">Select pincode</option>';
      if (window.mSelectRefresh) {
        window.mSelectRefresh(areaSelect, Boolean(citySelect.value));
        window.mSelectRefresh(pincodeSelect, false);
      }
      if (!citySelect.value) return;
      apiFetch('serviceability/areas?city_id=' + encodeURIComponent(citySelect.value), 'GET')
        .then(function (data) {
          (data.areas || []).forEach(function (a) {
            var opt = document.createElement('option');
            opt.value = a.id;
            opt.textContent = a.name;
            areaSelect.appendChild(opt);
          });
          if (window.mSelectRefresh) window.mSelectRefresh(areaSelect, false);
        })
        .catch(function () {
          if (window.mSelectRefresh) window.mSelectRefresh(areaSelect, false);
        });
    });

    areaSelect.addEventListener('change', function () {
      pincodeSelect.innerHTML = '<option value="">Select pincode</option>';
      if (window.mSelectRefresh) window.mSelectRefresh(pincodeSelect, Boolean(areaSelect.value));
      if (!areaSelect.value) return;
      apiFetch('serviceability/pincodes?area_id=' + encodeURIComponent(areaSelect.value), 'GET')
        .then(function (data) {
          (data.pincodes || []).forEach(function (p) {
            var opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = p.label;
            pincodeSelect.appendChild(opt);
          });
          if (window.mSelectRefresh) window.mSelectRefresh(pincodeSelect, false);
        })
        .catch(function () {
          if (window.mSelectRefresh) window.mSelectRefresh(pincodeSelect, false);
        });
    });
  }

  // Address form submit (real page navigation only on save)
  var addressForm = document.getElementById('m-address-form');
  if (addressForm) {
    addressForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var editingId = addressForm.getAttribute('data-editing-id');
      var fd = new FormData(addressForm);
      var payload = {
        address_type: fd.get('address_type') || 'home',
        recipient_name: fd.get('recipient_name') || '',
        recipient_mobile: fd.get('recipient_mobile') || '',
        address_line_1: fd.get('address_line_1') || '',
        address_line_2: fd.get('address_line_2') || '',
        landmark: fd.get('landmark') || '',
        latitude: fd.get('latitude') || null,
        longitude: fd.get('longitude') || null,
        location_source: fd.get('location_source') || null,
        city_id: Number(fd.get('city_id') || 0),
        area_id: Number(fd.get('area_id') || 0),
        service_area_id: Number(fd.get('service_area_id') || 0),
        delivery_instructions: fd.get('delivery_instructions') || '',
        is_default: fd.get('is_default') === '1',
        save_customer_name: fd.get('save_customer_name') === '1',
        from_checkout: fd.get('from_checkout') === '1'
      };
      var submitBtn = addressForm.querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;
      apiFetch(editingId ? 'addresses/' + editingId : 'addresses', editingId ? 'PUT' : 'POST', payload)
        .then(function (data) {
          window.location.href = data.redirect_url || (base + '/address');
        })
        .catch(function (err) {
          toast(err.message);
          if (submitBtn) submitBtn.disabled = false;
        });
    });
  }

  // Checkout Pay submit (Razorpay or wallet-only; navigates only after confirmed payment)
  var checkoutForm = document.getElementById('m-checkout-form');
  if (checkoutForm) {
    checkoutForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(checkoutForm);
      var msgEl = document.getElementById('m-payment-message');
      var payBtn = checkoutForm.querySelector('[data-m-pay-btn]');
      if (msgEl) msgEl.textContent = '';
      if (payBtn) payBtn.disabled = true;

      apiFetch('checkout/pay', 'POST', {
        customer_address_id: Number(fd.get('customer_address_id') || 0),
        scheduled_delivery_date: fd.get('scheduled_delivery_date') || '',
        delivery_slot: fd.get('delivery_slot') || '',
        delivery_instructions: fd.get('delivery_instructions') || '',
        coupon_code: fd.get('coupon_code') || '',
        use_wallet: fd.get('use_wallet') === '1'
      })
        .then(function (data) {
          if (data.wallet_only && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
          }
          if (!data.razorpay || typeof window.webviewOpenRazorpay !== 'function') {
            throw new Error('Unable to open payment gateway.');
          }
          window.webviewOpenRazorpay(data.razorpay, {
            confirmRazorpayPayment: function (paymentId, orderId, signature) {
              apiFetch('checkout/confirm', 'POST', {
                razorpay_payment_id: paymentId,
                razorpay_order_id: orderId,
                razorpay_signature: signature
              })
                .then(function (res) {
                  if (res.redirect_url) window.location.href = res.redirect_url;
                })
                .catch(function (err) {
                  if (msgEl) msgEl.textContent = err.message;
                  if (payBtn) payBtn.disabled = false;
                });
            },
            paymentDismissed: function () {
              if (msgEl) msgEl.textContent = 'Payment was not completed. Your basket is unchanged.';
              if (payBtn) payBtn.disabled = false;
            },
            paymentFailed: function () {
              if (msgEl) msgEl.textContent = 'The payment did not go through. Please try again.';
              if (payBtn) payBtn.disabled = false;
            }
          });
        })
        .catch(function (err) {
          if (msgEl) msgEl.textContent = err.message;
          toast(err.message);
          if (payBtn) payBtn.disabled = false;
        });
    });
  }

  // Order confirmation pending polling (fetches JSON; only swaps DOM text when state changes)
  var confirmEl = document.querySelector('[data-m-confirm-poll]');
  if (confirmEl) {
    var ref = confirmEl.getAttribute('data-m-confirm-poll');
    var poll = window.setInterval(function () {
      apiFetch('order-confirmation/' + encodeURIComponent(ref), 'GET')
        .then(function (data) {
          if (data.state && data.state !== 'pending') {
            window.clearInterval(poll);
            window.location.assign(window.location.href);
          }
        })
        .catch(function () {});
    }, 3000);
  }
})();

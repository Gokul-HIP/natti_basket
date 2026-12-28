(function () {
  'use strict';

  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var revealObserved = new WeakSet();
  var parallaxObserved = new WeakSet();
  var visibleFrames = new Set();
  var revealObserver = null;
  var parallaxObserver = null;
  var rafId = 0;
  var safetyTimer = 0;
  var parallaxRange = 4;

  function readParallaxRange() {
    var raw = window.getComputedStyle(document.documentElement).getPropertyValue('--m-fx-parallax');
    var parsed = parseFloat(raw);
    parallaxRange = Number.isFinite(parsed) && parsed >= 0 ? parsed : 4;
  }

  function revealElement(el, staggerIndex) {
    if (!el || el.classList.contains('is-in')) return;
    if (typeof staggerIndex === 'number' && staggerIndex > 0) {
      el.style.setProperty('--m-stagger-i', String(Math.min(3, staggerIndex)));
    }
    el.classList.add('is-in');
    if (revealObserver) {
      revealObserver.unobserve(el);
    }
  }

  function revealAllImmediate() {
    document.querySelectorAll('.m-reveal:not(.is-in)').forEach(function (el) {
      revealElement(el, 0);
    });
  }

  function isParallaxEnabled() {
    if (prefersReduced) return false;
    if (document.hidden) return false;
    return (window.innerHeight || document.documentElement.clientHeight || 0) >= 420;
  }

  function updateParallax() {
    rafId = 0;
    if (!isParallaxEnabled()) {
      visibleFrames.forEach(function (frame) {
        frame.style.setProperty('--m-py', '0');
      });
      return;
    }

    var vh = window.innerHeight || document.documentElement.clientHeight || 1;
    var frames = Array.from(visibleFrames);
    if (!frames.length) return;

    // Phase 1: read all rects before writing (no layout thrashing)
    var rects = new Array(frames.length);
    for (var i = 0; i < frames.length; i += 1) {
      rects[i] = frames[i].getBoundingClientRect();
    }

    // Phase 2: write transforms via CSS variable
    for (var j = 0; j < frames.length; j += 1) {
      var rect = rects[j];
      var center = rect.top + rect.height / 2;
      var progress = (center - vh / 2) / (vh / 2 + rect.height / 2);
      if (progress < -1) progress = -1;
      if (progress > 1) progress = 1;
      var offset = (progress * parallaxRange).toFixed(3);
      frames[j].style.setProperty('--m-py', offset);
    }
  }

  function scheduleParallax() {
    if (rafId || !isParallaxEnabled()) return;
    rafId = window.requestAnimationFrame(updateParallax);
  }

  function ensureObservers() {
    if (typeof window.IntersectionObserver !== 'function') {
      revealAllImmediate();
      return;
    }

    if (!revealObserver) {
      revealObserver = new window.IntersectionObserver(function (entries) {
        var rowStagger = 0;
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          revealElement(entry.target, rowStagger);
          rowStagger = (rowStagger + 1) % 4;
        });
      }, {
        threshold: 0.12,
        rootMargin: '0px 0px -8% 0px'
      });
    }

    if (!parallaxObserver) {
      parallaxObserver = new window.IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          var frame = entry.target;
          if (entry.isIntersecting) {
            visibleFrames.add(frame);
            frame.classList.add('is-visible');
          } else {
            visibleFrames.delete(frame);
            frame.classList.remove('is-visible');
          }
        });
        scheduleParallax();
      }, {
        threshold: 0,
        rootMargin: '120px 0px 120px 0px'
      });
    }
  }

  function scanAndObserve() {
    if (prefersReduced) {
      revealAllImmediate();
      return;
    }

    ensureObservers();
    readParallaxRange();

    var vh = window.innerHeight || document.documentElement.clientHeight || 0;
    var revealNodes = document.querySelectorAll('.m-reveal');
    var firstPaintIndex = 0;

    revealNodes.forEach(function (el) {
      if (el.classList.contains('is-in')) return;
      if (el.hidden) return;
      var rect = el.getBoundingClientRect();
      // Reveal cards already inside the initial viewport without waiting for scroll
      if (rect.top < vh * 0.96 && rect.bottom > 0) {
        revealElement(el, firstPaintIndex % 4);
        firstPaintIndex += 1;
        return;
      }
      if (!revealObserved.has(el) && revealObserver) {
        revealObserved.add(el);
        revealObserver.observe(el);
      }
    });

    document.querySelectorAll('[data-m-parallax]').forEach(function (frame) {
      if (!parallaxObserved.has(frame) && parallaxObserver) {
        parallaxObserved.add(frame);
        parallaxObserver.observe(frame);
      }
    });

    scheduleParallax();

    if (safetyTimer) window.clearTimeout(safetyTimer);
    safetyTimer = window.setTimeout(revealAllImmediate, 1500);
  }

  function init() {
    if (prefersReduced) {
      revealAllImmediate();
      return;
    }

    // Progressive enhancement: only hide start state after JS confirms it can run
    document.documentElement.classList.add('m-fx');

    window.addEventListener('scroll', scheduleParallax, { passive: true });
    window.addEventListener('resize', function () {
      readParallaxRange();
      scheduleParallax();
    }, { passive: true });

    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) {
        scheduleParallax();
      }
    });

    scanAndObserve();
  }

  window.mScrollFxRefresh = scanAndObserve;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

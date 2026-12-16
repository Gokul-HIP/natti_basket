(function () {
    const overlay = document.getElementById('nf-logo-intro');
    if (!overlay) {
        return;
    }

    const STORAGE_KEY = 'nf_intro_seen';
    const params = new URLSearchParams(window.location.search);
    const forceIntro = params.get('intro') === '1';
    const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const cleanup = () => {
        document.documentElement.classList.remove('nf-intro-lock');
        const target = document.querySelector('[data-brand-logo-target]');
        if (target) {
            target.style.opacity = '';
        }
        overlay.remove();
    };

    if (reducedMotion || (!forceIntro && sessionStorage.getItem(STORAGE_KEY) === '1')) {
        cleanup();
        return;
    }

    document.documentElement.classList.add('nf-intro-lock');
    overlay.classList.remove('nf-intro--hidden');

    const stage = overlay.querySelector('.nf-intro__stage');
    const skipBtn = overlay.querySelector('.nf-intro__skip');
    const firstImg = overlay.querySelector('.nf-intro__layer');

    let finished = false;
    let docking = false;
    let started = false;
    const timers = [];
    const initialWidth = window.innerWidth;

    const fadeOutOnly = () => {
        if (finished) {
            return;
        }
        finished = true;
        docking = true;
        sessionStorage.setItem(STORAGE_KEY, '1');
        timers.forEach((t) => window.clearTimeout(t));
        const target = document.querySelector('[data-brand-logo-target]');
        if (target) {
            target.style.opacity = '';
        }
        overlay.style.transition = 'opacity 0.35s ease';
        overlay.style.opacity = '0';
        window.setTimeout(cleanup, 360);
    };

    const onResize = () => {
        // Ignore minor viewport height/scrollbar shifts on fresh load; only skip dock on actual width resize.
        if (Math.abs(window.innerWidth - initialWidth) <= 2) {
            return;
        }
        window.removeEventListener('resize', onResize);
        fadeOutOnly();
    };
    window.addEventListener('resize', onResize);

    const hardTimeout = window.setTimeout(() => {
        if (!finished) {
            finished = true;
            sessionStorage.setItem(STORAGE_KEY, '1');
            cleanup();
        }
    }, 12000);
    timers.push(hardTimeout);

    const waitForTarget = (maxWaitMs = 1500) => {
        return new Promise((resolve) => {
            const existing = document.querySelector('[data-brand-logo-target]');
            if (existing) {
                resolve(existing);
                return;
            }

            let resolved = false;
            const onMounted = () => {
                if (resolved) return;
                const el = document.querySelector('[data-brand-logo-target]');
                if (el) {
                    resolved = true;
                    window.removeEventListener('naati:header-mounted', onMounted);
                    resolve(el);
                }
            };
            window.addEventListener('naati:header-mounted', onMounted);

            const poll = window.setInterval(() => {
                const el = document.querySelector('[data-brand-logo-target]');
                if (el && !resolved) {
                    resolved = true;
                    window.clearInterval(poll);
                    window.removeEventListener('naati:header-mounted', onMounted);
                    resolve(el);
                }
            }, 60);

            window.setTimeout(() => {
                if (!resolved) {
                    resolved = true;
                    window.clearInterval(poll);
                    window.removeEventListener('naati:header-mounted', onMounted);
                    resolve(null);
                }
            }, maxWaitMs);
        });
    };

    const waitForImageLoad = (img, maxWaitMs = 1500) => {
        if (!img) {
            return Promise.resolve(true);
        }
        if (img.complete) {
            return Promise.resolve(img.naturalWidth > 0);
        }
        return new Promise((resolve) => {
            let done = false;
            const finish = (ok) => {
                if (done) return;
                done = true;
                window.clearTimeout(timer);
                img.removeEventListener('load', onLoad);
                img.removeEventListener('error', onError);
                resolve(ok);
            };
            const onLoad = () => finish(img.naturalWidth > 0);
            const onError = () => finish(false);
            const timer = window.setTimeout(() => finish(img.complete && img.naturalWidth > 0), maxWaitMs);
            img.addEventListener('load', onLoad, { once: true });
            img.addEventListener('error', onError, { once: true });
        });
    };

    const flyToHeader = async () => {
        if (docking || finished) {
            return;
        }
        docking = true;
        sessionStorage.setItem(STORAGE_KEY, '1');

        const backdrop = overlay.querySelector('.nf-intro__backdrop');
        if (backdrop) {
            backdrop.style.transition = 'opacity 0.35s ease';
            backdrop.style.opacity = '0';
        }

        const target = await waitForTarget(1500);
        if (finished) {
            return;
        }
        if (!target) {
            fadeOutOnly();
            return;
        }

        const targetImg = target.querySelector('img');
        const imgReady = await waitForImageLoad(targetImg, 1500);
        if (finished) {
            return;
        }
        if (!imgReady) {
            fadeOutOnly();
            return;
        }

        const measureEl = targetImg || target;
        const r = measureEl.getBoundingClientRect();
        const stageRect = stage.getBoundingClientRect();
        if (r.width <= 0 || r.height <= 0 || stageRect.width <= 0 || stageRect.height <= 0) {
            fadeOutOnly();
            return;
        }

        target.style.opacity = '0';

        const stageCenterX = stageRect.left + stageRect.width / 2;
        const stageCenterY = stageRect.top + stageRect.height / 2;
        const destCenterX = r.left + r.width / 2;
        const destCenterY = r.top + r.height / 2;

        const dx = destCenterX - stageCenterX;
        const dy = destCenterY - stageCenterY;
        const scale = Math.min(r.width / stageRect.width, r.height / stageRect.height);

        stage.style.transition = 'transform 0.95s cubic-bezier(0.22, 1, 0.36, 1)';
        stage.style.transform = `translate3d(${dx}px, ${dy}px, 0) scale(${scale})`;

        const doneTimer = window.setTimeout(() => {
            finished = true;
            window.removeEventListener('resize', onResize);
            target.style.opacity = '';
            timers.forEach((t) => window.clearTimeout(t));
            cleanup();
        }, 980);
        timers.push(doneTimer);
    };

    const startTimeline = () => {
        if (finished || started) return;
        started = true;

        // Match stage aspect ratio to natural image dimensions so scale maps 1:1 to header <img>
        if (firstImg && firstImg.naturalWidth && firstImg.naturalHeight) {
            stage.style.aspectRatio = `${firstImg.naturalWidth} / ${firstImg.naturalHeight}`;
            const ratio = firstImg.naturalWidth / firstImg.naturalHeight;
            if (ratio < 1.25 || ratio > 4.0) {
                overlay.classList.add('nf-intro--simple');
            }
        }

        window.requestAnimationFrame(() => {
            if (!finished) {
                overlay.classList.add('is-playing');
            }
        });

        timers.push(window.setTimeout(() => {
            if (!finished) overlay.classList.add('is-skippable');
        }, 800));

        timers.push(window.setTimeout(() => {
            flyToHeader();
        }, 4500));
    };

    const handleSkip = (e) => {
        if (e) e.stopPropagation();
        flyToHeader();
    };

    overlay.addEventListener('click', handleSkip);
    if (skipBtn) {
        skipBtn.addEventListener('click', handleSkip);
    }
    window.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !finished) {
            handleSkip(e);
        }
    }, { once: true });

    if (!firstImg) {
        cleanup();
        return;
    }

    if (firstImg.complete) {
        if (firstImg.naturalWidth === 0) {
            cleanup();
            return;
        }
        if (typeof firstImg.decode === 'function') {
            firstImg.decode().then(startTimeline).catch(startTimeline);
        } else {
            startTimeline();
        }
    } else {
        firstImg.addEventListener('load', () => {
            if (typeof firstImg.decode === 'function') {
                firstImg.decode().then(startTimeline).catch(startTimeline);
            } else {
                startTimeline();
            }
        }, { once: true });
        firstImg.addEventListener('error', () => {
            finished = true;
            cleanup();
        }, { once: true });
    }
})();

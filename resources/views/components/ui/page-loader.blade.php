{{--
    Global page loader overlay.
    Self-contained critical CSS + inline bootstrapper so it works immediately on first paint
    and even on local dev servers before `npm run build` / `npm run dev` is re-run after `git pull`.
    Opt out per link/form with the `data-no-loader` attribute.
--}}
@php
    $loaderCspNonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<style @if($loaderCspNonce) nonce="{{ $loaderCspNonce }}" @endif>
    #app-loader {
        position: fixed;
        inset: 0;
        z-index: 99998;
        display: grid;
        place-items: center;
        padding: 1rem;
        background: color-mix(in srgb, var(--canvas, #e2eaf7) 58%, transparent);
        -webkit-backdrop-filter: blur(3px);
        backdrop-filter: blur(3px);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 180ms ease, visibility 0s linear 180ms;
    }
    #app-loader.is-visible {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
        cursor: progress;
        transition: opacity 90ms ease;
    }
    #app-loader.is-boot {
        transition: none;
    }
    #app-loader .app-loader-card {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.875rem;
        min-width: 9.5rem;
        padding: 1.5rem 1.75rem 1.25rem;
        border: 1px solid var(--line, rgba(148, 163, 184, 0.25));
        border-radius: 1.5rem;
        background: var(--surface, #ffffff);
        box-shadow:
            0 1px 2px rgb(var(--shadow-rgb, 15 23 42) / 0.06),
            0 18px 48px rgb(var(--shadow-rgb, 15 23 42) / 0.16);
        transform: scale(0.96) translateY(3px);
        transition: transform 180ms cubic-bezier(0.16, 1, 0.3, 1);
    }
    #app-loader.is-visible .app-loader-card {
        transform: none;
    }
    #app-loader .app-loader-spinner {
        position: relative;
        width: 4rem;
        height: 4rem;
    }
    #app-loader .app-loader-track,
    #app-loader .app-loader-ring {
        position: absolute;
        inset: 0;
        border-radius: 9999px;
        border: 3px solid transparent;
    }
    #app-loader .app-loader-track {
        border-color: color-mix(in srgb, var(--brand-500, #2563eb) 16%, transparent);
    }
    #app-loader .app-loader-ring {
        border-top-color: var(--brand-500, #2563eb);
        border-right-color: var(--brand-500, #2563eb);
        animation: app-loader-spin 0.8s cubic-bezier(0.55, 0.15, 0.45, 0.85) infinite;
    }
    #app-loader .app-loader-ring--inner {
        inset: 7px;
        border-width: 2px;
        border-top-color: transparent;
        border-right-color: transparent;
        border-bottom-color: var(--brand-400, var(--brand-500, #4c86f5));
        border-left-color: var(--brand-400, var(--brand-500, #4c86f5));
        opacity: 0.78;
        animation-duration: 1.25s;
        animation-direction: reverse;
    }
    #app-loader .app-loader-logo {
        position: absolute;
        inset: 15px;
        width: calc(100% - 30px);
        height: calc(100% - 30px);
        border-radius: 9999px;
        object-fit: cover;
        background: var(--surface, #ffffff);
        animation: app-loader-pulse 1.6s ease-in-out infinite;
    }
    #app-loader .app-loader-label {
        display: inline-flex;
        align-items: baseline;
        gap: 0.125rem;
        margin: 0;
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0.02em;
        color: var(--muted, #64748b);
    }
    #app-loader .app-loader-dots {
        display: inline-flex;
        gap: 2px;
    }
    #app-loader .app-loader-dots i {
        width: 3px;
        height: 3px;
        border-radius: 9999px;
        background: currentColor;
        animation: app-loader-dot 1.2s ease-in-out infinite;
    }
    #app-loader .app-loader-dots i:nth-child(2) {
        animation-delay: 0.15s;
    }
    #app-loader .app-loader-dots i:nth-child(3) {
        animation-delay: 0.3s;
    }
    @keyframes app-loader-spin {
        to { transform: rotate(360deg); }
    }
    @keyframes app-loader-pulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(0.9); }
    }
    @keyframes app-loader-dot {
        0%, 80%, 100% { opacity: 0.25; }
        40% { opacity: 1; }
    }
    @media (prefers-reduced-motion: reduce) {
        #app-loader .app-loader-ring { animation-duration: 1.8s !important; }
        #app-loader .app-loader-logo,
        #app-loader .app-loader-dots i { animation: none !important; }
        #app-loader,
        #app-loader .app-loader-card { transition: none !important; }
    }
    @media print {
        #app-loader { display: none !important; }
    }
</style>
<div id="app-loader" role="status" aria-live="polite" aria-hidden="true">
    <div class="app-loader-card">
        <div class="app-loader-spinner">
            <span class="app-loader-track"></span>
            <span class="app-loader-ring"></span>
            <span class="app-loader-ring app-loader-ring--inner"></span>
            <img src="{{ asset('cmc2-logo.jpeg') }}" alt="" width="34" height="34" decoding="async" class="app-loader-logo">
        </div>
        <p class="app-loader-label">
            <span>Loading</span>
            <span class="app-loader-dots" aria-hidden="true"><i></i><i></i><i></i></span>
        </p>
    </div>
</div>
<script @if($loaderCspNonce) nonce="{{ $loaderCspNonce }}" @endif>
    (function () {
        var loader = document.getElementById('app-loader');
        if (!loader || loader.dataset.ready === 'true') return;
        loader.dataset.ready = 'true';

        var MIN_VISIBLE_MS = 220;
        var BOOT_FAILSAFE_MS = 1800;
        var NAV_FAILSAFE_MS = 15000;
        var NON_PAGE_PATH = /\/(export|import-template|template|pdf-view|print-view|print|download)(\/|$)/i;

        var showTimer = null;
        var hideTimer = null;
        var failsafeTimer = null;
        var shownAt = 0;
        var activeNavigation = false;

        function isVisible() {
            return loader.classList.contains('is-visible');
        }

        function show(instant, timeoutMs) {
            clearTimeout(showTimer);
            clearTimeout(hideTimer);
            clearTimeout(failsafeTimer);

            if (instant) {
                loader.classList.add('is-boot');
            } else {
                loader.classList.remove('is-boot');
            }

            if (!isVisible()) {
                shownAt = Date.now();
            }

            loader.classList.add('is-visible');
            loader.setAttribute('aria-hidden', 'false');

            if (instant) {
                requestAnimationFrame(function () {
                    loader.classList.remove('is-boot');
                });
            }

            failsafeTimer = setTimeout(forceHide, timeoutMs || NAV_FAILSAFE_MS);
        }

        function forceHide() {
            clearTimeout(showTimer);
            clearTimeout(hideTimer);
            clearTimeout(failsafeTimer);
            activeNavigation = false;
            loader.classList.remove('is-visible', 'is-boot');
            loader.setAttribute('aria-hidden', 'true');
        }

        function hideAfterMinDuration() {
            if (activeNavigation) return;
            var elapsed = Date.now() - shownAt;
            var remaining = Math.max(0, MIN_VISIBLE_MS - elapsed);
            clearTimeout(hideTimer);
            hideTimer = setTimeout(function () {
                if (!activeNavigation) forceHide();
            }, remaining);
        }

        function isOptedOut(el) {
            return !!(el && el.closest && el.closest('[data-no-loader]'));
        }

        function isNavigableUrl(rawUrl) {
            var url;
            try {
                url = new URL(rawUrl, window.location.href);
            } catch (e) {
                return false;
            }
            if (url.protocol !== 'http:' && url.protocol !== 'https:') return false;
            if (url.origin !== window.location.origin) return false;
            if (NON_PAGE_PATH.test(url.pathname)) return false;
            var samePage = url.pathname === window.location.pathname && url.search === window.location.search;
            return !(samePage && url.hash !== '');
        }

        function shouldTrackForm(form, submitter) {
            if (isOptedOut(form) || isOptedOut(submitter)) return false;
            var method = ((submitter && submitter.getAttribute('formmethod')) || form.getAttribute('method') || 'get').toLowerCase();
            if (method === 'dialog') return false;
            var target = (submitter && submitter.getAttribute('formtarget')) || form.getAttribute('target') || '';
            if (target !== '' && target !== '_self') return false;
            var action = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || window.location.href;
            return isNavigableUrl(action.split('#')[0] || window.location.href);
        }

        function scheduleNavigation(canProceed) {
            clearTimeout(showTimer);
            showTimer = setTimeout(function () {
                if (canProceed()) {
                    activeNavigation = true;
                    show(false, NAV_FAILSAFE_MS);
                }
            }, 0);
        }

        // Show during initial document parse / page refresh so fast local dev servers still display it cleanly.
        if (document.readyState === 'loading') {
            show(true, BOOT_FAILSAFE_MS);
            document.addEventListener('DOMContentLoaded', hideAfterMinDuration, { once: true });
            window.addEventListener('load', hideAfterMinDuration, { once: true });
        }

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
            if (!link || isOptedOut(link) || link.hasAttribute('download')) return;
            var target = link.getAttribute('target');
            if (target && target !== '_self') return;
            var href = link.getAttribute('href') || '';
            if (href === '' || href.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(href)) return;
            if (!isNavigableUrl(link.href)) return;

            scheduleNavigation(function () { return !event.defaultPrevented; });
        });

        document.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            var form = event.target;
            if (!(form instanceof HTMLFormElement) || !shouldTrackForm(form, event.submitter)) return;

            scheduleNavigation(function () { return !event.defaultPrevented; });
        });

        var nativeSubmit = HTMLFormElement.prototype.submit;
        HTMLFormElement.prototype.submit = function () {
            try {
                if (shouldTrackForm(this, null)) {
                    activeNavigation = true;
                    show(false, NAV_FAILSAFE_MS);
                }
            } catch (e) {}
            return nativeSubmit.apply(this, arguments);
        };

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                forceHide();
            } else {
                hideAfterMinDuration();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && isVisible()) {
                forceHide();
            }
        });

        window.AppLoader = {
            show: function () { activeNavigation = true; show(false, NAV_FAILSAFE_MS); },
            hide: forceHide,
        };
    })();
</script>

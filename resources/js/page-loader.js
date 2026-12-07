/**
 * Global page loader.
 *
 * Shows the branded spinner overlay (#app-loader, rendered by
 * <x-ui.page-loader />) on initial page load and while the browser leaves the
 * page: same-tab link navigation and real (non-AJAX) form submissions,
 * including `form.submit()` calls such as `onchange="this.form.submit()"`.
 *
 * NOTE: <x-ui.page-loader /> also bootstraps inline at the top of <body> so it
 * renders immediately on first paint and still works even when a developer has
 * not yet re-run `npm run build` after `git pull`. `loader.dataset.ready`
 * ensures listeners are never bound twice.
 */

const MIN_VISIBLE_MS = 220;
const FAILSAFE_TIMEOUT = 15000;

/** URL paths that stream a file or open a print view instead of a page. */
const NON_PAGE_PATH = /\/(export|import-template|template|pdf-view|print-view|print|download)(\/|$)/i;

function isNavigableUrl(rawUrl) {
    let url;

    try {
        url = new URL(rawUrl, window.location.href);
    } catch (error) {
        return false;
    }

    if (url.protocol !== "http:" && url.protocol !== "https:") {
        return false;
    }

    if (url.origin !== window.location.origin) {
        return false;
    }

    if (NON_PAGE_PATH.test(url.pathname)) {
        return false;
    }

    const samePage = url.pathname === window.location.pathname && url.search === window.location.search;

    return !(samePage && url.hash !== "");
}

function isOptedOut(element) {
    return !!(element && element.closest && element.closest("[data-no-loader]"));
}

function shouldTrackForm(form, submitter = null) {
    if (isOptedOut(form) || isOptedOut(submitter)) {
        return false;
    }

    const method = (submitter?.getAttribute("formmethod") || form.getAttribute("method") || "get").toLowerCase();
    if (method === "dialog") {
        return false;
    }

    const target = submitter?.getAttribute("formtarget") || form.getAttribute("target") || "";
    if (target !== "" && target !== "_self") {
        return false;
    }

    const action = submitter?.getAttribute("formaction") || form.getAttribute("action") || window.location.href;

    return isNavigableUrl(action.split("#")[0] || window.location.href);
}

export function initPageLoader() {
    const loader = document.getElementById("app-loader");

    if (!loader || loader.dataset.ready === "true") {
        return;
    }

    loader.dataset.ready = "true";

    let showTimer = null;
    let hideTimer = null;
    let failsafeTimer = null;
    let shownAt = 0;

    const isVisible = () => loader.classList.contains("is-visible");

    function show() {
        clearTimeout(showTimer);
        clearTimeout(hideTimer);
        clearTimeout(failsafeTimer);

        if (!isVisible()) {
            shownAt = Date.now();
        }

        loader.classList.add("is-visible");
        loader.setAttribute("aria-hidden", "false");

        failsafeTimer = setTimeout(hide, FAILSAFE_TIMEOUT);
    }

    function hide() {
        clearTimeout(showTimer);
        clearTimeout(hideTimer);
        clearTimeout(failsafeTimer);

        loader.classList.remove("is-visible", "is-boot");
        loader.setAttribute("aria-hidden", "true");
    }

    function hideAfterMinDuration() {
        const remaining = Math.max(0, MIN_VISIBLE_MS - (Date.now() - shownAt));
        clearTimeout(hideTimer);
        hideTimer = setTimeout(hide, remaining);
    }

    function schedule(stillLeaving) {
        clearTimeout(showTimer);
        showTimer = setTimeout(() => {
            if (stillLeaving()) {
                show();
            }
        }, 0);
    }

    document.addEventListener("click", (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target?.closest ? event.target.closest("a[href]") : null;
        if (!link || isOptedOut(link) || link.hasAttribute("download")) {
            return;
        }

        const target = link.getAttribute("target");
        if (target && target !== "_self") {
            return;
        }

        const href = link.getAttribute("href") || "";
        if (href === "" || href.charAt(0) === "#" || /^(mailto:|tel:|javascript:)/i.test(href)) {
            return;
        }

        if (!isNavigableUrl(link.href)) {
            return;
        }

        schedule(() => !event.defaultPrevented);
    });

    document.addEventListener("submit", (event) => {
        if (event.defaultPrevented) {
            return;
        }

        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !shouldTrackForm(form, event.submitter)) {
            return;
        }

        schedule(() => !event.defaultPrevented);
    });

    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function (...args) {
        try {
            if (shouldTrackForm(this)) {
                show();
            }
        } catch (error) {
            // Never let the loader break a submission.
        }

        return nativeSubmit.apply(this, args);
    };

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            hide();
        } else {
            hideAfterMinDuration();
        }
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && isVisible()) {
            hide();
        }
    });

    window.AppLoader = {
        show,
        hide,
    };
}

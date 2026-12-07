/**
 * Global page loader.
 *
 * Shows the branded spinner overlay (#app-loader, rendered by
 * <x-ui.page-loader />) while the browser leaves the page: same-tab link
 * navigation and real (non-AJAX) form submissions, including
 * `form.submit()` calls such as `onchange="this.form.submit()"` filters.
 *
 * Safety rules so it never gets in the way:
 *  - it only appears after SHOW_DELAY ms, so fast pages never flash it;
 *  - the decision is re-checked when the delay ends, so handlers that call
 *    `preventDefault()` (Alpine `@click.prevent`, `@submit.prevent`, confirm
 *    dialogs, fetch-based forms) never trigger it;
 *  - new-tab links/forms, downloads, exports, print/PDF views, hash links and
 *    other origins are ignored, as is anything marked `data-no-loader`;
 *  - it hides on bfcache restores (Back/Forward), on Escape, and after a
 *    failsafe timeout in case the browser never leaves (e.g. a download).
 */

const SHOW_DELAY = 250;
const FAILSAFE_TIMEOUT = 15000;

/** URL paths that stream a file or open a print view instead of a page. */
const NON_PAGE_PATH = /\/(export|template|pdf-view|print-view|print|download)(\/|$)/i;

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

    // A form submitted to the exact current URL (no hash) is still a reload.
    return isNavigableUrl(action.split("#")[0] || window.location.href);
}

export function initPageLoader() {
    const loader = document.getElementById("app-loader");

    if (!loader || loader.dataset.ready === "true") {
        return;
    }

    loader.dataset.ready = "true";

    let showTimer = null;
    let failsafeTimer = null;

    const isVisible = () => loader.classList.contains("is-visible");

    function show() {
        clearTimeout(showTimer);
        clearTimeout(failsafeTimer);

        loader.classList.add("is-visible");
        loader.setAttribute("aria-hidden", "false");

        failsafeTimer = setTimeout(hide, FAILSAFE_TIMEOUT);
    }

    function hide() {
        clearTimeout(showTimer);
        clearTimeout(failsafeTimer);

        loader.classList.remove("is-visible");
        loader.setAttribute("aria-hidden", "true");
    }

    function schedule(stillLeaving) {
        clearTimeout(showTimer);
        showTimer = setTimeout(() => {
            if (stillLeaving()) {
                show();
            }
        }, SHOW_DELAY);
    }

    // Same-tab link navigation.
    document.addEventListener("click", (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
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

    // Real form submissions (AJAX forms call preventDefault and are skipped).
    document.addEventListener("submit", (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !shouldTrackForm(form, event.submitter)) {
            return;
        }

        schedule(() => !event.defaultPrevented);
    });

    // Programmatic `form.submit()` does not fire a submit event.
    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function (...args) {
        try {
            if (shouldTrackForm(this)) {
                schedule(() => true);
            }
        } catch (error) {
            // Never let the loader break a submission.
        }

        return nativeSubmit.apply(this, args);
    };

    // Back/Forward cache restores the page exactly as it was left.
    window.addEventListener("pageshow", hide);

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

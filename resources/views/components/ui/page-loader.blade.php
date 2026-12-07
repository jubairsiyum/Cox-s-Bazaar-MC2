{{--
    Global page loader overlay.
    Driven by resources/js/page-loader.js: it appears (after a short delay, so fast
    pages never flash it) while the browser navigates to another page or submits a
    form, and hides again on bfcache restores, on Escape, or after a failsafe timeout.
    Opt out per link/form with the `data-no-loader` attribute.
--}}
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

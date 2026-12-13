const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
const onReady = (fn) => document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fn, { once: true }) : fn();

export function initReveal(root = document) {
  root.querySelectorAll('[data-stagger]').forEach((p) =>
    [...p.children].forEach((c, i) => { if (!c.style.getPropertyValue('--i')) c.style.setProperty('--i', i); }));
  const els = root.querySelectorAll('.rv:not(.in)');
  if (reduced() || !('IntersectionObserver' in window)) {
    els.forEach((e) => e.classList.add('in'));
  } else {
    const pending = new Set(els);
    const show = (el) => { el.classList.add('in'); pending.delete(el); io.unobserve(el); };
    const io = new IntersectionObserver((entries) => {
      for (const e of entries) if (e.isIntersecting || e.boundingClientRect.bottom < 0) show(e.target);
    }, { threshold: 0.1, rootMargin: '0px 0px -6% 0px' });
    els.forEach((e) => io.observe(e));

    // IO only reports state *changes*: a jump-scroll (End key, anchor, restored scroll) can skip elements.
    // Sweep: anything fully above the viewport is revealed (no one is watching it animate).
    let queued = false;
    const sweep = () => {
      queued = false;
      for (const el of pending) if (el.getBoundingClientRect().bottom < 0) show(el);
      if (!pending.size) removeEventListener('scroll', onScroll);
    };
    const onScroll = () => { if (!queued) { queued = true; requestAnimationFrame(sweep); } };
    addEventListener('scroll', onScroll, { passive: true });
  }
  document.documentElement.classList.add('motion-ready');
}

/* Theme/dark switch: circular reveal from clicked button with zero border flicker */
function resolveThemeOrigin(event) {
  const target = event?.currentTarget instanceof Element
    ? event.currentTarget
    : (event?.target instanceof Element
        ? event.target.closest('button, a, input, [role="button"]') || event.target
        : (document.activeElement instanceof Element && document.activeElement !== document.body
            ? document.activeElement
            : null));

  if (target) {
    const rect = target.getBoundingClientRect();
    if (rect.width > 0 && rect.height > 0) {
      return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
    }
  }

  if (typeof event?.clientX === 'number' && typeof event?.clientY === 'number' && (event.clientX || event.clientY)) {
    return { x: event.clientX, y: event.clientY };
  }

  return { x: window.innerWidth - 40, y: 40 };
}

let activeThemeTransition = null;

export function themeSwitch(apply, event = null, onAfter = null) {
  const root = document.documentElement;

  const runWithoutTransitions = (fn) => {
    root.classList.add('theme-no-transition');
    fn();
    void root.offsetHeight;
    requestAnimationFrame(() => root.classList.remove('theme-no-transition'));
  };

  if (reduced() || typeof document.startViewTransition !== 'function') {
    runWithoutTransitions(() => {
      apply();
      onAfter?.();
    });
    return;
  }

  if (activeThemeTransition) {
    try { activeThemeTransition.skipTransition(); } catch (e) {}
    activeThemeTransition = null;
  }

  const { x, y } = resolveThemeOrigin(event);
  const endRadius = Math.hypot(
    Math.max(x, window.innerWidth - x),
    Math.max(y, window.innerHeight - y)
  );
  // Solid 66% inner core covers endRadius completely when endSize = endRadius / 0.32
  const endSize = Math.ceil(endRadius / 0.32);

  root.classList.add('theme-transition', 'theme-no-transition');

  let transition;
  try {
    transition = document.startViewTransition(() => {
      apply();
    });
  } catch (e) {
    root.classList.remove('theme-transition', 'theme-no-transition');
    runWithoutTransitions(() => {
      apply();
      onAfter?.();
    });
    return;
  }

  activeThemeTransition = transition;

  transition.ready.then(() => {
    root.animate(
      [
        {
          maskSize: '0px 0px',
          maskPosition: `${x}px ${y}px`,
          webkitMaskSize: '0px 0px',
          webkitMaskPosition: `${x}px ${y}px`,
        },
        {
          maskSize: `${endSize}px ${endSize}px`,
          maskPosition: `${x - endSize / 2}px ${y - endSize / 2}px`,
          webkitMaskSize: `${endSize}px ${endSize}px`,
          webkitMaskPosition: `${x - endSize / 2}px ${y - endSize / 2}px`,
        },
      ],
      {
        duration: 900,
        easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
        fill: 'forwards',
        pseudoElement: '::view-transition-new(root)',
      }
    );
  }).catch(() => {});

  transition.finished.finally(() => {
    if (activeThemeTransition === transition) {
      activeThemeTransition = null;
    }
    root.classList.remove('theme-transition', 'theme-no-transition');
    onAfter?.();
  });

  return transition;
}

export function registerMotion(Alpine) {
  Alpine.directive('count', (el, { expression }, { evaluate, cleanup }) => {
    const to = Number(evaluate(expression));
    if (!Number.isFinite(to)) return;
    const dec = Number(el.dataset.decimals || 0);
    const lang = el.dataset.locale || (document.documentElement.lang === 'bn' ? 'bn-BD' : undefined);
    const fmt = new Intl.NumberFormat(lang, { minimumFractionDigits: dec, maximumFractionDigits: dec });
    const pre = el.dataset.prefix || '', suf = el.dataset.suffix || '', dur = Number(el.dataset.duration || 1400);
    let last = '';
    const set = (v) => { const s = pre + fmt.format(v) + suf; if (s !== last) { el.textContent = s; last = s; } };
    if (reduced()) return set(to);
    set(0);
    let raf = 0, timer = 0, io;
    const run = () => {
      const host = el.closest('.rv');
      const i = host ? parseFloat(getComputedStyle(host).getPropertyValue('--i')) || 0 : 0;
      timer = setTimeout(() => {
        const t0 = performance.now();
        const tick = (now) => { const p = Math.min((now - t0) / dur, 1); set(to * (p === 1 ? 1 : 1 - 2 ** (-10 * p))); if (p < 1) raf = requestAnimationFrame(tick); };
        raf = requestAnimationFrame(tick);
      }, 250 + Math.min(i, 10) * 70);
    };
    if ('IntersectionObserver' in window) { io = new IntersectionObserver(([e]) => { if (e.isIntersecting) { io.disconnect(); run(); } }, { threshold: 0.2 }); io.observe(el); } else run();
    cleanup(() => { cancelAnimationFrame(raf); clearTimeout(timer); io && io.disconnect(); });
  });
}
export const startMotion = () => onReady(() => initReveal());

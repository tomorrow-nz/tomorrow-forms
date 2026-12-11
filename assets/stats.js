const VIEW = 'view';
const START = 'start';
const PAGE = 'page';

const sent = new Set();
const tracked = new WeakSet();

/**
 * Send one stats event to the form's endpoint, at most once per page load for each form key, without holding up the page
 */
export const report = (form, metric, page) => {
    const endpoint = form.dataset?.stats;
    const id = [form.dataset?.key, metric, page ?? ''].join(':');

    if (!endpoint || sent.has(id)) {
        return false;
    }

    sent.add(id);

    const body = new URLSearchParams({ metric });

    if (page !== undefined) {
        body.set(PAGE, String(page));
    }

    if (!globalThis.navigator?.sendBeacon?.(endpoint, body)) {
        globalThis.fetch?.(endpoint, { method: 'POST', body, keepalive: true })?.catch(() => {});
    }

    return true;
};

const watchView = (form) => {
    if (typeof globalThis.IntersectionObserver !== 'function') {
        report(form, VIEW);

        return;
    }

    const observer = new globalThis.IntersectionObserver((entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) {
            return;
        }

        observer.disconnect();
        report(form, VIEW);
    });

    observer.observe(form);
};

// The first page is where every visitor starts, so only later pages are worth a counter.
const onPageChanged = (form, event) => {
    const page = event.detail?.page;

    if (Number.isInteger(page) && page > 0) {
        report(form, PAGE, page);
    }
};

/**
 * Count a rendered form's view, first input and pages reached; forms.js loads this for forms that carry data-stats
 */
export const trackForm = (form) => {
    if (!form.dataset?.stats || tracked.has(form)) {
        return;
    }

    tracked.add(form);
    watchView(form);

    form.addEventListener('input', () => report(form, START));
    form.addEventListener('change', () => report(form, START));
    form.addEventListener('af:page-changed', (event) => onPageChanged(form, event));
};

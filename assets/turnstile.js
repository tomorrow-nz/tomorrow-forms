const FORM = 'form[data-turnstile-site-key]';
const API_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
const API_READY = 'tomorrowFormsTurnstileReady';
const TOKEN_NAME = 'cf-turnstile-response';
const CONTAINER_CLASS = 'af-turnstile';
const SUBMIT = '.af-submit';
const MESSAGES = '.af-messages';
const FORM_ERROR_CLASSES = ['af-form-error', 'acf-notice', '-error'];
const FALLBACK_ERROR = 'The security check could not be completed. Please try again.';
const WIRED = 'tomorrowFormsTurnstile';

const widgets = new WeakMap();

let api = null;

/**
 * Cloudflare's script, loaded once on first interaction with a protected form, and one widget per form
 * that runs only when the form is sent and shows itself only if the visitor has to interact
 */

const loadApi = () => {
    api ??= new Promise((resolve, reject) => {
        if (window.turnstile?.render) {
            resolve(window.turnstile);
            return;
        }

        const script = document.createElement('script');

        window[API_READY] = () => resolve(window.turnstile);

        script.src = `${API_URL}?render=explicit&onload=${API_READY}`;
        script.async = true;
        script.onerror = () => {
            api = null;
            script.remove();
            reject(new Error('Turnstile could not be loaded'));
        };

        document.head.append(script);
    });

    return api;
};

const placeContainer = (form, container) => {
    const submit = form.querySelector(SUBMIT);

    if (submit) {
        submit.before(container);
        return;
    }

    form.append(container);
};

const settle = (widget, outcome, value) => {
    widget.pending?.[outcome](value);
    widget.pending = null;
};

const fail = (widget, reason) => settle(widget, 'reject', new Error(`Turnstile ${reason}`));

const renderWidget = (form, turnstile) => {
    const container = document.createElement('div');
    const widget = { id: null, pending: null, spent: false, turnstile };

    container.className = CONTAINER_CLASS;
    placeContainer(form, container);

    widget.id = turnstile.render(container, {
        sitekey: form.dataset.turnstileSiteKey,
        execution: 'execute',
        appearance: 'interaction-only',
        retry: 'never',
        'response-field': false,
        callback: (token) => settle(widget, 'resolve', token),
        // Returning true tells Turnstile the error is handled, so it does not throw.
        'error-callback': () => {
            fail(widget, 'reported an error');
            return true;
        },
        'timeout-callback': () => fail(widget, 'challenge timed out'),
        'unsupported-callback': () => fail(widget, 'is not supported in this browser'),
    });

    return widget;
};

const prepare = async (form) => {
    const turnstile = await loadApi();

    if (!widgets.has(form)) {
        widgets.set(form, renderWidget(form, turnstile));
    }

    return widgets.get(form);
};

const reset = (widget) => {
    widget.turnstile.reset(widget.id);
    widget.spent = false;
};

/**
 * Token request for one submission; a token is single use, so a widget that already gave one is reset first
 */

const requestToken = async (form) => {
    const widget = await prepare(form);

    return new Promise((resolve, reject) => {
        widget.pending = { resolve, reject };

        if (widget.spent) {
            reset(widget);
        }

        widget.spent = true;
        widget.turnstile.execute(widget.id);
    });
};

const showFailure = (form) => {
    const region = form.querySelector(MESSAGES);

    if (!region || region.childElementCount) {
        return;
    }

    const paragraph = document.createElement('p');

    paragraph.classList.add(...FORM_ERROR_CLASSES);
    paragraph.textContent = form.dataset.turnstileError || FALLBACK_ERROR;

    region.replaceChildren(paragraph);
};

const appendToken = async (form, formData) => {
    try {
        formData.set(TOKEN_NAME, await requestToken(form));
    } catch (error) {
        // Deferred so the message lands after forms.js has unlocked the form and cleared its own.
        setTimeout(() => showFailure(form));

        throw error;
    }
};

/**
 * Document-level wiring, so forms added to the page after load are covered too
 */

const protectedForm = (event) => event.target?.closest?.(FORM) ?? null;

const onInteraction = (event) => {
    const form = protectedForm(event);

    if (form) {
        prepare(form).catch(() => {});
    }
};

const onBeforeSubmit = (event) => {
    const form = protectedForm(event);

    if (!form || event.defaultPrevented || typeof event.detail?.waitUntil !== 'function') {
        return;
    }

    event.detail.waitUntil(appendToken(form, event.detail.formData));
};

const onError = (event) => {
    const widget = widgets.get(protectedForm(event));

    if (widget?.spent) {
        reset(widget);
    }
};

// forms.js imports this module for late-added forms, possibly under another address than the enqueued one.
const wire = () => {
    if (window[WIRED]) {
        return;
    }

    window[WIRED] = true;

    document.addEventListener('focusin', onInteraction);
    document.addEventListener('pointerdown', onInteraction);
    document.addEventListener('af:before-submit', onBeforeSubmit);
    document.addEventListener('af:error', onError);
};

wire();

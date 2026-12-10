const FORM = 'form[data-recaptcha-site-key]';
const API_URL = 'https://www.google.com/recaptcha/api.js';
const API_READY = 'tomorrowFormsRecaptchaReady';
const TOKEN_NAME = 'g-recaptcha-response';
const CONTAINER_CLASS = 'af-recaptcha-container';
const CHALLENGE_FRAME = 'iframe[src*="recaptcha"][src*="bframe"]';
const DISMISS_GRACE = 1000;
const MESSAGES = '.af-messages';
const FORM_ERROR_CLASSES = ['af-form-error', 'acf-notice', '-error'];
const FALLBACK_ERROR = 'The captcha could not be completed. Please try again.';
const WIRED = 'tomorrowFormsRecaptcha';

const widgets = new WeakMap();

let api = null;

/**
 * Google's script, loaded once on first interaction with a protected form, and one invisible widget per form
 */

const loadApi = () => {
    api ??= new Promise((resolve, reject) => {
        if (window.grecaptcha?.render) {
            resolve(window.grecaptcha);
            return;
        }

        const script = document.createElement('script');

        window[API_READY] = () => resolve(window.grecaptcha);

        script.src = `${API_URL}?render=explicit&onload=${API_READY}`;
        script.async = true;
        script.onerror = () => {
            api = null;
            script.remove();
            reject(new Error('reCAPTCHA could not be loaded'));
        };

        document.head.append(script);
    });

    return api;
};

const renderWidget = (form, grecaptcha) => {
    const container = document.createElement('div');
    const widget = { id: null, pending: null };

    container.className = CONTAINER_CLASS;
    form.append(container);

    widget.id = grecaptcha.render(container, {
        sitekey: form.dataset.recaptchaSiteKey,
        size: 'invisible',
        callback: (token) => widget.pending?.resolve(token),
        'error-callback': () => widget.pending?.reject(new Error('reCAPTCHA reported an error')),
    });

    return widget;
};

const prepare = async (form) => {
    const grecaptcha = await loadApi();

    if (!widgets.has(form)) {
        widgets.set(form, renderWidget(form, grecaptcha));
    }

    return { grecaptcha, widget: widgets.get(form) };
};

/**
 * Token request for one submission, given up when the visitor closes Google's challenge
 */

const challengeOpen = () =>
    [...document.querySelectorAll(CHALLENGE_FRAME)].some((frame) => getComputedStyle(frame).visibility !== 'hidden');

// Google has no callback for a closed challenge, so its overlay being hidden again is the only signal.
const watchDismissal = (dismiss) => {
    let opened = false;
    let timer = null;

    const observer = new MutationObserver(() => {
        if (challengeOpen()) {
            opened = true;
            clearTimeout(timer);
            timer = null;
            return;
        }

        if (opened && !timer) {
            timer = setTimeout(dismiss, DISMISS_GRACE);
        }
    });

    observer.observe(document.body, { attributes: true, attributeFilter: ['style'], childList: true, subtree: true });

    return () => {
        observer.disconnect();
        clearTimeout(timer);
    };
};

const requestToken = async (form) => {
    const { grecaptcha, widget } = await prepare(form);
    let stopWatching = () => {};

    try {
        return await new Promise((resolve, reject) => {
            widget.pending = { resolve, reject };
            stopWatching = watchDismissal(() => reject(new Error('reCAPTCHA challenge was closed')));

            grecaptcha.reset(widget.id);
            grecaptcha.execute(widget.id);
        });
    } finally {
        widget.pending = null;
        stopWatching();
    }
};

const showFailure = (form) => {
    const region = form.querySelector(MESSAGES);

    if (!region || region.childElementCount) {
        return;
    }

    const paragraph = document.createElement('p');

    paragraph.classList.add(...FORM_ERROR_CLASSES);
    paragraph.textContent = form.dataset.recaptchaError || FALLBACK_ERROR;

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

// forms.js imports this module for late-added forms, possibly under another address than the enqueued one.
const wire = () => {
    if (window[WIRED]) {
        return;
    }

    window[WIRED] = true;

    document.addEventListener('focusin', onInteraction);
    document.addEventListener('pointerdown', onInteraction);
    document.addEventListener('af:before-submit', onBeforeSubmit);
};

wire();

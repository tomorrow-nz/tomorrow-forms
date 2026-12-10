import assert from 'node:assert/strict';
import { test } from 'node:test';

const ACTION = '/wp-json/tomorrow/v1/forms/form_contact';
const RECAPTCHA_MODULE = new URL('../../assets/recaptcha.js', import.meta.url).href;
const SUBMITTING_CLASS = 'af-submitting';

const listeners = {};
const requests = [];

class FakeFormData {
    values = new Map();

    set(name, value) {
        this.values.set(name, value);
    }

    get(name) {
        return this.values.get(name) ?? null;
    }
}

let widget = null;

globalThis.window = globalThis;
globalThis.FormData = FakeFormData;
globalThis.MutationObserver = class {
    observe() {}

    disconnect() {}
};
globalThis.grecaptcha = {
    render: (container, options) => {
        widget = options;

        return 1;
    },
    reset: () => {},
    execute: () => widget.callback('token-from-google'),
};
globalThis.fetch = async (url, request) => {
    requests.push({ url, request });

    return { ok: true, status: 200, json: async () => ({ type: 'none' }) };
};
globalThis.document = {
    readyState: 'complete',
    body: {},
    addEventListener: (type, listener) => {
        (listeners[type] ??= []).push(listener);
    },
    createElement: () => ({}),
    querySelectorAll: () => [],
};

await import('../../assets/forms.js');

const dispatch = (type, event) => (listeners[type] ?? []).forEach((listener) => listener(event));

const lateForm = (dataset = {}) => {
    const classes = new Set();

    const form = {
        dataset,
        classList: {
            contains: (name) => classes.has(name),
            toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)),
        },
        append: () => {},
        closest: (selector) => (selector.includes('data-recaptcha') && !dataset.recaptchaSiteKey ? null : form),
        getAttribute: () => ACTION,
        setAttribute: () => {},
        querySelector: () => null,
        querySelectorAll: () => [],
        dispatchEvent: (event) => {
            Object.defineProperty(event, 'target', { value: form });
            dispatch(event.type, event);

            return !event.defaultPrevented;
        },
    };

    return form;
};

const submitEvent = (form, defaultPrevented = false) => ({
    target: form,
    defaultPrevented,
    preventDefault() {
        this.defaultPrevented = true;
    },
});

const submit = async (form, event = submitEvent(form)) => {
    dispatch('submit', event);

    await new Promise((resolve) => setTimeout(resolve, 20));

    return event;
};

test('a submit the theme already cancelled is left alone', async () => {
    requests.length = 0;

    const form = lateForm();

    await submit(form, submitEvent(form, true));

    assert.equal(requests.length, 0);
    assert.equal(form.classList.contains(SUBMITTING_CLASS), false);
});

test('a form added after load is intercepted and sent to its action', async () => {
    requests.length = 0;

    const form = lateForm();
    const event = await submit(form);

    assert.equal(event.defaultPrevented, true);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, ACTION);
    assert.equal(requests[0].request.method, 'POST');
    assert.ok(requests[0].request.body instanceof FakeFormData);
    assert.equal(form.classList.contains(SUBMITTING_CLASS), false);
});

test('a second submit while the first is in flight sends nothing more', async () => {
    requests.length = 0;

    const form = lateForm();

    dispatch('submit', submitEvent(form));
    dispatch('submit', submitEvent(form));

    await submit(form);

    assert.equal(requests.length, 1);
});

test('a module address outside the plugin is never imported', async () => {
    requests.length = 0;

    const form = lateForm({
        recaptchaSiteKey: 'site-key',
        recaptchaModule: 'data:text/javascript,globalThis.hijacked = true',
    });

    await submit(form);

    assert.equal(globalThis.hijacked, undefined);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].request.body.get('g-recaptcha-response'), null);
});

test('the first protected form, added after load, brings its reCAPTCHA module and sends a token', async () => {
    requests.length = 0;

    assert.equal(listeners['af:before-submit'], undefined);

    const form = lateForm({ recaptchaSiteKey: 'site-key', recaptchaModule: RECAPTCHA_MODULE });

    await submit(form);

    assert.equal(listeners['af:before-submit'].length, 1);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].request.body.get('g-recaptcha-response'), 'token-from-google');
});

test('a reCAPTCHA module evaluated a second time does not wire itself twice', async () => {
    requests.length = 0;

    await import(`${RECAPTCHA_MODULE}?again`);

    const form = lateForm({ recaptchaSiteKey: 'site-key', recaptchaModule: RECAPTCHA_MODULE });

    await submit(form);

    assert.equal(listeners['af:before-submit'].length, 1);
    assert.equal(requests.length, 1);
});

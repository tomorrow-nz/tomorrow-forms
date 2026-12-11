import assert from 'node:assert/strict';
import { test } from 'node:test';

const ACTION = '/wp-json/tomorrow/v1/forms/form_contact';
const TURNSTILE_MODULE = new URL('../../assets/turnstile.js', import.meta.url).href;
const RECAPTCHA_MODULE = new URL('../../assets/recaptcha.js', import.meta.url).href;
const WIDGET_ID = 'widget-1';

const listeners = {};
const requests = [];
const calls = [];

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
let challenge = 'pass';
let reply = { ok: true, status: 200, body: { type: 'none' } };

globalThis.window = globalThis;
globalThis.FormData = FakeFormData;
globalThis.MutationObserver = class {
    observe() {}

    disconnect() {}
};
globalThis.turnstile = {
    render: (container, options) => {
        widget = options;
        calls.push('render');

        return WIDGET_ID;
    },
    reset: (id) => calls.push(`reset:${id}`),
    execute: (id) => {
        calls.push(`execute:${id}`);

        if (challenge === 'pass') {
            widget.callback('token-from-cloudflare');
            return;
        }

        widget['error-callback']('300030');
    },
};
globalThis.grecaptcha = {
    render: (container, options) => {
        globalThis.grecaptchaWidget = options;

        return 1;
    },
    reset: () => {},
    execute: () => globalThis.grecaptchaWidget.callback('token-from-google'),
};
globalThis.fetch = async (url, request) => {
    requests.push({ url, request });

    return { ok: reply.ok, status: reply.status, json: async () => reply.body };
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

const camelCase = (attribute) => attribute.replace(/-([a-z])/g, (match, letter) => letter.toUpperCase());

const protectedForm = (dataset = {}) => {
    const classes = new Set();

    const form = {
        dataset: { turnstileSiteKey: 'site-key', turnstileModule: TURNSTILE_MODULE, validation: 'bar', ...dataset },
        classList: {
            contains: (name) => classes.has(name),
            toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)),
        },
        append: () => {},
        closest: (selector) => {
            const attribute = selector.match(/\[data-([a-z-]+)\]/)?.[1];

            return !attribute || form.dataset[camelCase(attribute)] ? form : null;
        },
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

const submit = async (form) => {
    dispatch('submit', {
        target: form,
        defaultPrevented: false,
        preventDefault() {
            this.defaultPrevented = true;
        },
    });

    await new Promise((resolve) => setTimeout(resolve, 20));
};

const reset = () => {
    requests.length = 0;
    calls.length = 0;
    challenge = 'pass';
    reply = { ok: true, status: 200, body: { type: 'none' } };
};

test('a protected form added after load brings the Turnstile module and sends its token', async () => {
    reset();

    const form = protectedForm();

    await submit(form);

    assert.equal(listeners['af:before-submit'].length, 1);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].request.body.get('cf-turnstile-response'), 'token-from-cloudflare');
    assert.deepEqual(calls, ['render', `execute:${WIDGET_ID}`]);
});

test('the widget runs only when the form is sent and shows only to ask the visitor something', async () => {
    assert.equal(widget.sitekey, 'site-key');
    assert.equal(widget.execution, 'execute');
    assert.equal(widget.appearance, 'interaction-only');
    assert.equal(widget['response-field'], false);
});

test('a spent token is never sent twice', async () => {
    reset();

    const form = protectedForm();

    await submit(form);
    await submit(form);

    assert.equal(requests.length, 2);
    assert.deepEqual(calls, ['render', `execute:${WIDGET_ID}`, `reset:${WIDGET_ID}`, `execute:${WIDGET_ID}`]);
});

test('a failed submit resets the widget', async () => {
    reset();

    reply = { ok: false, status: 422, body: { errors: { fields: {}, form: ['The security check failed. Please try again.'] } } };

    const form = protectedForm();

    await submit(form);

    assert.equal(requests.length, 1);
    assert.deepEqual(calls, ['render', `execute:${WIDGET_ID}`, `reset:${WIDGET_ID}`]);
});

test('a challenge that errors sends nothing and resets the widget', async () => {
    reset();

    challenge = 'fail';

    const form = protectedForm();

    await submit(form);

    assert.equal(requests.length, 0);
    assert.deepEqual(calls, ['render', `execute:${WIDGET_ID}`, `reset:${WIDGET_ID}`]);
});

test('a form protected by both captchas sends both tokens', async () => {
    reset();

    const form = protectedForm({ recaptchaSiteKey: 'google-key', recaptchaModule: RECAPTCHA_MODULE });

    await submit(form);

    assert.equal(requests.length, 1);
    assert.equal(requests[0].request.body.get('cf-turnstile-response'), 'token-from-cloudflare');
    assert.equal(requests[0].request.body.get('g-recaptcha-response'), 'token-from-google');
});

test('a Turnstile module evaluated a second time does not wire itself twice', async () => {
    reset();

    await import(`${TURNSTILE_MODULE}?again`);

    await submit(protectedForm());

    assert.equal(listeners['af:error'].length, 1);
    assert.equal(requests.length, 1);
    assert.equal(calls.filter((call) => call.startsWith('execute')).length, 1);
});

import assert from 'node:assert/strict';
import { test } from 'node:test';

const ACTION = '/wp-json/tomorrow/v1/forms/form_quote';

const listeners = {};
const requests = [];
let answer = () => ({ ok: true, status: 200, body: { valid: true } });

class FakeFormData {
    pairs = [];

    constructor(form) {
        this.pairs = form ? form.values() : [];
    }

    append(name, value) {
        this.pairs.push([name, value]);
    }

    entries() {
        return this.pairs;
    }

    get(name) {
        return this.pairs.find(([key]) => key === name)?.[1] ?? null;
    }
}

globalThis.window = globalThis;
globalThis.FormData = FakeFormData;
globalThis.CSS = { escape: (value) => value };
globalThis.fetch = async (url, request) => {
    requests.push({ url, body: request.body });

    const { ok, status, body } = answer(url);

    return { ok, status, json: async () => body };
};
globalThis.document = {
    readyState: 'complete',
    addEventListener: (type, listener) => {
        (listeners[type] ??= []).push(listener);
    },
    createElement: () => element(),
    querySelectorAll: () => [],
};

const { refreshCalculated, setupForm } = await import('../../assets/forms.js');

const dispatch = (type, event) => (listeners[type] ?? []).forEach((listener) => listener(event));

const settle = () => new Promise((resolve) => setTimeout(resolve, 20));

function element(found = {}, extra = {}) {
    const classes = new Set(extra.classes ?? []);
    const attributes = {};

    return {
        dataset: {},
        hidden: false,
        disabled: false,
        textContent: '',
        classList: {
            add: (...names) => names.forEach((name) => classes.add(name)),
            remove: (...names) => names.forEach((name) => classes.delete(name)),
            contains: (name) => classes.has(name),
            toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)),
        },
        setAttribute: (name, value) => {
            attributes[name] = value;
        },
        getAttribute: (name) => attributes[name] ?? null,
        removeAttribute: (name) => delete attributes[name],
        querySelector: (selector) => (typeof found === 'function' ? found(selector) : found[selector])?.[0] ?? null,
        querySelectorAll: (selector) => (typeof found === 'function' ? found(selector) : found[selector]) ?? [],
        replaceChildren(...children) {
            this.children = children;
        },
        focus() {
            document.focused = this;
        },
        getBoundingClientRect: () => ({ top: extra.top ?? 0 }),
        scrollIntoView() {
            this.scrolled = true;
        },
        closest: () => null,
        ...extra,
    };
}

const field = (key, type, page, input = {}) => {
    const control = element({}, { type: 'text', value: '', checkValidity: () => true, ...input });
    const error = element();
    const content = element();
    const wrapper = element({
        'input, select, textarea': type === 'calculated' ? [] : [control],
        'input, select, textarea, button': type === 'calculated' ? [] : [control],
        '.af-field-error': [error],
        '.af-calculated-content': [content],
    });

    Object.assign(wrapper.dataset, { key, type, name: key.replace('field_', '') }, page === null ? {} : { page: String(page) });
    control.closest = () => wrapper;

    return Object.assign(wrapper, { control, error, content });
};

const quoteForm = () => {
    const fields = [
        field('field_intro', 'text', null),
        field('field_name', 'text', 0),
        field('field_plan', 'file', 0, { type: 'file', checkValidity: () => true, validationMessage: 'Please select a file.' }),
        field('field_email', 'email', 1),
        field('field_total', 'calculated', 1),
    ];
    const steps = [0, 1].map((index) => Object.assign(element(), { dataset: { index: String(index) } }));
    const nav = element({}, { hidden: true });
    const messages = element();
    const previous = element({}, { hidden: true });
    const next = element({}, { hidden: true });
    const submitButton = element();

    const form = element(
        (selector) => {
            if (selector.startsWith('.af-field[data-key="')) {
                return fields.filter((item) => selector.includes(`"${item.dataset.key}"`));
            }

            return {
                '.af-field': fields,
                '.af-field[data-page]': fields.filter((item) => 'page' in item.dataset),
                '.af-field[data-type="calculated"]': fields.filter((item) => item.dataset.type === 'calculated'),
                '.af-field.af-field-invalid': fields.filter((item) => item.classList.contains('af-field-invalid')),
                '.af-page-wrap': [nav],
                '.af-page-wrap .af-page-button': steps,
                '.af-messages': [messages],
                '.af-previous-button': [previous],
                '.af-next-button': [next],
                '.af-submit-button': [submitButton],
                '[type="submit"]': [submitButton],
            }[selector];
        },
        {
            values: () => [
                ['_args', 'token'],
                ['acf[field_name]', fields[1].control.value],
                ['acf[field_plan]', { name: 'plan.pdf' }],
            ],
            dispatchEvent: (event) => {
                (form.events ??= []).push(event);

                return true;
            },
        }
    );

    form.setAttribute('action', ACTION);
    form.closest = () => form;

    return Object.assign(form, { fields, steps, nav, messages, previous, next, submitButton });
};

const click = async (form, button, selector) => {
    dispatch('click', { target: { closest: (asked) => (asked === selector ? button : asked === 'form.af-form' ? form : null) } });

    await settle();
};

const shown = (form) => form.fields.filter((item) => !item.hidden).map((item) => item.dataset.key);

globalThis.CustomEvent = class {
    constructor(type, options) {
        Object.assign(this, { type }, options);
    }
};

test('the first page shows with its steps, and the other pages keep their values in the post', async () => {
    const form = quoteForm();

    setupForm(form);
    await settle();

    assert.deepEqual(shown(form), ['field_intro', 'field_name', 'field_plan']);
    assert.equal(form.nav.hidden, false);
    assert.equal(form.previous.hidden, false);
    assert.equal(form.previous.disabled, true);
    assert.equal(form.next.hidden, false);
    assert.equal(form.submitButton.hidden, true);
    assert.equal(form.steps[0].getAttribute('aria-current'), 'step');
    assert.equal(form.steps[1].disabled, true);
    assert.equal(form.fields[3].control.disabled, false);
});

test('Next asks the server about this page, without files, and turns the page when it passes', async () => {
    const form = quoteForm();

    setupForm(form);
    await settle();
    requests.length = 0;

    await click(form, form.next, '.af-next-button');

    assert.equal(requests[0].url, `${ACTION}/validate`);
    assert.equal(requests[0].body.get('_page'), '0');
    assert.equal(requests[0].body.get('_args'), 'token');
    assert.equal(requests[0].body.get('acf[field_plan]'), null);
    assert.deepEqual(shown(form), ['field_intro', 'field_email', 'field_total']);
    assert.equal(form.next.hidden, true);
    assert.equal(form.submitButton.hidden, false);
    assert.equal(form.steps[1].classList.contains('current'), true);
    assert.deepEqual(form.events.at(-1).detail, { page: 1, previous: 0 });
    assert.equal(document.focused, form.fields[3].control);
});

test('turning the page brings the top of the form back into view', async () => {
    const form = quoteForm();

    form.getBoundingClientRect = () => ({ top: -300 });

    setupForm(form);
    await settle();
    await click(form, form.next, '.af-next-button');

    assert.equal(form.scrolled, true);
});

test('a page that does not validate stays put and shows its errors', async () => {
    const form = quoteForm();

    setupForm(form);
    await settle();

    answer = () => ({ ok: false, status: 422, body: { errors: { fields: { field_name: 'Name is required' }, form: [] } } });

    await click(form, form.next, '.af-next-button');

    answer = () => ({ ok: true, status: 200, body: { valid: true } });

    assert.deepEqual(shown(form), ['field_intro', 'field_name', 'field_plan']);
    assert.equal(form.fields[1].error.textContent, 'Name is required');
    assert.equal(form.fields[1].classList.contains('af-field-invalid'), true);
});

test('a required file field is checked in the browser', async () => {
    const form = quoteForm();

    form.fields[2].control.checkValidity = () => false;

    setupForm(form);
    await settle();
    await click(form, form.next, '.af-next-button');

    assert.deepEqual(shown(form), ['field_intro', 'field_name', 'field_plan']);
    assert.equal(form.fields[2].error.textContent, 'Please select a file.');
});

test('an error on another page turns back to it on submit', async () => {
    const form = quoteForm();

    setupForm(form);
    await settle();
    await click(form, form.next, '.af-next-button');

    answer = () => ({ ok: false, status: 422, body: { errors: { fields: { field_name: 'Name is required' }, form: [] } } });

    dispatch('submit', { target: form, defaultPrevented: false, preventDefault() {} });
    await settle();

    answer = () => ({ ok: true, status: 200, body: { valid: true } });

    assert.equal(requests.at(-1).url, ACTION);
    assert.deepEqual(shown(form), ['field_intro', 'field_name', 'field_plan']);
});

test('submitting from an earlier page means Next', async () => {
    const form = quoteForm();

    setupForm(form);
    await settle();
    requests.length = 0;

    dispatch('submit', { target: form, defaultPrevented: false, preventDefault() {} });
    await settle();

    assert.deepEqual(requests.map((request) => request.url), [`${ACTION}/validate`]);
    assert.deepEqual(shown(form), ['field_intro', 'field_email', 'field_total']);
});

test('calculated fields show what the server works out', async () => {
    const form = quoteForm();

    answer = () => ({ ok: true, status: 200, body: { values: { field_total: '<strong>$8</strong>' } } });
    requests.length = 0;

    await refreshCalculated(form);

    answer = () => ({ ok: true, status: 200, body: { valid: true } });

    assert.equal(requests[0].url, `${ACTION}/calculate`);
    assert.equal(form.fields[4].content.innerHTML, '<strong>$8</strong>');
    assert.equal(form.fields[4].classList.contains('af-calculating'), false);
    assert.deepEqual(form.events.at(-1).detail.key, 'field_total');
});

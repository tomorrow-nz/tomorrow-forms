import assert from 'node:assert/strict';
import { test } from 'node:test';

const DRAFTS_MODULE = new URL('../../assets/drafts.js', import.meta.url).href;
const KEY = 'tomorrow-forms-draft:form_enrol:/enrol/';

const items = new Map();

globalThis.window = globalThis;
globalThis.location = { pathname: '/enrol/' };
globalThis.localStorage = {
    get length() {
        return items.size;
    },
    key: (index) => [...items.keys()][index] ?? null,
    getItem: (key) => items.get(key) ?? null,
    setItem: (key, value) => items.set(key, String(value)),
    removeItem: (key) => items.delete(key),
};
globalThis.document = {
    readyState: 'complete',
    addEventListener: () => {},
    createElement: () => ({ setAttribute: () => {}, addEventListener: () => {}, append: () => {} }),
    querySelectorAll: () => [],
};

const { setupForm } = await import('../../assets/forms.js');

const enrolForm = (dataset) => {
    const control = {
        name: 'acf[field_name]',
        type: 'text',
        value: '',
        closest: () => null,
        getAttribute: () => null,
        dispatchEvent: () => true,
    };
    const fields = { before: (notice) => (form.notice = notice) };
    const form = {
        control,
        notice: null,
        dataset: { key: 'form_enrol', ...dataset },
        querySelector: (selector) => (selector === '.af-fields' ? fields : null),
        querySelectorAll: (selector) => (selector === 'input, select, textarea' ? [control] : []),
        addEventListener: () => {},
        dispatchEvent: () => true,
    };

    return form;
};

const saveDraft = () => {
    const now = Date.now();

    items.set(KEY, JSON.stringify({ saved: now, expires: now + 60000, page: 0, reached: 0, rows: {}, values: { 'acf[field_name]': 'Ana' } }));
};

const settle = () => new Promise((resolve) => setTimeout(resolve, 20));

test('a form without the setting never loads drafts', async () => {
    saveDraft();

    const form = enrolForm({});

    setupForm(form);
    await settle();

    assert.equal(form.control.value, '');
    assert.equal(form.notice, null);
});

test('a drafts module outside the plugin is never imported', async () => {
    saveDraft();

    const form = enrolForm({ draftsModule: 'data:text/javascript,export const setupDrafts = () => { globalThis.hijacked = true; }' });

    setupForm(form);
    await settle();

    assert.equal(globalThis.hijacked, undefined);
    assert.equal(form.control.value, '');
});

test('a form with the setting loads its draft through the drafts module', async () => {
    saveDraft();

    const form = enrolForm({ draftsModule: DRAFTS_MODULE });

    setupForm(form);
    await settle();

    assert.equal(form.control.value, 'Ana');
    assert.notEqual(form.notice, null);
});

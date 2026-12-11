import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';

const DAY = 24 * 60 * 60 * 1000;
const KEY = 'tomorrow-forms-draft:form_enrol:/enrol/';

class FakeStorage {
    items = new Map();

    get length() {
        return this.items.size;
    }

    key(index) {
        return [...this.items.keys()][index] ?? null;
    }

    getItem(key) {
        return this.items.get(key) ?? null;
    }

    setItem(key, value) {
        this.items.set(key, String(value));
    }

    removeItem(key) {
        this.items.delete(key);
    }
}

const matchesSimple = (node, simple) => {
    if (simple === '*') {
        return true;
    }

    if (simple.startsWith('.')) {
        return simple.slice(1).split('.').every((name) => node.className.split(' ').includes(name));
    }

    if (simple === '[hidden]') {
        return node.hidden === true;
    }

    return node.tagName === simple.toUpperCase();
};

const matchesChain = (node, parts) => {
    if (!matchesSimple(node, parts.at(-1))) {
        return false;
    }

    if (parts.length === 1) {
        return true;
    }

    for (let up = node.parentElement; up; up = up.parentElement) {
        if (matchesChain(up, parts.slice(0, -1))) {
            return true;
        }
    }

    return false;
};

class FakeElement {
    constructor(tag, props = {}, children = []) {
        this.tagName = tag.toUpperCase();
        this.className = '';
        this.dataset = {};
        this.attributes = {};
        this.children = [];
        this.parentElement = null;
        this.listeners = {};
        this.textContent = '';
        Object.assign(this, props);
        this.append(...children);
    }

    matches(selector) {
        return selector.split(',').some((part) => matchesChain(this, part.trim().split(/\s+/)));
    }

    closest(selector) {
        for (let node = this; node; node = node.parentElement) {
            if (node.matches(selector)) {
                return node;
            }
        }

        return null;
    }

    descendants() {
        return this.children.flatMap((child) => [child, ...child.descendants()]);
    }

    querySelectorAll(selector) {
        return this.descendants().filter((node) => node.matches(selector));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    append(...nodes) {
        nodes.forEach((node) => {
            node.remove();
            node.parentElement = this;
            this.children.push(node);
        });
    }

    before(node) {
        const siblings = this.parentElement.children;

        node.remove();
        node.parentElement = this.parentElement;
        siblings.splice(siblings.indexOf(this), 0, node);
    }

    remove() {
        if (!this.parentElement) {
            return;
        }

        this.parentElement.children.splice(this.parentElement.children.indexOf(this), 1);
        this.parentElement = null;
    }

    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }

    getAttribute(name) {
        return this.attributes[name] ?? null;
    }

    addEventListener(type, listener) {
        (this.listeners[type] ??= []).push(listener);
    }

    dispatchEvent(event) {
        for (let node = this; node; node = node.parentElement) {
            (node.listeners[event.type] ?? []).forEach((listener) => listener(event));
        }

        return true;
    }

    focus() {
        globalThis.document.focused = this;
    }
}

const pageListeners = [];
let storage = new FakeStorage();
let storageBlocked = false;

globalThis.document = { createElement: (tag) => new FakeElement(tag) };
globalThis.location = { pathname: '/enrol/' };
globalThis.addEventListener = (type, listener) => pageListeners.push({ type, listener });
Object.defineProperty(globalThis, 'localStorage', {
    configurable: true,
    get: () => {
        if (storageBlocked) {
            throw new Error('SecurityError');
        }

        return storage;
    },
});

const { setupDrafts } = await import('../../assets/drafts.js');

const element = (tag, className = '', props = {}, children = []) => new FakeElement(tag, { className, ...props }, children);

const input = (name, props = {}) => element('input', '', { name, type: 'text', value: '', checked: false, ...props });

const field = (key, ...controls) => {
    const wrapper = element('div', 'af-field', {}, controls);

    wrapper.dataset.key = key;

    return wrapper;
};

const row = (...fields) => element('div', 'af-row', {}, [element('div', 'af-row-fields', {}, fields)]);

const repeater = (key, makeRow, rowKeys = []) => {
    const list = element('div', 'af-repeater', { makeRow }, [element('div', 'af-rows', {}, rowKeys.map(makeRow))]);

    list.dataset.max = '5';

    return field(key, list);
};

const petRow = (base) => (rowKey) => row(field('field_pet', input(`${base}[field_kid_pets][${rowKey}][field_pet]`)));

const kidRow = (rowKey) => {
    const base = `acf[field_kids][${rowKey}]`;

    return row(field('field_kid_name', input(`${base}[field_kid_name]`)), repeater('field_kid_pets', petRow(base)));
};

const enrolForm = (dataset = {}) => {
    const controls = {
        name: input('acf[field_name]', { value: 'Default' }),
        password: input('acf[field_password]', { type: 'password' }),
        file: input('acf[field_cv]', { type: 'file' }),
        termsOff: input('acf[field_terms]', { type: 'hidden', value: '0' }),
        terms: input('acf[field_terms]', { type: 'checkbox', value: '1' }),
        red: input('acf[field_colours][]', { type: 'checkbox', value: 'red' }),
        blue: input('acf[field_colours][]', { type: 'checkbox', value: 'blue' }),
        card: input('acf[field_card]', { attributes: { autocomplete: 'cc-number' } }),
        honeypot: input('email_for_non_humans'),
        args: input('_args', { type: 'hidden', value: 'signed' }),
        nonce: input('_wpnonce', { type: 'hidden', value: 'nonce' }),
        captcha: element('textarea', '', { name: 'g-recaptcha-response', type: 'textarea', value: 'token' }),
    };
    const steps = [0, 1, 2].map(() => element('button', 'af-page-button'));
    const fields = element('div', 'af-fields', {}, [
        element('div', 'af-hidden', {}, [controls.args, controls.nonce]),
        element('div', 'af-honeypot', {}, [controls.honeypot]),
        element('nav', 'af-page-wrap', {}, steps),
        field('field_name', controls.name),
        field('field_password', controls.password),
        field('field_cv', controls.file),
        field('field_terms', controls.termsOff, controls.terms),
        field('field_colours', controls.red, controls.blue),
        field('field_card', controls.card),
        repeater('field_kids', kidRow, ['row-0']),
        controls.captcha,
    ]);
    const form = element('form', 'af-form', { dataset: { key: 'form_enrol', ...dataset } }, [element('div', 'af-messages'), fields]);
    const events = [];
    const paging = new WeakMap([[form, { current: 0, reached: 0 }]]);
    const api = {
        paging,
        pages: [],
        applyConditions: () => {},
        changePage: (target, page) => {
            const state = paging.get(target);

            state.current = page;
            state.reached = Math.max(state.reached, page);
            api.pages.push(page);
        },
        insertRow: (target, list) => {
            const next = Number(list.dataset.next ?? rows(list).length);

            list.dataset.next = String(next + 1);
            list.querySelector('.af-rows').append(list.makeRow(`row-${next}`));
        },
    };

    form.addEventListener('change', (event) => events.push(event));

    return { form, controls, api, events };
};

const rows = (list) => list.querySelector('.af-rows').children;

const kids = (form) => form.querySelector('.af-repeater');

const named = (form, name) => form.querySelectorAll('input').find((control) => control.name === name);

const type = (form) => form.dispatchEvent(new Event('input', { bubbles: true }));

const leavePage = () => pageListeners.filter(({ type }) => type === 'pagehide').forEach(({ listener }) => listener());

const stored = () => JSON.parse(storage.getItem(KEY));

const settle = (time = 150) => new Promise((resolve) => setTimeout(resolve, time));

const fillAndSave = () => {
    const first = enrolForm();

    setupDrafts(first.form, first.api);

    Object.assign(first.controls.name, { value: 'Ana' });
    Object.assign(first.controls.password, { value: 'secret' });
    Object.assign(first.controls.file, { value: 'C:\\fakepath\\cv.pdf' });
    Object.assign(first.controls.terms, { checked: true });
    Object.assign(first.controls.blue, { checked: true });
    Object.assign(first.controls.card, { value: '4242424242424242' });
    Object.assign(first.controls.honeypot, { value: 'bot@example.com' });

    first.api.insertRow(first.form, kids(first.form));
    first.api.insertRow(first.form, kids(first.form));
    rows(kids(first.form))[0].remove();

    const youngerPets = rows(kids(first.form))[0].querySelector('.af-repeater');

    named(first.form, 'acf[field_kids][row-1][field_kid_name]').value = 'Mia';
    named(first.form, 'acf[field_kids][row-2][field_kid_name]').value = 'Leo';
    first.api.insertRow(first.form, youngerPets);
    first.api.insertRow(first.form, youngerPets);
    named(first.form, 'acf[field_kids][row-1][field_kid_pets][row-1][field_pet]').value = 'Rex';

    first.api.changePage(first.form, 2);
    first.api.changePage(first.form, 1);
    type(first.form);
    leavePage();

    return first;
};

beforeEach(() => {
    storage = new FakeStorage();
    storageBlocked = false;
});

test('a draft keeps what was typed but no passwords, files, hidden inputs, honeypot, captcha or card numbers', () => {
    fillAndSave();

    const draft = stored();

    assert.deepEqual(Object.keys(draft.values).sort(), [
        'acf[field_colours][]',
        'acf[field_kids][0][field_kid_name]',
        'acf[field_kids][0][field_kid_pets][0][field_pet]',
        'acf[field_kids][0][field_kid_pets][1][field_pet]',
        'acf[field_kids][1][field_kid_name]',
        'acf[field_name]',
        'acf[field_terms]',
    ]);
    assert.equal(draft.values['acf[field_name]'], 'Ana');
    assert.deepEqual(draft.values['acf[field_terms]'], ['1']);
    assert.deepEqual(draft.values['acf[field_colours][]'], ['blue']);
    assert.equal(draft.values['acf[field_kids][0][field_kid_name]'], 'Mia');
    assert.equal(draft.values['acf[field_kids][0][field_kid_pets][1][field_pet]'], 'Rex');
    assert.deepEqual(draft.rows, { field_kids: 2, 'field_kid_pets/0': 2, 'field_kid_pets/1': 0 });
    assert.equal(draft.page, 1);
    assert.equal(draft.reached, 2);
    assert.equal(draft.expires - draft.saved, 14 * DAY);
});

test('nothing is saved before the visitor changes anything', () => {
    const { form, api } = enrolForm();

    setupDrafts(form, api);
    leavePage();

    assert.equal(storage.getItem(KEY), null);
});

test('a draft brings back the values, the rows by position and the page reached, and says so', async () => {
    fillAndSave();

    const { form, controls, api, events } = enrolForm();

    setupDrafts(form, api);

    assert.equal(controls.name.value, 'Ana');
    assert.equal(controls.password.value, '');
    assert.equal(controls.terms.checked, true);
    assert.equal(controls.blue.checked, true);
    assert.equal(controls.red.checked, false);
    assert.equal(controls.honeypot.value, '');
    assert.equal(rows(kids(form)).length, 2);
    assert.equal(named(form, 'acf[field_kids][row-0][field_kid_name]').value, 'Mia');
    assert.equal(named(form, 'acf[field_kids][row-1][field_kid_name]').value, 'Leo');
    assert.equal(rows(rows(kids(form))[0].querySelector('.af-repeater')).length, 2);
    assert.equal(named(form, 'acf[field_kids][row-0][field_kid_pets][row-1][field_pet]').value, 'Rex');
    assert.deepEqual(api.pages, [1]);
    assert.equal(api.paging.get(form).reached, 2);
    assert.ok(events.length > 0);

    const notice = form.querySelector('.af-draft-notice');

    assert.equal(notice.getAttribute('role'), 'status');
    assert.equal(notice.parentElement, form);
    assert.equal(notice.children.length, 0);

    await settle();

    assert.equal(notice.querySelector('p').textContent, 'We restored what you had entered.');
    assert.equal(notice.querySelector('button').textContent, 'Start over');
});

test('restoring a draft does not save it again', () => {
    fillAndSave();

    const { form, api } = enrolForm();
    let writes = 0;

    storage.setItem = () => writes++;
    setupDrafts(form, api);
    leavePage();

    assert.equal(writes, 0);
});

test('the notice uses the labels the server translated', async () => {
    fillAndSave();

    const { form, api } = enrolForm({ draftLabels: JSON.stringify({ restored: 'Kua whakahokia.', startOver: 'Tīmata anō' }) });

    setupDrafts(form, api);
    await settle();

    assert.equal(form.querySelector('.af-draft-notice p').textContent, 'Kua whakahokia.');
    assert.equal(form.querySelector('.af-draft-reset').textContent, 'Tīmata anō');
});

test('a draft never takes the form past the pages it has', () => {
    const now = Date.now();

    storage.setItem(KEY, JSON.stringify({ saved: now, expires: now + DAY, page: 9, reached: 9, rows: {}, values: {} }));

    const { form, api } = enrolForm();

    setupDrafts(form, api);

    assert.deepEqual(api.pages, [2]);
    assert.equal(api.paging.get(form).reached, 2);
});

test('Start over forgets the draft and puts the form back as it was served', async () => {
    fillAndSave();

    const { form, controls, api } = enrolForm();

    setupDrafts(form, api);
    await settle();

    form.querySelector('.af-draft-reset').dispatchEvent(new Event('click'));

    assert.equal(storage.getItem(KEY), null);
    assert.equal(form.querySelector('.af-draft-notice'), null);
    assert.equal(controls.name.value, 'Default');
    assert.equal(controls.terms.checked, false);
    assert.equal(controls.blue.checked, false);
    assert.equal(rows(kids(form)).length, 1);
    assert.equal(named(form, 'acf[field_kids][row-0][field_kid_name]').value, '');
    assert.equal(api.paging.get(form).current, 0);
    assert.equal(api.paging.get(form).reached, 0);
    assert.equal(document.focused, controls.name);

    leavePage();

    assert.equal(storage.getItem(KEY), null);
});

test('a successful submit forgets the draft and a later page hide does not bring it back', () => {
    const { form } = fillAndSave();

    type(form);
    form.dispatchEvent(new CustomEvent('af:success', { bubbles: true }));
    leavePage();

    assert.equal(storage.getItem(KEY), null);
});

test('typing saves after a pause without waiting for the page to close', async () => {
    const { form, controls, api } = enrolForm();

    setupDrafts(form, api);
    controls.name.value = 'Ana';
    type(form);

    assert.equal(storage.getItem(KEY), null);

    await settle(450);

    assert.equal(stored().values['acf[field_name]'], 'Ana');
});

test('an expired draft is removed rather than restored, along with other forms\' expired drafts', () => {
    const now = Date.now();
    const otherExpired = 'tomorrow-forms-draft:form_contact:/contact/';
    const otherCurrent = 'tomorrow-forms-draft:form_quote:/quote/';

    storage.setItem(KEY, JSON.stringify({ saved: now - 15 * DAY, expires: now - DAY, page: 0, reached: 0, rows: {}, values: { 'acf[field_name]': 'Old' } }));
    storage.setItem(otherExpired, JSON.stringify({ saved: now - 20 * DAY, expires: now - 6 * DAY, page: 0, reached: 0, rows: {}, values: {} }));
    storage.setItem(otherCurrent, JSON.stringify({ saved: now, expires: now + DAY, page: 0, reached: 0, rows: {}, values: {} }));
    storage.setItem('someone-else', 'kept');

    const { form, controls, api } = enrolForm();

    setupDrafts(form, api);

    assert.equal(controls.name.value, 'Default');
    assert.equal(form.querySelector('.af-draft-notice'), null);
    assert.equal(storage.getItem(KEY), null);
    assert.equal(storage.getItem(otherExpired), null);
    assert.notEqual(storage.getItem(otherCurrent), null);
    assert.equal(storage.getItem('someone-else'), 'kept');
});

test('the number of days a draft lasts comes from the form', () => {
    const { form, controls, api } = enrolForm({ draftDays: '3' });

    setupDrafts(form, api);
    controls.name.value = 'Ana';
    type(form);
    leavePage();

    assert.equal(stored().expires - stored().saved, 3 * DAY);
});

test('a draft that cannot be read is dropped', () => {
    storage.setItem(KEY, '{not json');

    const { form, controls, api } = enrolForm();

    setupDrafts(form, api);

    assert.equal(controls.name.value, 'Default');
    assert.equal(storage.getItem(KEY), null);
});

test('blocked storage leaves the form alone', () => {
    storageBlocked = true;

    const { form, controls, api } = enrolForm();

    assert.doesNotThrow(() => setupDrafts(form, api));

    controls.name.value = 'Ana';

    assert.doesNotThrow(() => {
        type(form);
        leavePage();
    });
});

test('full storage fails silently', () => {
    const { form, controls, api } = enrolForm();

    storage.setItem = () => {
        throw new Error('QuotaExceededError');
    };

    setupDrafts(form, api);
    controls.name.value = 'Ana';
    type(form);

    assert.doesNotThrow(leavePage);
});

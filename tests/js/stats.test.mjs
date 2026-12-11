import assert from 'node:assert/strict';
import { test } from 'node:test';

const beacons = [];
const observers = [];

Object.defineProperty(globalThis, 'navigator', {
    configurable: true,
    value: { sendBeacon: (url, body) => beacons.push({ url, body: String(body) }) > 0 },
});
globalThis.IntersectionObserver = class {
    constructor(callback) {
        this.callback = callback;
        this.disconnected = false;
        observers.push(this);
    }

    observe(target) {
        this.target = target;
    }

    disconnect() {
        this.disconnected = true;
    }
};

const { report, trackForm } = await import('../../assets/stats.js');

const form = (key, stats = `/wp-json/tomorrow/v1/forms/${key}/stats`) => {
    const listeners = {};

    return {
        dataset: { key, stats },
        addEventListener: (type, listener) => (listeners[type] ??= []).push(listener),
        fire: (type, detail) => (listeners[type] ?? []).forEach((listener) => listener({ detail })),
    };
};

const sentFor = (key) => beacons.filter((beacon) => beacon.url.includes(`/${key}/`)).map((beacon) => beacon.body);

test('a view is reported once the form comes into view, and only once', () => {
    const contact = form('form_view');

    trackForm(contact);
    trackForm(contact);

    const observer = observers.at(-1);

    observer.callback([{ isIntersecting: false }]);
    assert.deepEqual(sentFor('form_view'), []);

    observer.callback([{ isIntersecting: true }]);
    observer.callback([{ isIntersecting: true }]);

    assert.deepEqual(sentFor('form_view'), ['metric=view']);
    assert.equal(observer.disconnected, true);
    assert.equal(observers.filter((each) => each.target === contact).length, 1);
});

test('the first input starts the form, whatever input follows', () => {
    const contact = form('form_start');

    trackForm(contact);
    contact.fire('input');
    contact.fire('change');
    contact.fire('input');

    assert.deepEqual(sentFor('form_start'), ['metric=start']);
});

test('each later page is reported once and the first page not at all', () => {
    const quote = form('form_pages');

    trackForm(quote);
    quote.fire('af:page-changed', { page: 1, previous: 0 });
    quote.fire('af:page-changed', { page: 0, previous: 1 });
    quote.fire('af:page-changed', { page: 1, previous: 0 });
    quote.fire('af:page-changed', { page: 2, previous: 1 });

    assert.deepEqual(sentFor('form_pages'), ['metric=page&page=1', 'metric=page&page=2']);
});

test('a second copy of a form on the page is not counted again', () => {
    report(form('form_twice'), 'view');

    assert.equal(report(form('form_twice'), 'view'), false);
    assert.deepEqual(sentFor('form_twice'), ['metric=view']);
});

test('a form without a stats endpoint reports nothing', () => {
    const quiet = form('form_quiet', '');

    trackForm(quiet);
    quiet.fire('input');

    assert.equal(report(quiet, 'view'), false);
    assert.deepEqual(sentFor('form_quiet'), []);
});

test('fetch with keepalive stands in when the beacon is refused', async () => {
    const requests = [];
    const sendBeacon = globalThis.navigator.sendBeacon;

    globalThis.navigator.sendBeacon = () => false;
    globalThis.fetch = async (url, request) => requests.push({ url, request });

    report(form('form_fetch'), 'start');

    globalThis.navigator.sendBeacon = sendBeacon;

    assert.equal(requests.length, 1);
    assert.equal(requests[0].request.method, 'POST');
    assert.equal(requests[0].request.keepalive, true);
    assert.equal(String(requests[0].request.body), 'metric=start');
});

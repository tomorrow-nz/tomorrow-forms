import assert from 'node:assert/strict';
import { test } from 'node:test';

const listeners = {};

globalThis.document = {
    readyState: 'complete',
    addEventListener: (type, listener) => {
        (listeners[type] ??= []).push(listener);
    },
    querySelectorAll: () => [],
};

await import('../../assets/forms.js');

test('a form rendered after load, or re-created by a front-end framework, is still intercepted', () => {
    let prevented = false;

    const form = {
        classList: { contains: () => true },
        querySelector: () => null,
        querySelectorAll: () => [],
        dispatchEvent: () => true,
    };

    const event = {
        target: { closest: () => form },
        preventDefault: () => {
            prevented = true;
        },
    };

    (listeners.submit ?? []).forEach((listener) => listener(event));

    assert.equal(prevented, true);
});

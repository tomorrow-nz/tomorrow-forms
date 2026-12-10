import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { controlValue, visibleKeys } from '../../assets/forms.js';

const fixtures = JSON.parse(readFileSync(new URL('../fixtures/conditions.json', import.meta.url), 'utf8'));

fixtures.values.forEach(({ name, field, controls, value }) => {
    test(`value: ${name}`, () => {
        assert.deepEqual(controlValue(field.type, controls), value);
    });
});

fixtures.visibility.forEach(({ name, fields, values, visible }) => {
    test(`visibility: ${name}`, () => {
        assert.deepEqual(visibleKeys(fields, values), visible);
    });
});

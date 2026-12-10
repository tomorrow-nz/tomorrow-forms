const FORM = 'form.af-form';
const FIELD = '.af-field';
const FIELDS = '.af-fields';
const MESSAGES = '.af-messages';
const FIELD_ERROR = '.af-field-error';
const SUCCESS = '.af-success';
const CONTROLS = 'input, select, textarea, button';
const INVALID_CLASSES = ['af-field-invalid', 'acf-error'];
const FORM_ERROR_CLASSES = ['af-form-error', 'acf-notice', '-error'];
const SUBMITTING_CLASS = 'af-submitting';
const FALLBACK_ERROR = 'Something went wrong. Please try again.';
const RESPONSE_NONE = 'none';
const RESPONSE_REDIRECT = 'redirect';
const MESSAGE_TYPE = 'message';
const TRUE_FALSE_TYPE = 'true_false';
const DATE_TYPE = 'date_picker';
const NATIVE_DATE = /^\d{4}-\d{2}-\d{2}$/;
const NUMERIC = /^\s*[+-]?(\d+(\.\d*)?|\.\d+)(e[+-]?\d+)?\s*$/i;
const RECAPTCHA_WIRED = 'tomorrowFormsRecaptcha';

/**
 * Field values as conditional logic compares them, the same shapes SubmissionFactory::storable() gives the server
 */

const fieldByKey = (form, key) => form.querySelector(`${FIELD}[data-key="${CSS.escape(key)}"]`);

const fieldInputs = (field) =>
    [...field.querySelectorAll('input, select, textarea')].filter((input) => input.type !== 'hidden');

const chosen = (selected) => (selected.length ? selected.map((item) => item.value) : '');

const storedDate = (value) => (NATIVE_DATE.test(value) ? value.replaceAll('-', '') : value);

/**
 * Read a field's value from its visible controls: DOM inputs here, plain objects in the PHP parity test
 */
export const controlValue = (type, controls) => {
    const [first] = controls;

    if (!first) {
        return '';
    }

    if (type === TRUE_FALSE_TYPE) {
        return first.checked ? 1 : 0;
    }

    if (first.type === 'checkbox') {
        return chosen(controls.filter((control) => control.checked));
    }

    if (first.type === 'radio') {
        return controls.find((control) => control.checked)?.value ?? '';
    }

    if (first.multiple && first.options) {
        return chosen([...first.selectedOptions]);
    }

    return type === DATE_TYPE ? storedDate(first.value) : first.value;
};

/**
 * Conditional logic, kept in step with Conditions.php and proven against it by tests/fixtures/conditions.json
 */

const text = (value) => {
    if (typeof value === 'boolean') {
        return value ? '1' : '';
    }

    return ['string', 'number'].includes(typeof value) ? String(value) : '';
};

const lower = (value) => text(value).toLowerCase();

const list = (value) => {
    if (Array.isArray(value)) {
        return value;
    }

    return value && typeof value === 'object' ? Object.values(value) : null;
};

// An unchecked true/false is the number 0 and counts as empty; the text "0" does not.
const hasValue = (value) => {
    if (Array.isArray(value)) {
        return value.length > 0;
    }

    return typeof value === 'number' ? value !== 0 : text(value) !== '';
};

const equals = (value, expected) =>
    Array.isArray(value) ? value.map(lower).includes(lower(expected)) : lower(value) === lower(expected);

const contains = (value, expected) => {
    if (Array.isArray(value)) {
        return equals(value, expected);
    }

    return expected !== '' && lower(value).includes(lower(expected));
};

const matchesPattern = (value, pattern) => {
    try {
        return new RegExp(pattern, 'i').test(Array.isArray(value) ? value.map(text).join(',') : text(value));
    } catch {
        return false;
    }
};

const isNumeric = (value) => NUMERIC.test(String(value));

const compare = (value, expected) => {
    const actual = Array.isArray(value) ? value.length : text(value);

    return isNumeric(actual) && isNumeric(expected) ? Number(actual) - Number(expected) : null;
};

const OPERATORS = {
    '==': equals,
    '!=': (value, expected) => !equals(value, expected),
    '==empty': (value) => !hasValue(value),
    '!=empty': (value) => hasValue(value),
    '==contains': contains,
    '==pattern': matchesPattern,
    '<': (value, expected) => compare(value, expected) < 0,
    '>': (value, expected) => compare(value, expected) > 0,
};

const rulePasses = (rule, controller, valueOf) => {
    if (typeof rule?.field !== 'string') {
        return false;
    }

    const value = valueOf(rule.field);
    const expected = text(rule.value ?? '');
    const operator = OPERATORS[rule.operator ?? '=='];

    if (!operator) {
        return true;
    }

    return operator(value, controller(rule.field)?.type === DATE_TYPE ? storedDate(expected) : expected);
};

// Every rule is evaluated, never short-circuited, so a cycle is found whatever the values are.
const logicPasses = (field, controller, valueOf) => {
    const groups = list(field.conditional_logic);

    if (!groups?.length) {
        return true;
    }

    return groups
        .map((group) => list(group)?.map((rule) => rulePasses(rule, controller, valueOf)))
        .some((results) => results?.every(Boolean) ?? false);
};

/**
 * The keys of the fields conditional logic shows, in field order.
 * A hidden controller reads as empty and a field in a cycle stays hidden, as in Conditions::shown().
 */
export const visibleKeys = (fields, values) => {
    const byKey = new Map(fields.map((field) => [field.key, field]));
    const shown = new Map();
    const controller = (key) => byKey.get(key);

    const settle = (key, visible) => {
        if (!shown.has(key)) {
            shown.set(key, visible);
        }

        return shown.get(key);
    };

    const resolve = (key, path) => {
        if (shown.has(key)) {
            return shown.get(key);
        }

        if (path.includes(key)) {
            path.slice(path.indexOf(key)).forEach((looped) => shown.set(looped, false));

            return false;
        }

        return settle(key, logicPasses(byKey.get(key), controller, (other) => valueOf(other, [...path, key])));
    };

    const valueOf = (key, path) => {
        if (!byKey.has(key) || byKey.get(key).type === MESSAGE_TYPE) {
            return '';
        }

        return resolve(key, path) ? (values[key] ?? '') : '';
    };

    return fields.filter((field) => resolve(field.key, [])).map((field) => field.key);
};

const readConditions = (field) => {
    try {
        return JSON.parse(field.dataset.conditions);
    } catch {
        return null;
    }
};

const setFieldVisible = (field, visible) => {
    if (field.hidden === !visible) {
        return;
    }

    field.hidden = !visible;
    field.querySelectorAll(CONTROLS).forEach((control) => {
        control.disabled = !visible;
    });
};

const applyConditions = (form) => {
    const fields = [...form.querySelectorAll(FIELD)];
    const logic = fields.map((field) => ({
        key: field.dataset.key,
        type: field.dataset.type,
        conditional_logic: field.dataset.conditions ? readConditions(field) : null,
    }));
    const values = Object.fromEntries(
        fields.map((field) => [field.dataset.key, controlValue(field.dataset.type, fieldInputs(field))])
    );
    const visible = new Set(visibleKeys(logic, values));

    fields.forEach((field) => setFieldVisible(field, visible.has(field.dataset.key)));
};

/**
 * Field errors and the form-level message region
 */

const clearFieldError = (field) => {
    const error = field.querySelector(FIELD_ERROR);

    field.classList.remove(...INVALID_CLASSES);
    fieldInputs(field).forEach((input) => input.removeAttribute('aria-invalid'));

    if (error) {
        error.textContent = '';
        error.hidden = true;
    }
};

const clearErrors = (form) => {
    form.querySelectorAll(FIELD).forEach(clearFieldError);
    form.querySelector(MESSAGES)?.replaceChildren();
};

const showFieldError = (field, message) => {
    const error = field.querySelector(FIELD_ERROR);

    field.classList.add(...INVALID_CLASSES);
    fieldInputs(field).forEach((input) => input.setAttribute('aria-invalid', 'true'));

    if (error) {
        error.textContent = message;
        error.hidden = false;
    }
};

const showFormErrors = (form, messages) => {
    const region = form.querySelector(MESSAGES);

    if (!region) {
        return;
    }

    region.replaceChildren(
        ...messages.map((message) => {
            const paragraph = document.createElement('p');

            paragraph.classList.add(...FORM_ERROR_CLASSES);
            paragraph.textContent = message;

            return paragraph;
        })
    );
};

const firstInvalidInput = (form) =>
    [...form.querySelectorAll(`${FIELD}.${INVALID_CLASSES[0]}`)]
        .flatMap(fieldInputs)
        .find((input) => !input.disabled);

const showErrors = (form, errors) => {
    const formMessages = [...(errors.form ?? [])];

    Object.entries(errors.fields ?? {}).forEach(([key, message]) => {
        const field = fieldByKey(form, key);

        if (!field || field.hidden) {
            formMessages.push(message);
            return;
        }

        showFieldError(field, message);
    });

    showFormErrors(form, formMessages);

    (firstInvalidInput(form) ?? form.querySelector(MESSAGES))?.focus();
};

/**
 * Submission over fetch and the REST route's success, redirect and error responses
 */

const announce = (form, name, detail, cancelable = false) =>
    form.dispatchEvent(new CustomEvent(name, { bubbles: true, cancelable, detail }));

const setBusy = (form, busy) => {
    form.classList.toggle(SUBMITTING_CLASS, busy);
    form.setAttribute('aria-busy', String(busy));
    form.querySelectorAll('[type="submit"]').forEach((button) => {
        button.disabled = busy;
    });
};

const requestHeaders = (form) => {
    const headers = { Accept: 'application/json' };

    if (form.dataset.nonce) {
        headers['X-WP-Nonce'] = form.dataset.nonce;
    }

    return headers;
};

const showSuccess = (form, html) => {
    const template = document.createElement('template');
    const fields = form.querySelector(FIELDS);

    template.innerHTML = html;
    form.querySelector(MESSAGES)?.replaceChildren();

    if (fields) {
        fields.replaceWith(template.content);
    } else {
        form.append(template.content);
    }

    const success = form.querySelector(SUCCESS);

    success?.setAttribute('tabindex', '-1');
    success?.focus();
};

const succeed = (form, response) => {
    announce(form, 'af:success', response);

    if (response.type === RESPONSE_REDIRECT && response.redirect_url) {
        window.location.assign(response.redirect_url);
        return;
    }

    if (response.type === RESPONSE_NONE) {
        return;
    }

    showSuccess(form, response.success_message ?? '');
};

const errorsFrom = (form, response) => {
    if (response?.errors) {
        return response.errors;
    }

    return { fields: {}, form: [response?.message || form.dataset.errorMessage || FALLBACK_ERROR] };
};

const fail = (form, status, response) => {
    const errors = errorsFrom(form, response);

    showErrors(form, errors);
    announce(form, 'af:error', { errors, response, status });
};

const send = async (form, body) => {
    const response = await fetch(form.getAttribute('action'), {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: requestHeaders(form),
    });

    return { ok: response.ok, status: response.status, body: await response.json().catch(() => null) };
};

/**
 * reCAPTCHA module, imported on demand for a protected form that reached the page after its script was enqueued
 */

const ownModule = (address) => {
    const url = new URL(address, import.meta.url);

    return url.href.startsWith(new URL('.', import.meta.url).href) ? url.href : null;
};

const loadRecaptcha = async (form) => {
    const address = form.dataset?.recaptchaModule;

    if (!address || globalThis[RECAPTCHA_WIRED] || !ownModule(address)) {
        return;
    }

    await import(ownModule(address));
};

// Integrations (reCAPTCHA) add to the form data here; a rejected promise fails the submission like a network error.
const beforeSubmit = async (form, formData) => {
    await loadRecaptcha(form);

    const pending = [];
    const waitUntil = (promise) => pending.push(Promise.resolve(promise));
    const proceed = announce(form, 'af:before-submit', { formData, waitUntil }, true);

    await Promise.all(pending);

    return proceed;
};

const submit = async (form, event) => {
    if (event.defaultPrevented) {
        return;
    }

    event.preventDefault();

    if (form.classList.contains(SUBMITTING_CLASS)) {
        return;
    }

    const formData = new FormData(form);

    if (!announce(form, 'af:submit', { formData }, true)) {
        return;
    }

    clearErrors(form);
    setBusy(form, true);

    try {
        if (!(await beforeSubmit(form, formData))) {
            setBusy(form, false);
            return;
        }

        const response = await send(form, formData);

        setBusy(form, false);

        if (response.ok && response.body) {
            succeed(form, response.body);
            return;
        }

        fail(form, response.status, response.body);
    } catch {
        setBusy(form, false);
        fail(form, 0, null);
    }
};

/**
 * Per-form wiring: conditional logic, range readouts, error clearing and submit
 */

const updateRangeOutput = (input) => {
    if (input.type !== 'range') {
        return;
    }

    const output = input.parentElement?.querySelector('output');

    if (output) {
        output.textContent = input.value;
    }
};

const onInput = (form, event) => {
    const field = event.target.closest?.(FIELD);

    updateRangeOutput(event.target);
    applyConditions(form);

    if (field?.classList.contains(INVALID_CLASSES[0])) {
        clearFieldError(field);
    }
};

/**
 * Wire up one rendered form; themes call this for forms added to the page after load.
 */
const ready = new WeakSet();

/** Apply a form's conditional logic the first time the form element is seen, including one a front-end framework re-created */
export const setupForm = (form) => {
    if (ready.has(form)) {
        return;
    }

    ready.add(form);
    applyConditions(form);
    loadRecaptcha(form).catch(() => {});
};

export const setupForms = (root = document) => root.querySelectorAll(FORM).forEach(setupForm);

const delegate = (type, handler) => {
    document.addEventListener(type, (event) => {
        const form = event.target?.closest?.(FORM);

        if (!form) {
            return;
        }

        setupForm(form);
        handler(form, event);
    });
};

const setupOnLoad = () => {
    delegate('focusin', () => {});
    delegate('input', onInput);
    delegate('change', onInput);
    delegate('submit', submit);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setupForms());
    } else {
        setupForms();
    }

    globalThis.addEventListener?.('load', () => setupForms());
};

if (typeof document !== 'undefined') {
    setupOnLoad();
}

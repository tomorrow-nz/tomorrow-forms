const FORM = 'form.af-form';
const FIELD = '.af-field';
const FIELDS = '.af-fields';
const MESSAGES = '.af-messages';
const FIELD_ERROR = '.af-field-error';
const SUCCESS = '.af-success';
const CONTROLS = 'input, select, textarea, button';
const INVALID_CLASSES = ['af-field-invalid', 'acf-error'];
const FORM_ERROR_CLASSES = ['af-form-error', 'acf-notice', '-error'];
const SUMMARY_CLASS = 'af-error-summary';
const HIDDEN_SUMMARY_CLASS = 'af-error-count';
const VALIDATION_BAR = 'bar';
const VALIDATION_TOAST = 'toast';
const COUNT_TAG = '{count}';
const TOAST_CLASS = 'af-toast';
const TOAST_TIME = 6000;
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
const TURNSTILE_WIRED = 'tomorrowFormsTurnstile';
const CAPTCHA_MODULES = { recaptchaModule: RECAPTCHA_WIRED, turnstileModule: TURNSTILE_WIRED };
const HIDDEN_BY_LOGIC = 'af-hidden-by-logic';
const OFF_PAGE = 'af-off-page';
const PAGE_STEPS = '.af-page-wrap';
const PAGE_STEP = '.af-page-button';
const PREVIOUS = '.af-previous-button';
const NEXT = '.af-next-button';
const SUBMIT = '.af-submit-button';
const STEP_ENABLED = 'enabled';
const STEP_CURRENT = 'current';
const CALCULATED = `${FIELD}[data-type="calculated"]`;
const CALCULATED_CONTENT = '.af-calculated-content';
const CALCULATING_CLASS = 'af-calculating';
const CALCULATE_DELAY = 150;

/**
 * Field values as conditional logic compares them, the same shapes SubmissionFactory::storable() gives the server
 */

const ROW = '.af-row';
const REPEATER = '.af-repeater';
const DRAGGING = 'af-row-dragging';
const SLIDE = { duration: 180, easing: 'cubic-bezier(0.2, 0, 0, 1)' };

const rowsOf = (repeater) => [...repeater.querySelectorAll(':scope > .af-rows > .af-row')];

/** Find a field by key, or by the repeater/row/sub-field address the server gives the error of a field in a repeater row */
const fieldByKey = (form, key) => {
    const [first, ...rest] = String(key).split('/');
    let field = form.querySelector(`${FIELD}[data-key="${CSS.escape(first)}"]`);

    while (field && rest.length) {
        const row = rowsOf(field.querySelector(REPEATER) ?? field)[Number(rest.shift())];

        field = row?.querySelector(`${FIELD}[data-key="${CSS.escape(rest.shift() ?? '')}"]`) ?? null;
    }

    return field;
};

const ownError = (field) => field.querySelector(`:scope > ${FIELD_ERROR}`) ?? field.querySelector(FIELD_ERROR);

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

// A field off the current page is hidden but still submitted; one hidden by conditional logic is disabled too.
const syncHidden = (field) => {
    field.hidden = field.classList.contains(HIDDEN_BY_LOGIC) || field.classList.contains(OFF_PAGE);
};

const setFieldVisible = (field, visible) => {
    if (field.classList.contains(HIDDEN_BY_LOGIC) === !visible) {
        return;
    }

    field.classList.toggle(HIDDEN_BY_LOGIC, !visible);
    field.querySelectorAll(CONTROLS).forEach((control) => {
        control.disabled = Boolean(control.closest(`.${HIDDEN_BY_LOGIC}`));
    });
    syncHidden(field);
};

// A sub-field in a repeater row answers to the other fields of its own row.
const conditionScopes = (form) => {
    const scopes = new Map();

    form.querySelectorAll(FIELD).forEach((field) => {
        const scope = field.closest(ROW) ?? form;

        scopes.set(scope, [...(scopes.get(scope) ?? []), field]);
    });

    return [...scopes.values()];
};

const applyConditions = (form) => {
    conditionScopes(form).forEach(applyScope);
    form.querySelectorAll(REPEATER).forEach(syncRepeater);
};

const applyScope = (fields) => {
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
    const error = ownError(field);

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
    hideToast(form);
};

const showFieldError = (field, message) => {
    const error = ownError(field);

    field.classList.add(...INVALID_CLASSES);
    fieldInputs(field).forEach((input) => input.setAttribute('aria-invalid', 'true'));

    if (error) {
        error.textContent = message;
        error.hidden = false;
    }
};

const invalidFields = (form) => [...form.querySelectorAll(`${FIELD}.${INVALID_CLASSES[0]}`)];

const problemSentence = (form, count) => {
    const sentence = count === 1 ? form.dataset.problemsOne : form.dataset.problemsMany;

    return (sentence ?? '').replace(COUNT_TAG, String(count));
};

const usesBar = (form) => form.dataset.validation !== VALIDATION_TOAST;

const usesToast = (form) => form.dataset.validation !== VALIDATION_BAR;

const summaryItem = (field) => {
    const item = document.createElement('li');
    const target = fieldInputs(field).find((input) => input.id);
    const link = document.createElement(target ? 'a' : 'span');

    link.textContent = ownError(field)?.textContent ?? '';
    item.append(link);

    if (target) {
        link.href = `#${target.id}`;
    }

    return item;
};

/** The count of fields to fix, read out by the alert region: hidden beside the toast, or a bar listing a link to each field */
const errorSummary = (form) => {
    const fields = invalidFields(form);
    const sentence = document.createElement('p');
    const summary = document.createElement('div');
    const list = document.createElement('ul');

    sentence.textContent = problemSentence(form, fields.length);

    if (!sentence.textContent) {
        return [];
    }

    if (!usesBar(form)) {
        sentence.className = HIDDEN_SUMMARY_CLASS;

        return [sentence];
    }

    summary.classList.add(...FORM_ERROR_CLASSES, SUMMARY_CLASS);
    list.append(...fields.map(summaryItem));
    summary.append(sentence, list);

    return [summary];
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
        }),
        ...errorSummary(form)
    );
};

// The alert region is what a screen reader hears; the toast is the same sentence for someone looking at a field further down.
const hideToast = (form) => form.querySelector(`:scope > .${TOAST_CLASS}`)?.remove();

const showToast = (form, text) => {
    const toast = document.createElement('div');

    hideToast(form);

    if (!text) {
        return;
    }

    toast.className = TOAST_CLASS;
    toast.textContent = text;
    toast.setAttribute('aria-hidden', 'true');
    toast.addEventListener('click', () => toast.remove());
    form.append(toast);

    setTimeout(() => toast.remove(), TOAST_TIME);
};

const onSummaryClick = (form, event) => {
    const link = event.target.closest?.(`.${SUMMARY_CLASS} a`);
    const input = link && document.getElementById(link.hash.slice(1));

    if (!input) {
        return;
    }

    event.preventDefault();
    showPageOf(form, input);
    input.focus();
};

const firstInvalidInput = (form) =>
    [...form.querySelectorAll(`${FIELD}.${INVALID_CLASSES[0]}`)]
        .flatMap(fieldInputs)
        .find((input) => !input.disabled);

const showErrors = (form, errors) => {
    const formMessages = [...(errors.form ?? [])];

    Object.entries(errors.fields ?? {}).forEach(([key, message]) => {
        const field = fieldByKey(form, key);

        if (!field || field.classList.contains(HIDDEN_BY_LOGIC)) {
            formMessages.push(message);
            return;
        }

        showFieldError(field, message);
    });

    showFormErrors(form, formMessages);

    if (usesToast(form)) {
        showToast(form, problemSentence(form, invalidFields(form).length) || formMessages[0]);
    }

    showPageOf(form, firstInvalidInput(form));

    (firstInvalidInput(form) ?? form.querySelector(MESSAGES))?.focus();
};

const announce = (form, name, detail, cancelable = false) =>
    form.dispatchEvent(new CustomEvent(name, { bubbles: true, cancelable, detail }));

const requestHeaders = (form) => {
    const headers = { Accept: 'application/json' };

    if (form.dataset.nonce) {
        headers['X-WP-Nonce'] = form.dataset.nonce;
    }

    return headers;
};

const post = async (form, path, body) => {
    const response = await fetch(form.getAttribute('action') + path, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: requestHeaders(form),
    });

    return { ok: response.ok, status: response.status, body: await response.json().catch(() => null) };
};

/** What the visitor has filled in so far, without files, for the validate and calculate routes that save nothing */
const draftData = (form) => {
    const draft = new FormData();

    [...new FormData(form).entries()]
        .filter(([, value]) => typeof value === 'string')
        .forEach(([name, value]) => draft.append(name, value));

    return draft;
};

/**
 * Multi-page forms: the step buttons, Previous and Next, and validating a page before leaving it
 */

const paging = new WeakMap();

const pageSteps = (form) => [...form.querySelectorAll(`${PAGE_STEPS} ${PAGE_STEP}`)];

const pageOf = (field) => Number(field.dataset.page);

const pageFields = (form, page) =>
    [...form.querySelectorAll(`${FIELD}[data-page]`)].filter((field) => page === undefined || pageOf(field) === page);

const isLastPage = (form) => paging.get(form).current === pageSteps(form).length - 1;

const showStep = (step, index, { current, reached }) => {
    step.classList.toggle(STEP_ENABLED, index <= reached);
    step.classList.toggle(STEP_CURRENT, index === current);
    step.disabled = index > reached;

    if (index === current) {
        step.setAttribute('aria-current', 'step');
    } else {
        step.removeAttribute('aria-current');
    }
};

const showPage = (form) => {
    const state = paging.get(form);
    const previous = form.querySelector(PREVIOUS);
    const next = form.querySelector(NEXT);
    const submitButton = form.querySelector(SUBMIT);

    pageFields(form).forEach((field) => {
        field.classList.toggle(OFF_PAGE, pageOf(field) !== state.current);
        syncHidden(field);
    });
    pageSteps(form).forEach((step, index) => showStep(step, index, state));

    if (previous) {
        previous.hidden = false;
        previous.disabled = state.current === 0;
    }

    if (next) {
        next.hidden = isLastPage(form);
    }

    if (submitButton) {
        submitButton.hidden = !isLastPage(form);
    }
};

const changePage = (form, page) => {
    const state = paging.get(form);
    const previous = state.current;

    state.current = page;
    state.reached = Math.max(state.reached, page);

    showPage(form);
    announce(form, 'af:page-changed', { page, previous });
};

// A shorter page can leave the visitor looking past the form, so its top is brought back before the first field is focused.
const focusPage = (form) => {
    const { current } = paging.get(form);

    if (form.getBoundingClientRect().top < 0) {
        form.scrollIntoView({ block: 'start' });
    }

    pageFields(form, current)
        .flatMap(fieldInputs)
        .find((input) => !input.disabled)
        ?.focus({ preventScroll: true });
};

/** Turn to the page holding a control, used when the server reports an error on a page other than the one showing */
const showPageOf = (form, control) => {
    const field = control?.closest?.(`${FIELD}[data-page]`);

    if (field && paging.has(form) && pageOf(field) !== paging.get(form).current) {
        changePage(form, pageOf(field));
    }
};

// Files are not sent for a page check, so a required file field is held to the browser's own check.
const missingFiles = (form, page) =>
    pageFields(form, page).filter((field) =>
        fieldInputs(field).some((input) => input.type === 'file' && !input.disabled && !input.checkValidity())
    );

const pageIsValid = async (form) => {
    const { current } = paging.get(form);
    const body = draftData(form);
    const unfilled = missingFiles(form, current);

    body.append('_page', String(current));
    pageFields(form, current).forEach(clearFieldError);
    form.querySelector(MESSAGES)?.replaceChildren();

    const response = await post(form, '/validate', body);
    const errors = response.ok ? { fields: {} } : errorsFrom(form, response.body);

    unfilled.forEach((field) => {
        errors.fields[field.dataset.key] ??= fieldInputs(field)[0].validationMessage;
    });

    if (response.ok && !unfilled.length) {
        return true;
    }

    showErrors(form, errors);

    return false;
};

const leavePage = async (form, page) => {
    if (form.classList.contains(SUBMITTING_CLASS)) {
        return;
    }

    setBusy(form, true);

    try {
        if (await pageIsValid(form)) {
            changePage(form, page);
            focusPage(form);
        }
    } catch {
        showErrors(form, errorsFrom(form, null));
    } finally {
        setBusy(form, false);
    }
};

const onPageClick = (form, event) => {
    const state = paging.get(form);
    const step = event.target.closest?.(PAGE_STEP);

    if (!state) {
        return;
    }

    if (event.target.closest?.(NEXT)) {
        leavePage(form, state.current + 1);
        return;
    }

    if (event.target.closest?.(PREVIOUS) && state.current > 0) {
        changePage(form, state.current - 1);
        focusPage(form);
        return;
    }

    if (step && Number(step.dataset.index) !== state.current && Number(step.dataset.index) <= state.reached) {
        leavePage(form, Number(step.dataset.index));
    }
};

const setupPages = (form) => {
    const steps = form.querySelector(PAGE_STEPS);

    if (!steps) {
        return;
    }

    paging.set(form, { current: 0, reached: 0 });
    steps.hidden = false;
    showPage(form);
};

/**
 * Calculated fields: their content is worked out on the server from what has been filled in so far
 */

const calculations = new WeakMap();

const showCalculated = (form, field, value) => {
    const content = field.querySelector(CALCULATED_CONTENT);

    if (content) {
        content.innerHTML = value;
    }

    announce(form, 'af:calculated', { field, key: field.dataset.key, name: field.dataset.name, value });
};

/** Fetch every calculated field's content again; themes call this after changing a value in script */
export const refreshCalculated = async (form) => {
    const fields = [...form.querySelectorAll(CALCULATED)];

    if (!fields.length) {
        return;
    }

    const request = (calculations.get(form) ?? 0) + 1;

    calculations.set(form, request);
    fields.forEach((field) => field.classList.add(CALCULATING_CLASS));

    const response = await post(form, '/calculate', draftData(form)).catch(() => null);

    if (calculations.get(form) !== request) {
        return;
    }

    fields.forEach((field) => field.classList.remove(CALCULATING_CLASS));

    if (response?.ok && response.body?.values) {
        fields.forEach((field) => showCalculated(form, field, response.body.values[field.dataset.key] ?? ''));
    }
};

const calculateTimers = new WeakMap();

const calculateSoon = (form) => {
    if (!form.querySelector(CALCULATED)) {
        return;
    }

    clearTimeout(calculateTimers.get(form));
    calculateTimers.set(
        form,
        setTimeout(() => refreshCalculated(form), CALCULATE_DELAY)
    );
};

/**
 * Submission over fetch and the REST route's success, redirect and error responses
 */

const setBusy = (form, busy) => {
    form.classList.toggle(SUBMITTING_CLASS, busy);
    form.setAttribute('aria-busy', String(busy));
    form.querySelectorAll('[type="submit"]').forEach((button) => {
        button.disabled = busy;
    });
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

/**
 * Captcha modules (reCAPTCHA, Turnstile), imported on demand for a protected form that reached the page after its script was enqueued
 */

const ownModule = (address) => {
    const url = new URL(address, import.meta.url);

    return url.href.startsWith(new URL('.', import.meta.url).href) ? url.href : null;
};

const DATE_PICKER = '.af-date-picker[data-module]';

const loadDatePickers = async (form) => {
    const pickers = [...(form.querySelectorAll?.(DATE_PICKER) ?? [])];
    const address = pickers[0] && ownModule(pickers[0].dataset.module);

    if (!address) {
        return;
    }

    const { setupDatePicker } = await import(address);

    pickers.forEach(setupDatePicker);
};

const loadCaptcha = async (address, wired) => {
    if (!address || globalThis[wired] || !ownModule(address)) {
        return;
    }

    await import(ownModule(address));
};

const loadCaptchas = (form) =>
    Promise.all(Object.entries(CAPTCHA_MODULES).map(([name, wired]) => loadCaptcha(form.dataset?.[name], wired)));

const loadStats = async (form) => {
    const address = form.dataset?.statsModule && ownModule(form.dataset.statsModule);

    if (!address) {
        return;
    }

    const { trackForm } = await import(address);

    trackForm(form);
};

const loadDrafts = async (form) => {
    const address = form.dataset?.draftsModule && ownModule(form.dataset.draftsModule);

    if (!address) {
        return;
    }

    const { setupDrafts } = await import(address);

    setupDrafts(form, { applyConditions, changePage, insertRow, paging });
};

// Integrations (reCAPTCHA, Turnstile) add to the form data here; a rejected promise fails the submission like a network error.
const beforeSubmit = async (form, formData) => {
    await loadCaptchas(form);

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

    // Enter in a field submits the form, which on an earlier page means Next.
    if (paging.has(form) && !isLastPage(form)) {
        leavePage(form, paging.get(form).current + 1);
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

        const response = await post(form, '', formData);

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
 * Per-form wiring: conditional logic, range readouts, error clearing, pages, calculated fields and submit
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

// ACF marks the label of a ticked option, and theme styles for the ticked state are written against that class.
const markSelected = (field) => {
    field?.querySelectorAll('.af-choice input').forEach((input) => {
        input.closest('.af-choice').classList.toggle('selected', input.checked);
    });
};

/**
 * Repeater rows: add a copy of the blank row the server printed, remove, reorder, and hold the buttons to the row limits
 */

const syncRepeater = (repeater) => {
    const rows = rowsOf(repeater);
    const max = Number(repeater.dataset.max) || Infinity;
    const min = Number(repeater.dataset.min) || 0;

    repeater.querySelector(':scope > .af-row-add').disabled = rows.length >= max;
    rows.forEach((row) => {
        row.querySelector(':scope > .af-row-remove').disabled = rows.length <= min;
        row.querySelector(':scope > .af-row-handle').disabled = rows.length < 2;
    });
};

const insertRow = (form, repeater) => {
    const next = Number(repeater.dataset.next ?? rowsOf(repeater).length);
    const holder = document.createElement('div');

    holder.innerHTML = repeater.dataset.row.replaceAll(repeater.dataset.placeholder, `row-${next}`);
    repeater.dataset.next = String(next + 1);
    repeater.querySelector(':scope > .af-rows').append(...holder.children);

    applyConditions(form);
    loadDatePickers(form).catch(() => {});
};

const addRow = (form, repeater) => {
    insertRow(form, repeater);
    fieldInputs(rowsOf(repeater).at(-1))[0]?.focus();
};

const removeRow = (form, repeater, row) => {
    row.remove();
    applyConditions(form);
    repeater.querySelector(':scope > .af-row-add').focus();
};

const onRepeaterClick = (form, event) => {
    const button = event.target.closest?.('.af-row-add, .af-row-remove');
    const repeater = button?.closest(REPEATER);

    if (!repeater || button.disabled) {
        return;
    }

    if (button.classList.contains('af-row-add')) {
        addRow(form, repeater);
    } else {
        removeRow(form, repeater, button.closest(ROW));
    }

    rowsChanged(form, repeater);
};

const rowsChanged = (form, repeater) => {
    form.dispatchEvent(new CustomEvent('af:rows-changed', { bubbles: true, detail: { repeater } }));
};

// Rows post in the order they sit in the page, so moving the element is the whole reorder.
const dragOver = (row, pointerY) => {
    const list = row.parentElement;
    const others = rowsOf(row.closest(REPEATER)).filter((other) => other !== row);
    const offset = pointerY - list.getBoundingClientRect().top + list.offsetTop;
    const below = others.find((other) => offset < other.offsetTop + other.offsetHeight / 2);

    if ((below ?? null) === row.nextElementSibling) {
        return;
    }

    slideRows(list, () => (below ? below.before(row) : list.append(row)));
};

/** Move rows in the page, then slide each from where it was to where it now sits */
const slideRows = (list, move) => {
    const rows = [...list.children];
    const before = new Map(rows.map((row) => [row, row.offsetTop]));

    move();

    if (globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    rows.forEach((row) => {
        const shift = before.get(row) - row.offsetTop;

        if (shift && row.animate) {
            row.animate([{ transform: `translateY(${shift}px)` }, { transform: 'none' }], SLIDE);
        }
    });
};

const onRowDrag = (form, event) => {
    const handle = event.target.closest?.('.af-row-handle');
    const row = handle?.closest(ROW);

    if (!row || handle.disabled || event.button > 0) {
        return;
    }

    const move = (moved) => dragOver(row, moved.clientY);
    const drop = () => {
        row.classList.remove(DRAGGING);
        document.removeEventListener('pointermove', move);
        rowsChanged(form, row.closest(REPEATER));
    };

    event.preventDefault();
    handle.focus();
    row.classList.add(DRAGGING);
    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', drop, { once: true });
    document.addEventListener('pointercancel', drop, { once: true });
};

const onRowKey = (form, event) => {
    const handle = event.target.closest?.('.af-row-handle');
    const row = handle?.closest(ROW);
    const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];

    if (!row || !step) {
        return;
    }

    const rows = rowsOf(row.closest(REPEATER));
    const swap = rows[rows.indexOf(row) + step];

    event.preventDefault();

    if (!swap) {
        return;
    }

    slideRows(row.parentElement, () => swap[step < 0 ? 'before' : 'after'](row));
    handle.focus();
    rowsChanged(form, row.closest(REPEATER));
};

const onInput = (form, event) => {
    const field = event.target.closest?.(FIELD);

    updateRangeOutput(event.target);
    markSelected(field);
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
    setupPages(form);
    refreshCalculated(form);
    loadCaptchas(form).catch(() => {});
    loadDatePickers(form).catch(() => {});
    loadStats(form).catch(() => {});
    loadDrafts(form).catch(() => {});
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
    delegate('change', calculateSoon);
    delegate('af:calculate', calculateSoon);
    delegate('click', onPageClick);
    delegate('click', onRepeaterClick);
    delegate('click', onSummaryClick);
    delegate('pointerdown', onRowDrag);
    delegate('keydown', onRowKey);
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

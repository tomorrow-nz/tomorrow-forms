const STORAGE_PREFIX = 'tomorrow-forms-draft';
const DAY = 24 * 60 * 60 * 1000;
const DEFAULT_DAYS = 14;
const SAVE_DELAY = 400;
const ANNOUNCE_DELAY = 100;
const ROW_LIMIT = 50;
const FIELD = '.af-field';
const FIELDS = '.af-fields';
const ROW = '.af-row';
const ROWS = '.af-rows';
const REPEATER = '.af-repeater';
const PAGE_STEP = '.af-page-wrap .af-page-button';
const CONTROLS = 'input, select, textarea';
const ROW_SEGMENT = /\[row-\d+\]/g;
const CHECKABLE_TYPES = ['checkbox', 'radio'];
const SKIPPED_TYPES = ['button', 'file', 'hidden', 'image', 'password', 'reset', 'submit'];
const SKIPPED_NAMES = ['_args', '_origin', '_page', '_wpnonce', 'email_for_non_humans', 'g-recaptcha-response'];
const SKIPPED_AREAS = '.af-hidden, .af-honeypot';
const SKIPPED_AUTOCOMPLETE = /\b(cc-[a-z-]+|one-time-code)\b/;
const NOTICE_CLASS = 'af-draft-notice';
const RESET_CLASS = 'af-draft-reset';
const LABELS = { restored: 'We restored what you had entered.', startOver: 'Start over' };
const SAVE_EVENTS = ['input', 'change', 'af:rows-changed', 'af:page-changed'];

/**
 * Drafts in localStorage, one per form per page path; storage that is blocked, full or tampered with is ignored
 */

const attempt = (action) => {
    try {
        return action();
    } catch {
        return null;
    }
};

const storage = () => attempt(() => globalThis.localStorage) ?? null;

const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);

const isDraft = (draft) => isObject(draft) && isObject(draft.values) && isObject(draft.rows) && Number.isFinite(draft.expires);

const forgetDraft = (key) => attempt(() => storage()?.removeItem(key));

const writeDraft = (key, draft) => attempt(() => storage()?.setItem(key, JSON.stringify(draft)));

const readDraft = (key) => {
    const draft = attempt(() => JSON.parse(storage()?.getItem(key) ?? 'null'));

    if (isDraft(draft) && draft.expires > Date.now()) {
        return draft;
    }

    forgetDraft(key);

    return null;
};

const draftKeys = (store) =>
    Array.from({ length: store.length }, (unused, index) => store.key(index)).filter((key) => key?.startsWith(`${STORAGE_PREFIX}:`));

// Lapsed drafts go on any form's next load, so one left on a page the visitor never returns to does not stay for good.
const sweepDrafts = () => (attempt(() => draftKeys(storage())) ?? []).forEach(readDraft);

/**
 * What a draft holds: each control's value by name, each repeater's row count, and the page reached
 */

const isSavable = (control) =>
    Boolean(control.name) &&
    !SKIPPED_TYPES.includes(control.type) &&
    !SKIPPED_NAMES.includes(control.name) &&
    !SKIPPED_AUTOCOMPLETE.test(control.getAttribute('autocomplete') ?? '') &&
    !control.closest(SKIPPED_AREAS);

const isCheckable = (control) => CHECKABLE_TYPES.includes(control.type);

const savableControls = (form) => [...form.querySelectorAll(CONTROLS)].filter(isSavable);

const rowsOf = (repeater) => [...(repeater.querySelector(ROWS)?.children ?? [])];

const rowPositions = (element) => {
    const positions = [];

    for (let row = element.closest(ROW); row; row = row.parentElement?.closest(ROW) ?? null) {
        positions.unshift([...row.parentElement.children].indexOf(row));
    }

    return positions;
};

// A row's own key (row-3) depends on how many rows were ever added, so a draft names rows by their place instead.
const storedName = (control) => {
    const positions = rowPositions(control);

    return control.name.replace(ROW_SEGMENT, (segment) => (positions.length ? `[${positions.shift()}]` : segment));
};

const repeaterAddress = (repeater) => [repeater.closest(FIELD)?.dataset.key, ...rowPositions(repeater)].join('/');

const valueOf = (control) => (control.multiple ? [...control.selectedOptions].map((option) => option.value) : control.value);

const collectValues = (form) => {
    const values = {};

    savableControls(form).forEach((control) => {
        const name = storedName(control);

        values[name] = isCheckable(control) ? [...(values[name] ?? []), ...(control.checked ? [control.value] : [])] : valueOf(control);
    });

    return values;
};

const collectRows = (form) =>
    Object.fromEntries([...form.querySelectorAll(REPEATER)].map((repeater) => [repeaterAddress(repeater), rowsOf(repeater).length]));

const snapshot = (form, paging) => ({
    page: paging.get(form)?.current ?? 0,
    reached: paging.get(form)?.reached ?? 0,
    rows: collectRows(form),
    values: collectValues(form),
});

/**
 * Putting a draft back: rows first, outer repeaters before those in their rows, then values, then the page
 */

const between = (value, min, max) => Math.min(Math.max(value, min), max);

const fitRows = (form, repeater, wanted, insertRow) => {
    const rows = rowsOf(repeater);
    const count = between(wanted, Number(repeater.dataset.min) || 0, Number(repeater.dataset.max) || ROW_LIMIT);

    rows.slice(count).forEach((row) => row.remove());

    for (let added = rows.length; added < count; added++) {
        insertRow(form, repeater);
    }

    return count !== rows.length;
};

const restoreRows = (form, rows, insertRow) => {
    const fitted = new Set();
    const changed = [];
    const next = () => [...form.querySelectorAll(REPEATER)].find((repeater) => !fitted.has(repeater));

    for (let repeater = next(); repeater; repeater = next()) {
        const wanted = rows[repeaterAddress(repeater)];

        fitted.add(repeater);

        if (Number.isInteger(wanted) && fitRows(form, repeater, wanted, insertRow)) {
            changed.push(repeater);
        }
    }

    return changed;
};

const asList = (value) => (Array.isArray(value) ? value.map(String) : [String(value)]);

const fill = (control, value) => {
    if (isCheckable(control)) {
        control.checked = asList(value).includes(control.value);
        return;
    }

    if (control.multiple) {
        [...control.options].forEach((option) => {
            option.selected = asList(value).includes(option.value);
        });
        return;
    }

    if (typeof value === 'string') {
        control.value = value;
    }
};

const signature = (control) => JSON.stringify(isCheckable(control) ? control.checked : valueOf(control));

const restoreValues = (form, values) =>
    savableControls(form).filter((control) => {
        const name = storedName(control);

        if (!Object.hasOwn(values, name)) {
            return false;
        }

        const before = signature(control);

        fill(control, values[name]);

        return signature(control) !== before;
    });

const restorePage = (form, draft, { changePage, paging }) => {
    const state = paging.get(form);

    if (!state || !Number.isInteger(draft.page) || !Number.isInteger(draft.reached)) {
        return false;
    }

    const reached = between(draft.reached, 0, form.querySelectorAll(PAGE_STEP).length - 1);
    const page = between(draft.page, 0, reached);

    if (page === state.current && reached === state.reached) {
        return false;
    }

    state.reached = reached;
    changePage(form, page);

    return true;
};

const announce = (target, name, detail) => target.dispatchEvent(new CustomEvent(name, { bubbles: true, detail }));

// Restored controls fire change, so conditional logic, choice styles, range readouts and date pickers catch up as if typed.
const restore = (form, draft, api) => {
    const repeaters = restoreRows(form, draft.rows, api.insertRow);
    const controls = restoreValues(form, draft.values);
    const turned = restorePage(form, draft, api);

    if (!repeaters.length && !controls.length && !turned) {
        return false;
    }

    api.applyConditions(form);
    controls.forEach((control) => control.dispatchEvent(new Event('change', { bubbles: true })));
    repeaters.forEach((repeater) => announce(form, 'af:rows-changed', { repeater }));
    announce(form, 'af:calculate');

    return true;
};

/**
 * The notice above a restored form, and Start over
 */

const labels = (form) => {
    const own = attempt(() => JSON.parse(form.dataset.draftLabels));

    return { ...LABELS, ...(isObject(own) ? own : {}) };
};

const removeNotice = (form) => form.querySelector(`.${NOTICE_CLASS}`)?.remove();

const firstControl = (form) => savableControls(form).find((control) => !control.disabled && !control.closest('[hidden]'));

const startOver = (drafts) => {
    discard(drafts);
    quietly(drafts, () => restore(drafts.form, drafts.pristine, drafts.api));
    firstControl(drafts.form)?.focus();
};

// A status region is read out when its content changes, so it goes in empty and is filled a moment later.
const showNotice = (drafts) => {
    const notice = document.createElement('div');
    const sentence = document.createElement('p');
    const button = document.createElement('button');
    const text = labels(drafts.form);

    notice.className = NOTICE_CLASS;
    notice.setAttribute('role', 'status');
    button.type = 'button';
    button.className = RESET_CLASS;
    button.addEventListener('click', () => startOver(drafts));
    drafts.form.querySelector(FIELDS).before(notice);

    setTimeout(() => {
        sentence.textContent = text.restored;
        button.textContent = text.startOver;
        notice.append(sentence, button);
    }, ANNOUNCE_DELAY);
};

/**
 * Saving as the visitor goes, and forgetting once the form is sent
 */

const quietly = (drafts, action) => {
    drafts.restoring = true;

    try {
        return action();
    } finally {
        drafts.restoring = false;
    }
};

const save = (drafts) => {
    const now = Date.now();

    clearTimeout(drafts.timer);
    drafts.dirty = false;
    writeDraft(drafts.key, { saved: now, expires: now + drafts.days * DAY, ...snapshot(drafts.form, drafts.api.paging) });
};

const saveSoon = (drafts) => {
    if (drafts.restoring) {
        return;
    }

    clearTimeout(drafts.timer);
    drafts.dirty = true;
    drafts.timer = setTimeout(() => save(drafts), SAVE_DELAY);
};

const saveNow = (drafts) => {
    if (drafts.dirty) {
        save(drafts);
    }
};

const discard = (drafts) => {
    clearTimeout(drafts.timer);
    drafts.dirty = false;
    forgetDraft(drafts.key);
    removeNotice(drafts.form);
};

const resume = (drafts) => {
    const draft = readDraft(drafts.key);

    if (draft && quietly(drafts, () => restore(drafts.form, draft, drafts.api))) {
        showNotice(drafts);
    }
};

const listen = (drafts) => {
    SAVE_EVENTS.forEach((type) => drafts.form.addEventListener(type, () => saveSoon(drafts)));
    drafts.form.addEventListener('af:success', () => discard(drafts));
    globalThis.addEventListener?.('pagehide', () => saveNow(drafts));
};

const draftDays = (form) => (Number(form.dataset.draftDays) > 0 ? Number(form.dataset.draftDays) : DEFAULT_DAYS);

/**
 * Keep a form's answers in the visitor's browser and put them back on their next visit; forms.js calls this, passing
 * its own row, page and conditional logic helpers, for a form whose "Save progress" setting is on
 */
export const setupDrafts = (form, api) => {
    if (!form.dataset.key || !form.querySelector(FIELDS) || !storage()) {
        return;
    }

    const drafts = {
        form,
        api,
        key: [STORAGE_PREFIX, form.dataset.key, form.dataset.draftScope, globalThis.location?.pathname ?? ''].filter((part) => part !== undefined).join(':'),
        days: draftDays(form),
        pristine: snapshot(form, api.paging),
        timer: null,
        dirty: false,
        restoring: false,
    };

    sweepDrafts();
    resume(drafts);
    listen(drafts);
};

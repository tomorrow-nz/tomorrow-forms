const WEEK = 7;
const OPEN_KEYS = ['Enter', ' ', 'ArrowDown'];
const DAY_STEPS = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -WEEK, ArrowDown: WEEK };
const MONTH_STEPS = { PageUp: -1, PageDown: 1 };

/**
 * Dates as the native input holds them (2026-12-31) and as the field's ACF display format shows them
 */

const pad = (number) => String(number).padStart(2, '0');

export const toIso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

export const fromIso = (value) => {
    const [year, month, day] = String(value).split('-').map(Number);
    const date = new Date(year, month - 1, day);

    return year && toIso(date) === value ? date : null;
};

const ordinal = (day) => {
    if (day > 3 && day < 21) {
        return 'th';
    }

    return ['th', 'st', 'nd', 'rd'][day % 10] ?? 'th';
};

const named = (date, locale, options) => new Intl.DateTimeFormat(locale, options).format(date);

/**
 * Show a date in a PHP date format, which is how ACF stores a date picker's display format
 */
export const formatDate = (date, format, locale = 'en') => {
    const tokens = {
        d: () => pad(date.getDate()),
        j: () => date.getDate(),
        S: () => ordinal(date.getDate()),
        D: () => named(date, locale, { weekday: 'short' }),
        l: () => named(date, locale, { weekday: 'long' }),
        m: () => pad(date.getMonth() + 1),
        n: () => date.getMonth() + 1,
        M: () => named(date, locale, { month: 'short' }),
        F: () => named(date, locale, { month: 'long' }),
        Y: () => date.getFullYear(),
        y: () => String(date.getFullYear()).slice(-2),
    };

    return [...format].map((character) => tokens[character]?.() ?? character).join('');
};

/**
 * The blank cells before the 1st and the number of days, for a week starting on firstDay (0 is Sunday)
 */
export const monthShape = (year, month, firstDay) => ({
    offset: (new Date(year, month, 1).getDay() - firstDay + WEEK) % WEEK,
    days: new Date(year, month + 1, 0).getDate(),
});

export const weekdayNames = (firstDay, locale = 'en') =>
    Array.from({ length: WEEK }, (unused, index) => named(new Date(2023, 0, 1 + firstDay + index), locale, { weekday: 'short' }));

/**
 * Calendar markup
 */

const element = (tag, className, text = '') => {
    const node = document.createElement(tag);

    node.className = className;
    node.textContent = text;

    return node;
};

const button = (className, text, label = '') => {
    const node = element('button', className, text);

    node.type = 'button';

    if (label) {
        node.setAttribute('aria-label', label);
    }

    return node;
};

const dayButton = (date, picker) => {
    const iso = toIso(date);
    const node = button('af-calendar-day', String(date.getDate()), formatDate(date, 'l j F Y', picker.locale));

    node.dataset.date = iso;
    node.tabIndex = iso === toIso(picker.focused) ? 0 : -1;
    node.setAttribute('aria-pressed', String(iso === picker.native.value));

    if (iso === toIso(new Date())) {
        node.setAttribute('aria-current', 'date');
    }

    return node;
};

const renderMonth = (picker) => {
    const year = picker.focused.getFullYear();
    const month = picker.focused.getMonth();
    const { offset, days } = monthShape(year, month, picker.firstDay);
    const cells = Array.from({ length: days }, (unused, index) => dayButton(new Date(year, month, index + 1), picker));

    cells[0].style.gridColumnStart = String(offset + 1);

    picker.title.textContent = formatDate(picker.focused, 'F Y', picker.locale);
    picker.grid.replaceChildren(...picker.weekdays, ...cells);
};

const buildCalendar = (picker, labels) => {
    const calendar = element('div', 'af-calendar');
    const header = element('div', 'af-calendar-header');
    const footer = element('div', 'af-calendar-footer');

    picker.previous = button('af-calendar-previous', '‹', labels.previous);
    picker.next = button('af-calendar-next', '›', labels.next);
    picker.clear = button('af-calendar-clear', labels.clear);
    picker.title = element('span', 'af-calendar-title');
    picker.grid = element('div', 'af-calendar-grid');
    picker.weekdays = weekdayNames(picker.firstDay, picker.locale).map((name) => element('span', 'af-calendar-weekday', name));

    picker.title.setAttribute('aria-live', 'polite');
    picker.weekdays.forEach((weekday) => weekday.setAttribute('aria-hidden', 'true'));
    calendar.setAttribute('role', 'dialog');
    calendar.setAttribute('aria-label', labels.choose);
    calendar.hidden = true;

    header.append(picker.previous, picker.title, picker.next);
    footer.append(picker.clear);
    calendar.append(header, picker.grid, footer);

    return calendar;
};

/**
 * Opening, moving around and choosing
 */

const showValue = (picker) => {
    const date = fromIso(picker.native.value);

    picker.text.value = date ? formatDate(date, picker.format, picker.locale) : '';
};

const focusDay = (picker) => picker.grid.querySelector('[tabindex="0"]')?.focus();

const open = (picker) => {
    picker.focused = fromIso(picker.native.value) ?? new Date();
    picker.calendar.hidden = false;
    picker.text.setAttribute('aria-expanded', 'true');

    renderMonth(picker);
    focusDay(picker);
};

const close = (picker, returnFocus = false) => {
    if (picker.calendar.hidden) {
        return;
    }

    picker.calendar.hidden = true;
    picker.text.setAttribute('aria-expanded', 'false');

    if (returnFocus) {
        picker.text.focus();
    }
};

const choose = (picker, value) => {
    picker.native.value = value;
    picker.native.dispatchEvent(new Event('change', { bubbles: true }));

    showValue(picker);
    close(picker, true);
};

const move = (picker, days, months = 0) => {
    const { focused } = picker;
    const day = months ? Math.min(focused.getDate(), monthShape(focused.getFullYear(), focused.getMonth() + months, 0).days) : focused.getDate() + days;

    picker.focused = new Date(focused.getFullYear(), focused.getMonth() + months, day);

    renderMonth(picker);
    focusDay(picker);
};

const onTextKey = (picker, event) => {
    if (!OPEN_KEYS.includes(event.key)) {
        return;
    }

    event.preventDefault();
    open(picker);
};

const onCalendarKey = (picker, event) => {
    if (event.key === 'Escape') {
        event.stopPropagation();
        close(picker, true);

        return;
    }

    const days = DAY_STEPS[event.key];
    const months = MONTH_STEPS[event.key];

    if (days === undefined && months === undefined) {
        return;
    }

    event.preventDefault();
    move(picker, days ?? 0, months ?? 0);
};

const onCalendarClick = (picker, event) => {
    const day = event.target.closest('.af-calendar-day');

    if (day) {
        choose(picker, day.dataset.date);
    }
};

const closeWhenLeft = (picker) => {
    document.addEventListener('pointerdown', (event) => {
        if (!picker.wrapper.contains(event.target)) {
            close(picker);
        }
    });

    picker.wrapper.addEventListener('focusout', (event) => {
        if (event.relatedTarget && !picker.wrapper.contains(event.relatedTarget)) {
            close(picker);
        }
    });
};

const buildText = (native) => {
    const text = element('input', 'af-date-text input');

    text.type = 'text';
    text.readOnly = true;
    text.id = native.id;
    text.placeholder = native.placeholder ?? '';
    text.setAttribute('aria-haspopup', 'dialog');
    text.setAttribute('aria-expanded', 'false');
    text.setAttribute('aria-describedby', native.getAttribute('aria-describedby') ?? '');
    text.setAttribute('autocomplete', 'off');

    return text;
};

/**
 * Replace a date field's native input with a text input and calendar; the native input stays in the form as the value that is posted and that conditional logic reads
 */
export const setupDatePicker = (wrapper) => {
    const native = wrapper.querySelector('input[type="date"]');

    if (!native || wrapper.dataset.ready) {
        return;
    }

    const picker = {
        wrapper,
        native,
        text: buildText(native),
        format: wrapper.dataset.format || 'd/m/Y',
        firstDay: Number(wrapper.dataset.firstDay ?? 1) % WEEK,
        locale: document.documentElement.lang || 'en',
        focused: new Date(),
    };

    picker.calendar = buildCalendar(picker, JSON.parse(wrapper.dataset.labels || '{}'));

    wrapper.dataset.ready = 'true';
    native.removeAttribute('id');
    native.hidden = true;
    native.focus = (options) => picker.text.focus(options);
    wrapper.append(picker.text, picker.calendar);

    showValue(picker);
    closeWhenLeft(picker);

    picker.text.addEventListener('click', () => open(picker));
    picker.text.addEventListener('keydown', (event) => onTextKey(picker, event));
    picker.calendar.addEventListener('keydown', (event) => onCalendarKey(picker, event));
    picker.calendar.addEventListener('click', (event) => onCalendarClick(picker, event));
    picker.previous.addEventListener('click', () => move(picker, 0, -1));
    picker.next.addEventListener('click', () => move(picker, 0, 1));
    picker.clear.addEventListener('click', () => choose(picker, ''));
    native.addEventListener('change', () => showValue(picker));
};

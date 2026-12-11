const MENU = '.af-merge-tags';
const TOGGLE = '.af-merge-tags-toggle';
const LIST = '.af-merge-tags-menu';
const ITEM = '.af-merge-tags-item';
const INPUT = '.acf-input';
const TARGETS = 'textarea, input[type="text"]';
const PICKER = '.af-picker-select';
const COPY = '.af-copy';
const COPIED_TIME = 1500;
const PICKER_FORMAT = '.af-picker-format';

/**
 * "Insert field" menus on the form settings: open, close and put the chosen merge tag at the cursor
 */

const setOpen = (menu, open) => {
    menu.querySelector(LIST).hidden = !open;
    menu.querySelector(TOGGLE).setAttribute('aria-expanded', String(open));
};

const closeAll = (except = null) =>
    document.querySelectorAll(MENU).forEach((menu) => {
        if (menu !== except) {
            setOpen(menu, false);
        }
    });

const toggle = (menu) => {
    const open = menu.querySelector(LIST).hidden;

    closeAll(menu);
    setOpen(menu, open);

    if (open) {
        menu.querySelector(ITEM)?.focus();
    }
};

const visualEditor = (textarea) => {
    const editor = globalThis.tinymce?.get(textarea.id);

    return editor && !editor.isHidden() ? editor : null;
};

const insertAtCursor = (control, tag) => {
    const start = control.selectionStart ?? control.value.length;
    const end = control.selectionEnd ?? start;

    control.setRangeText(tag, start, end, 'end');
    control.dispatchEvent(new Event('input', { bubbles: true }));
    control.dispatchEvent(new Event('change', { bubbles: true }));
    control.focus();
};

const insert = (menu, tag) => {
    const control = menu.closest(INPUT)?.querySelector(TARGETS);

    if (!control) {
        return;
    }

    const editor = visualEditor(control);

    if (editor) {
        editor.insertContent(tag);
        editor.focus();
        return;
    }

    insertAtCursor(control, tag);
};

const moveFocus = (menu, step) => {
    const items = [...menu.querySelectorAll(ITEM)];
    const next = items.indexOf(document.activeElement) + step;

    items[(next + items.length) % items.length]?.focus();
};

const onClick = (event) => {
    const menu = event.target.closest(MENU);
    const item = event.target.closest(ITEM);

    if (!menu) {
        closeAll();
        return;
    }

    if (item) {
        setOpen(menu, false);
        insert(menu, item.dataset.tag);
        return;
    }

    if (event.target.closest(TOGGLE)) {
        toggle(menu);
    }
};

const onKeydown = (event) => {
    const menu = event.target.closest?.(MENU);

    if (!menu || menu.querySelector(LIST).hidden) {
        return;
    }

    if (event.key === 'Escape') {
        setOpen(menu, false);
        menu.querySelector(TOGGLE).focus();
        return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        moveFocus(menu, event.key === 'ArrowDown' ? 1 : -1);
    }
};

/** Field pickers on the Editing tab: the custom format input shows only while "Custom format" is chosen */
const onPickerChange = (event) => {
    const format = event.target.closest?.(PICKER)?.parentElement.querySelector(PICKER_FORMAT);

    if (format) {
        format.hidden = event.target.value !== format.dataset.when;
    }
};

/** The Copy button beside a form's shortcode */
const onCopy = async (event) => {
    const button = event.target.closest?.(COPY);

    if (!button) {
        return;
    }

    const label = button.textContent;

    await navigator.clipboard.writeText(button.previousElementSibling.textContent);

    button.textContent = button.dataset.copied;
    setTimeout(() => {
        button.textContent = label;
    }, COPIED_TIME);
};

document.addEventListener('click', onCopy);
document.addEventListener('change', onPickerChange);
document.addEventListener('click', onClick);
document.addEventListener('keydown', onKeydown);

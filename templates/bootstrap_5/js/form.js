/**
 * Initializes the form elements in root. Called for the page and for every page loaded in the modal of a table
 * choice, because <script> elements in HTML inserted with innerHTML are not executed.
 */
function adminGeneratorInitForm(root) {
    root.querySelectorAll('textarea.tinymce').forEach(target => tinymce.init({
        license_key: 'gpl',
        target,
        plugins: 'lists link image table code',
        toolbar: 'undo redo | blocks | bold italic | bullist numlist | link image | table | code',
        menubar: false
    }));

    root.querySelectorAll('.js-collection-type-add-item').forEach(initializeCollectionAddButton);

    root.querySelectorAll('.js-polymorphic-collection-type-add-item').forEach(initializeAddButtons);

    root.querySelectorAll('[data-preview] > input[type="hidden"]').forEach(initializeMediaPreview);

    root.querySelectorAll('[data-table-choice]').forEach(initializeTableChoice);

    root.querySelectorAll('form[data-filter-form]').forEach(initializeFilterForm);
}

/**
 * Applies the filters while they are changed, as the filter form has no submit button. Typing is debounced.
 *
 * Dispatches the cancelable event "admin-generator:filter" with the query string as detail.search; the modal of a
 * table choice handles it itself. Otherwise only the results are replaced, so the focus stays in the filter form.
 */
function initializeFilterForm(form) {
    let timeout = null;
    let lastSearch = filterFormSearch(form);

    function apply() {
        clearTimeout(timeout);

        const search = filterFormSearch(form);
        if (search === lastSearch) {
            return;
        }
        lastSearch = search;

        const event = new CustomEvent('admin-generator:filter', {bubbles: true, cancelable: true, detail: {search}});
        if (form.dispatchEvent(event)) {
            loadFilterResults(form, search);
        }
    }

    form.addEventListener('input', () => {
        clearTimeout(timeout);
        timeout = setTimeout(apply, 300);
    });

    // E.g. a select or a table choice
    form.addEventListener('change', apply);

    // Enter in a text field
    form.addEventListener('submit', e => {
        e.preventDefault();
        apply();
    });
}

/**
 * The query string of the filter form without empty values (and without a page, so the results start on page 1).
 */
function filterFormSearch(form) {
    const params = new URLSearchParams();

    for (const [name, value] of new FormData(form)) {
        if ('' !== value) {
            params.append(name, value);
        }
    }

    return params.toString();
}

let filterResultsRequest = null;

async function loadFilterResults(form, search) {
    const results = document.querySelector('[data-filter-results]');
    const url = new URL(location.href);
    url.search = search;

    filterResultsRequest?.abort();
    const request = filterResultsRequest = new AbortController();

    results?.classList.add('opacity-50');

    let html;
    try {
        const response = await fetch(url, {signal: request.signal, cache: 'no-store'});
        html = await response.text();
    } catch (error) {
        if ('AbortError' !== error.name) {
            // Falls back to loading the whole page
            location.assign(url);
        }

        return;
    }

    const newResults = replaceFilterResults(document, new DOMParser().parseFromString(html, 'text/html'));
    if (!newResults) {
        location.assign(url);

        return;
    }

    history.replaceState(history.state, '', url);
    adminGeneratorInitForm(newResults);
}

/**
 * Replaces the results and the count (next to the heading) of a filtered list in root with those in doc. Returns the
 * new results, or null if root or doc has no results.
 */
function replaceFilterResults(root, doc, beforeReplace = null) {
    const results = root.querySelector('[data-filter-results]');
    const newResults = doc.querySelector('[data-filter-results]');
    if (!results || !newResults) {
        return null;
    }

    beforeReplace?.(results);
    results.replaceWith(newResults);

    const newCount = doc.querySelector('[data-filter-count]');
    if (newCount) {
        root.querySelector('[data-filter-count]')?.replaceWith(newCount);
    }

    return newResults;
}

function initializeCollectionAddButton(button) {
    button.addEventListener('click' , function (e) {
        const container = button.previousElementSibling;

        let item = container.dataset.prototype.replace(
            /__name__/g,
            container.children.length,
        );

        const div = document.createElement('div');
        div.innerHTML = item;

        container.appendChild(div);
    })
}

function initializeAddButtons(button) {
    const container = button.parentElement.querySelector('[data-prototype-' + button.dataset.type + ']');

    new Sortable(container, {
        animation: 150,
        onEnd: function () {
            initializePositions(container);
        }
    });

    initializeDeleteButton(container);

    button.addEventListener('click' , () => addItem(button, container));
}

function addItem(button, container) {
    const item = document.createElement('template');

    function upperCaseFirstChar(string) {
        return string.charAt(0).toUpperCase() + string.slice(1);
    }

    const dataset = 'prototype' + upperCaseFirstChar(button.dataset.type);

    item.innerHTML = container
        .dataset[dataset]
        .replace(
            /__name__/g,
            container.childElementCount
        );

    container.appendChild(...item.content.childNodes);

    container.lastChild.querySelectorAll('.js-polymorphic-collection-type-add-item').forEach(initializeAddButtons);

    initializeDeleteButton(container);

    initializePositions(container);
}

function initializeDeleteButton(container) {
    for (const item of container.children) {
        if (0 === item.querySelectorAll(':scope > button').length) {
            let deleteButton = document.createElement('button');
            deleteButton.type = 'button';
            deleteButton.innerHTML = '<i class="bi bi-trash" aria-hidden="true"></i> Delete';
            deleteButton.className = 'btn btn-outline-danger btn-sm';

            item.append(deleteButton);

            deleteButton.addEventListener('click', (e) => {
                e.preventDefault();
                item.remove();
            });
        }
    }
}

function initializePositions(container) {
    Array.from(container.children).forEach((item, index) => {
        const position = item.querySelector('input[name$="[position]"]');

        if (position) {
            position.value = index;
        }
    });
}




function createMediaPreview(mimeType, url, container) {
    if (!url || !mimeType) {
        return;
    }

    let element;

    if (mimeType.startsWith('image/')) {
        element = new Image();
        element.src = url;
        element.style.maxWidth = '100%';

    } else if (mimeType === 'application/pdf') {
        element = document.createElement('iframe');
        element.src = url;

    } else if (mimeType.startsWith('video/')) {
        element = document.createElement('video');
        element.src = url;
        element.controls = true;

    } else if (mimeType.startsWith('audio/')) {
        element = document.createElement('audio');
        element.src = url;
        element.controls = true;
    }

    if (element) {
        container.appendChild(element, container.children[1]);
    }
}

function initializeMediaPreview(el) {
    const mimeType = el.dataset.mimeType;
    const url = el.value;
    const container = el.parentElement.querySelector('[data-form-type="file"]');

    createMediaPreview(mimeType, url, container);
}




/*
 * Table choice: the button opens a modal loading the admin list of the class. Links and forms in the modal are
 * loaded in the modal, so rows can also be created, edited and deleted there. The selection is kept here and only
 * written to the hidden inputs of the field on "Apply".
 */

function initializeTableChoice(field) {
    const button = field.querySelector('[data-table-choice-open]');

    // Bootstrap does not support a modal on top of another one
    if (field.closest('#admin-generator-picker')) {
        button.disabled = true;
        button.title = 'Not available in this dialog';
    }

    button.addEventListener('click', () => {
        window.adminGeneratorPicker ??= createAdminGeneratorPicker();
        window.adminGeneratorPicker.open(field, field.dataset.buttonLabel);
    });

    field.addEventListener('click', e => {
        const remove = e.target.closest('[data-table-choice-remove]');

        if (remove) {
            remove.closest('[data-value]').remove();
            field.dispatchEvent(new Event('change', {bubbles: true}));
        }
    });
}

function readTableChoice(field) {
    return new Map(Array.from(
        field.querySelectorAll('[data-table-choice-selection] > [data-value]'),
        group => [group.dataset.value, group.dataset.label],
    ));
}

function writeTableChoice(field, selection) {
    const select = 'select' === field.dataset.display;

    field.querySelector('[data-table-choice-selection]').replaceChildren(...Array.from(selection, ([value, label]) => {
        const group = document.createElement('span');
        group.dataset.value = value;
        group.dataset.label = label;

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = field.dataset.name;
        input.value = value;

        if (select) {
            group.append(input);

            return group;
        }

        group.className = 'btn-group';

        // The hidden input goes into the label, as .btn-group rounds its first and last child
        const text = document.createElement('span');
        text.className = 'btn btn-secondary pe-none';
        text.append(label, input);

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-secondary';
        remove.ariaLabel = 'Remove';
        remove.dataset.tableChoiceRemove = '';
        remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';

        group.append(text, remove);

        return group;
    }));

    if (select) {
        const labels = Array.from(selection.values());
        field.querySelector('[data-table-choice-summary]').textContent = labels.length
            ? `${field.dataset.buttonLabel}: ${labels.join(', ')}`
            : field.dataset.buttonLabel;
    }

    field.dispatchEvent(new Event('change', {bubbles: true}));
}

function createAdminGeneratorPicker() {
    const element = document.createElement('div');
    element.className = 'modal fade';
    element.id = 'admin-generator-picker';
    element.tabIndex = -1;
    element.innerHTML = `
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-picker-back hidden><i class="bi bi-arrow-left" aria-hidden="true"></i> Back</button>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary btn-sm" data-picker-apply>Apply</button>
                </div>
            </div>
        </div>`;

    // Outside of the form of the field, because forms must not be nested
    document.body.append(element);

    const body = element.querySelector('.modal-body');
    const backButton = element.querySelector('[data-picker-back]');
    const modal = bootstrap.Modal.getOrCreateInstance(element);

    // Per field: where the user is in the modal (url) and was before (history), kept until the page is reloaded
    const states = new WeakMap();
    let field = null;
    let state = null;
    let selection = null;
    let requests = 0;

    // Dialogs of TinyMCE editors in the modal would not get the focus because of the focus trap of Bootstrap
    document.addEventListener('focusin', e => {
        if (e.target.closest('.tox-tinymce, .tox-tinymce-aux, .moxman-window, .tam-assetmanager-root')) {
            e.stopImmediatePropagation();
        }
    });

    function removeEditors() {
        window.tinymce?.get()
            .filter(editor => body.contains(editor.getElement()))
            .forEach(editor => editor.remove());
    }

    /**
     * Loads url into the modal. With onlyResults, only the results of a list are replaced (if the page has them),
     * so the focus stays in its filter form.
     */
    async function load(url, options = {}, remember = true, onSuccess = null, onlyResults = false) {
        const request = ++requests;
        // While filtering, the filter form stays usable and keeps the focus
        const loading = (onlyResults && body.querySelector('[data-filter-results]')) || body;
        loading.inert = loading === body;
        loading.classList.add('opacity-50');

        let response;
        let html;
        try {
            response = await fetch(url, {
                ...options,
                cache: 'no-store',
                headers: {
                    'X-Admin-Generator-Modal': '1',
                    'X-Admin-Generator-Pick-Class': field.dataset.class,
                    'X-Admin-Generator-Pick-Multiple': field.dataset.multiple,
                },
            });
            html = await response.text();
        } catch (error) {
            if (request === requests) {
                body.inert = false;
                loading.classList.remove('opacity-50');
                body.insertAdjacentHTML('afterbegin', '<div class="alert alert-danger">Loading failed.</div>');
            }

            return;
        }

        // A newer request was started meanwhile
        if (request !== requests) {
            return;
        }

        if (remember && state.url && state.url !== response.url) {
            state.history.push(state.url);
        }
        // The URL after redirects
        state.url = response.url;

        if (response.ok) {
            onSuccess?.();
        }

        const newResults = onlyResults
            ? replaceFilterResults(body, new DOMParser().parseFromString(html, 'text/html'), results => {
                window.tinymce?.get()
                    .filter(editor => results.contains(editor.getElement()))
                    .forEach(editor => editor.remove());
            })
            : null;

        let initialized = body;
        if (newResults) {
            initialized = newResults;
        } else {
            removeEditors();
            body.innerHTML = html;
            body.scrollTop = 0;
        }
        body.inert = false;
        body.classList.remove('opacity-50');
        backButton.hidden = 0 === state.history.length;

        body.querySelectorAll('[data-admin-generator-pick]').forEach(input => {
            input.checked = selection.has(input.value);

            // E.g. the label was edited in the modal
            if (input.checked) {
                selection.set(input.value, input.dataset.label);
            }
        });

        adminGeneratorInitForm(initialized);
    }

    body.addEventListener('admin-generator:filter', e => {
        e.preventDefault();

        const form = e.target;
        const url = new URL(form.getAttribute('action') || state.url, state.url);
        url.search = e.detail.search;

        // Not remembered for the back button, the state of the filter form is in the URL anyway
        load(url, {}, false, null, true);
    });

    body.addEventListener('click', e => {
        const link = e.target.closest('a[href]');

        if (!link || e.defaultPrevented || 0 !== e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || link.target || link.hasAttribute('download')) {
            return;
        }

        const href = link.getAttribute('href');
        const url = new URL(href, state.url);

        if (href.startsWith('#') || url.origin !== location.origin) {
            return;
        }

        e.preventDefault();
        load(url);
    });

    body.addEventListener('submit', e => {
        // E.g. confirm() was cancelled
        if (e.defaultPrevented) {
            return;
        }

        const form = e.target;

        if ('dialog' === form.method) {
            return;
        }

        e.preventDefault();
        window.tinymce?.triggerSave();

        const url = new URL(form.getAttribute('action') || state.url, state.url);
        const data = new FormData(form, e.submitter);

        let onSuccess = null;
        if (e.submitter?.hasAttribute('data-admin-generator-delete')) {
            const input = form.closest('tr')?.querySelector('[data-admin-generator-pick]');
            onSuccess = () => input && selection.delete(input.value);
        }

        if ('get' === form.method) {
            url.search = new URLSearchParams(data).toString();
            load(url);
        } else {
            load(url, {method: 'POST', body: data}, true, onSuccess);
        }
    });

    body.addEventListener('change', e => {
        const input = e.target.closest('[data-admin-generator-pick]');

        if (!input) {
            return;
        }

        if ('1' !== field.dataset.multiple) {
            selection.clear();
        }

        if (input.checked) {
            selection.set(input.value, input.dataset.label);
        } else {
            selection.delete(input.value);
        }
    });

    backButton.addEventListener('click', () => {
        const url = state.history.pop();

        if (url) {
            load(url, {}, false);
        }
    });

    element.querySelector('[data-picker-apply]').addEventListener('click', () => {
        writeTableChoice(field, selection);
        modal.hide();
    });

    element.addEventListener('hidden.bs.modal', () => {
        removeEditors();
        body.replaceChildren();
    });

    return {
        open(newField, label) {
            field = newField;
            selection = readTableChoice(field);

            if (!states.has(field)) {
                states.set(field, {url: null, history: []});
            }
            state = states.get(field);

            element.ariaLabel = label;
            backButton.hidden = 0 === state.history.length;
            body.replaceChildren();
            modal.show();

            // Continues where the user was, but reloads it, because the rows may have changed
            load(state.url ?? field.dataset.url, {}, false);
        },
    };
}




adminGeneratorInitForm(document);

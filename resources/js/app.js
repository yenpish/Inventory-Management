const sidebarToggle = document.querySelector('[data-sidebar-toggle]');

function syncSidebarToggle() {
    if (!sidebarToggle) return;
    const compact = document.documentElement.dataset.sidebar === 'compact';
    const label = compact ? 'Expand sidebar' : 'Collapse sidebar';
    sidebarToggle.setAttribute('aria-expanded', String(!compact));
    sidebarToggle.setAttribute('aria-label', label);
    sidebarToggle.title = label;
    sidebarToggle.querySelector('[data-sidebar-toggle-label]').textContent = label;
}

syncSidebarToggle();
sidebarToggle?.addEventListener('click', () => {
    const preference = document.documentElement.dataset.sidebar === 'compact' ? 'expanded' : 'compact';
    document.documentElement.dataset.sidebar = preference;
    try { localStorage.setItem('inventory.sidebar', preference); } catch { /* Navigation still works without storage. */ }
    syncSidebarToggle();
});

const navigation = document.getElementById('mobile-navigation');
const navigationButton = document.querySelector('[data-open-navigation]');

if (navigation && navigationButton) {
    navigationButton.addEventListener('click', () => {
        navigation.showModal();
        navigationButton.setAttribute('aria-expanded', 'true');
    });
    navigation.addEventListener('close', () => navigationButton.setAttribute('aria-expanded', 'false'));
    navigation.addEventListener('click', (event) => {
        if (event.target === navigation) navigation.close();
    });
    window.matchMedia('(min-width: 1024px)').addEventListener('change', (event) => {
        if (event.matches && navigation.open) navigation.close();
    });
}

const quickFindForm = document.querySelector('[data-quick-find-form]');
const quickFindToggle = document.querySelector('[data-quick-find-toggle]');

if (quickFindForm && quickFindToggle) {
    const wideHeader = window.matchMedia('(min-width: 640px)');
    let expanded = quickFindForm.dataset.quickFindActive === 'true';
    const syncQuickFind = () => {
        quickFindForm.hidden = !wideHeader.matches && !expanded;
        quickFindToggle.hidden = wideHeader.matches;
        quickFindToggle.setAttribute('aria-expanded', String(!quickFindForm.hidden));
    };
    quickFindToggle.addEventListener('click', () => {
        expanded = !expanded;
        syncQuickFind();
        if (expanded) quickFindForm.querySelector('input').focus();
    });
    quickFindForm.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !wideHeader.matches) {
            event.preventDefault();
            expanded = false;
            syncQuickFind();
            quickFindToggle.focus();
        }
    });
    wideHeader.addEventListener('change', syncQuickFind);
    syncQuickFind();
}

document.querySelector('[data-password-toggle]')?.addEventListener('click', (event) => {
    const button = event.currentTarget;
    const password = document.getElementById(button.getAttribute('aria-controls'));
    const isVisible = password.type === 'password';
    password.type = isVisible ? 'text' : 'password';
    button.textContent = isVisible ? 'Hide' : 'Show';
    button.setAttribute('aria-pressed', String(isVisible));
});

document.querySelectorAll('form[data-submit-once]').forEach((form) => {
    form.addEventListener('submit', () => {
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach((button) => {
            button.dataset.disabledBeforeSubmit = String(button.disabled);
            button.disabled = true;
        });
    });
    window.addEventListener('pageshow', () => {
        form.removeAttribute('aria-busy');
        form.querySelectorAll('button').forEach((button) => {
            if (button.dataset.disabledBeforeSubmit !== undefined) {
                button.disabled = button.dataset.disabledBeforeSubmit === 'true';
                delete button.dataset.disabledBeforeSubmit;
            }
        });
    });
});

document.querySelectorAll('[data-stock-form]').forEach((form) => {
    const item = form.querySelector('[name="item_id"]');
    const location = form.querySelector('[name="location_id"]');
    const output = form.querySelector('[data-stock-available]');
    const availability = JSON.parse(form.dataset.availability);
    const minimum = form.querySelector('[name="minimum_quantity"]');
    const minimums = JSON.parse(form.dataset.minimums ?? '{}');
    let initialUpdate = true;
    const updateAvailability = () => {
        if (!item.value || !location.value) {
            output.textContent = (form.dataset.stockLabel ?? 'Available') + ': choose an item and location.';
            return;
        }
        const quantity = availability[item.value + ':' + location.value] ?? '0';
        const unit = item.selectedOptions[0].dataset.unit;
        output.textContent = (form.dataset.stockLabel ?? 'Available') + ': ' + quantity + ' ' + unit;
        if (minimum && (!initialUpdate || minimum.dataset.keepValue !== 'true')) {
            minimum.value = minimums[item.value + ':' + location.value] ?? '';
        }
        initialUpdate = false;
    };
    item.addEventListener('change', updateAvailability);
    location.addEventListener('change', updateAvailability);
    updateAvailability();
});

const selectionForm = document.querySelector('[data-record-selection]');
if (selectionForm) {
    const boxes = [...document.querySelectorAll('[data-record-select]')];
    const all = document.querySelector('[data-select-all]');
    const sync = () => {
        const selected = boxes.filter(box => box.checked).length;
        selectionForm.querySelector('[data-selected-count]').textContent = `${selected} selected`;
        selectionForm.querySelector('[data-selection-actions]').hidden = selected === 0;
        selectionForm.querySelectorAll('button').forEach(button => { button.disabled = selected === 0; });
        if (all) {
            all.checked = boxes.length > 0 && selected === boxes.length;
            all.indeterminate = selected > 0 && selected < boxes.length;
        }
    };
    selectionForm.querySelector('[data-clear-selection]')?.addEventListener('click', () => { boxes.forEach(box => { box.checked = false; }); sync(); });
    boxes.forEach(box => box.addEventListener('change', sync));
    all?.addEventListener('change', () => { boxes.forEach(box => { box.checked = all.checked; }); sync(); });
    window.addEventListener('pageshow', sync);
    sync();
}

document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));

document.querySelectorAll('[data-count-load]').forEach(form => {
    const location = form.querySelector('[data-count-location]');
    const loadedLocation = form.dataset.loadedLocation;
    const confirmation = document.querySelector('[data-count-location-confirm]');
    let pendingLocation = null;
    form.addEventListener('submit', event => {
        const worksheet = document.querySelector('[data-count-worksheet]');
        const hasInput = worksheet && [...worksheet.querySelectorAll('[data-count-input], [name="reason"]')].some(input => input.value.trim() !== '');
        if (!hasInput) { return; }
        event.preventDefault();
        pendingLocation = location.value;
        confirmation.querySelector('[data-count-pending-location]').textContent = location.selectedOptions[0].textContent.trim();
        location.value = loadedLocation;
        confirmation.returnValue = 'cancel';
        confirmation.showModal();
    });
    confirmation.addEventListener('close', () => {
        if (pendingLocation === null) { return; }
        const targetLocation = pendingLocation;
        pendingLocation = null;
        if (confirmation.returnValue === 'reload') {
            location.value = targetLocation;
            form.submit();
        } else {
            location.value = loadedLocation;
            location.focus();
        }
    });
});

// Keep counts across visible pages. Submit strings without PHP's input-field truncation.
document.querySelectorAll('[data-count-worksheet]').forEach(form => {
    const rows = [...form.querySelectorAll('[data-count-row]')];
    const inputs = [...form.querySelectorAll('[data-count-input]')];
    const controls = form.querySelector('[data-count-controls]');
    const search = form.querySelector('[data-count-search]');
    const previous = form.querySelector('[data-count-previous]');
    const next = form.querySelector('[data-count-next]');
    const status = form.querySelector('[data-count-page]');
    const payload = form.querySelector('[data-count-payload]');
    let page = 0;
    const update = () => {
        const query = search.value.trim().toLocaleLowerCase();
        const matches = rows.filter(row => row.cells[0].textContent.toLocaleLowerCase().includes(query));
        const pages = Math.max(1, Math.ceil(matches.length / 50));
        page = Math.max(0, Math.min(page, pages - 1));
        rows.forEach(row => { row.hidden = true; });
        matches.slice(page * 50, (page + 1) * 50).forEach(row => { row.hidden = false; });
        status.textContent = `${matches.length} ${matches.length === 1 ? 'item' : 'items'}` + (pages > 1 ? `, page ${page + 1} of ${pages}` : '');
        previous.hidden = pages === 1;
        next.hidden = pages === 1;
        previous.disabled = page === 0;
        next.disabled = page + 1 >= pages;
    };
    controls.hidden = false;
    search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); } });
    search.addEventListener('input', () => { page = 0; update(); });
    previous.addEventListener('click', () => { page--; update(); });
    next.addEventListener('click', () => { page++; update(); });
    form.addEventListener('submit', () => {
        const counts = {};
        inputs.forEach(input => {
            if (input.value.trim() !== '') { counts[input.dataset.itemId] = input.value; }
            input.disabled = true;
        });
        payload.value = JSON.stringify(counts);
        payload.disabled = false;
    });
    window.addEventListener('pageshow', () => { inputs.forEach(input => { input.disabled = false; }); payload.disabled = true; });
    update();
});
import './stock-issue-batch';

document.querySelectorAll('[data-export-menu]').forEach((menu) => {
    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target) || event.target.closest('a')) { menu.open = false; }
    });
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    window.addEventListener('pageshow', () => { menu.open = false; });
});

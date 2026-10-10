import Alpine from '@alpinejs/csp';

window.Alpine = Alpine;

Alpine.data('shell', () => ({
    mobileMenuOpen: false,
    userMenuOpen: false,
    dark: localStorage.getItem('theme') === 'dark'
        || (!localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches),
    init() {
        this.applyTheme();
        this.$watch('dark', () => this.applyTheme());
    },
    applyTheme() {
        document.documentElement.classList.toggle('dark', this.dark);
        localStorage.setItem('theme', this.dark ? 'dark' : 'light');
    },
    toggleTheme() {
        this.dark = !this.dark;
    },
}));

// Keep transaction deletion compatible with Alpine's strict CSP build.  The
// delete buttons pass their target through data attributes; no inline
// assignments are evaluated by the browser.
Alpine.data('transactionDelete', () => ({
    visible: false,
    deleteUrl: '',
    deleteLabel: '',
    deleteKind: '',
    init() {
        const initial = this.$root.dataset;
        this.deleteUrl = initial.deleteUrl || '';
        this.deleteLabel = initial.deleteLabel || '';
        this.deleteKind = initial.deleteKind || '';
        this.visible = initial.deleteOpen === '1' && Boolean(this.deleteUrl);
    },
    open(event) {
        const trigger = event?.currentTarget;
        if (! trigger) return;
        this.deleteUrl = trigger.dataset.deleteUrl || '';
        this.deleteLabel = trigger.dataset.deleteLabel || '';
        this.deleteKind = trigger.dataset.deleteKind || '';
        this.visible = Boolean(this.deleteUrl);
    },
    close() {
        this.visible = false;
    },
}));

// Bulk recycle-bin actions keep confirmation and selection logic in the
// external CSP-safe Alpine bundle.  The same form handles restore and
// permanent deletion; the server requires the current password for deletion.
Alpine.data('recycleBinActions', () => ({
    toggleAll(event) {
        const checked = Boolean(event?.currentTarget?.checked);
        this.$root.querySelectorAll('input[data-recycle-id]').forEach((input) => {
            input.checked = checked;
        });
    },
    prepare(event) {
        const submitter = event?.submitter;
        const action = submitter?.value || '';
        const all = submitter?.dataset?.all === '1';
        const selected = Array.from(this.$root.querySelectorAll('input[data-recycle-id]:checked'));

        if (!all && selected.length === 0) {
            event.preventDefault();
            window.alert('Select at least one item first.');
            return;
        }

        if (all) {
            let allInput = event.currentTarget.querySelector('input[name="all"]');
            if (!allInput) {
                allInput = document.createElement('input');
                allInput.type = 'hidden';
                allInput.name = 'all';
                event.currentTarget.appendChild(allInput);
            }
            allInput.value = '1';
        } else {
            event.currentTarget.querySelector('input[name="all"]')?.remove();
        }

        event.currentTarget.querySelectorAll('input[data-bulk-hidden="1"]').forEach((input) => input.remove());
        if (!all) {
            selected.forEach((checkbox) => {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'ids[]';
                hidden.value = checkbox.dataset.recycleId || '';
                hidden.dataset.bulkHidden = '1';
                event.currentTarget.appendChild(hidden);
            });
        }

        if (action === 'delete' && !window.confirm(all
            ? 'Permanently delete every item in this recycle bin? This cannot be undone.'
            : 'Permanently delete the selected items? This cannot be undone.')) {
            event.preventDefault();
        }
    },
}));

function initializeGlobalSearch() {
    const trigger = document.getElementById('global-search-trigger');
    const overlay = document.getElementById('global-search-overlay');
    const input = document.getElementById('global-search-input');
    const closeButton = document.getElementById('global-search-close');
    const loadingIndicator = document.getElementById('global-search-loading');
    const resultsContainer = document.getElementById('global-search-results');
    const errorMessage = document.getElementById('global-search-error');
    const emptyMessage = document.getElementById('global-search-empty');
    const commandsLabel = document.getElementById('global-search-commands-label');
    const commandsData = document.getElementById('global-search-commands');

    if (!trigger || !overlay || !input || !closeButton || !loadingIndicator || !resultsContainer || !errorMessage || !emptyMessage || !commandsLabel) return;

    let commands = [];
    try {
        commands = JSON.parse(commandsData?.textContent || '[]');
    } catch {
        commands = [];
    }

    const searchUrl = overlay.dataset.searchUrl;
    let searchResults = [];
    let selectedIndex = 0;
    let debounceTimer = null;
    let requestController = null;
    let requestSequence = 0;
    let loading = false;
    let error = '';

    const setVisible = (element, visible) => element.classList.toggle('hidden', !visible);
    const currentItems = () => input.value.trim().length >= 2 ? searchResults : commands;

    const updateSelection = () => {
        resultsContainer.querySelectorAll('button').forEach((button, index) => {
            button.classList.toggle('bg-slate-100', index === selectedIndex);
            button.classList.toggle('dark:bg-slate-800', index === selectedIndex);
        });
    };

    const goToItem = (item) => {
        if (item?.url) window.location.assign(item.url);
    };

    const resultButton = (item, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'flex w-full items-center gap-4 rounded-xl p-3 text-left';

        const icon = document.createElement('span');
        icon.className = 'grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-indigo-50 text-xs font-bold text-indigo-600 dark:bg-indigo-950';
        icon.textContent = String(item.type || 'Item').substring(0, 3).toUpperCase();

        const copy = document.createElement('span');
        copy.className = 'min-w-0 flex-1';
        const title = document.createElement('span');
        title.className = 'block truncate font-semibold';
        title.textContent = item.title || '';
        const subtitle = document.createElement('span');
        subtitle.className = 'block truncate text-xs text-slate-500';
        subtitle.textContent = item.subtitle || '';
        copy.append(title, subtitle);

        const type = document.createElement('span');
        type.className = 'text-xs text-slate-400';
        type.textContent = item.type || '';

        button.append(icon, copy, type);
        button.addEventListener('mouseenter', () => {
            selectedIndex = index;
            updateSelection();
        });
        button.addEventListener('click', () => goToItem(item));
        return button;
    };

    const render = () => {
        const term = input.value.trim();
        const items = currentItems();
        resultsContainer.replaceChildren(...items.map(resultButton));
        selectedIndex = items.length ? Math.min(selectedIndex, items.length - 1) : 0;
        updateSelection();
        setVisible(loadingIndicator, loading);
        errorMessage.textContent = error;
        setVisible(errorMessage, Boolean(error));
        setVisible(emptyMessage, term.length >= 2 && !loading && !error && items.length === 0);
        setVisible(commandsLabel, term.length < 2);
    };

    const cancelSearch = () => {
        requestSequence += 1;
        requestController?.abort();
        requestController = null;
        if (debounceTimer) window.clearTimeout(debounceTimer);
        debounceTimer = null;
        loading = false;
    };

    const closeSearch = () => {
        cancelSearch();
        input.value = '';
        searchResults = [];
        error = '';
        selectedIndex = 0;
        overlay.hidden = true;
        overlay.setAttribute('aria-hidden', 'true');
        trigger.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('overflow-hidden');
        render();
        trigger.focus();
    };

    const openSearch = () => {
        error = '';
        overlay.hidden = false;
        overlay.setAttribute('aria-hidden', 'false');
        trigger.setAttribute('aria-expanded', 'true');
        document.body.classList.add('overflow-hidden');
        render();
        window.requestAnimationFrame(() => input.focus());
    };

    const search = async () => {
        const term = input.value.trim();
        const sequence = ++requestSequence;
        requestController?.abort();
        requestController = null;
        selectedIndex = 0;
        error = '';

        if (term.length < 2) {
            searchResults = [];
            loading = false;
            render();
            return;
        }

        const controller = new AbortController();
        requestController = controller;
        loading = true;
        searchResults = [];
        render();
        let timedOut = false;
        const timeout = window.setTimeout(() => {
            timedOut = true;
            controller.abort();
        }, 8000);

        try {
            const response = await fetch(`${searchUrl}?q=${encodeURIComponent(term)}`, {
                headers: {'Accept': 'application/json'},
                signal: controller.signal,
            });
            if (!response.ok) throw new Error(`Search request failed with status ${response.status}`);
            const payload = await response.json();
            if (sequence === requestSequence) searchResults = Array.isArray(payload.data) ? payload.data : [];
        } catch (searchError) {
            if (sequence === requestSequence) {
                searchResults = [];
                error = timedOut ? 'Search took too long. Please try again.' : 'Search is temporarily unavailable.';
            }
        } finally {
            window.clearTimeout(timeout);
            if (sequence === requestSequence) {
                loading = false;
                requestController = null;
                render();
            }
        }
    };

    trigger.addEventListener('click', openSearch);
    closeButton.addEventListener('click', closeSearch);
    overlay.addEventListener('click', (event) => {
        if (event.target === overlay) closeSearch();
    });
    input.addEventListener('input', () => {
        if (debounceTimer) window.clearTimeout(debounceTimer);
        if (input.value.trim().length < 2) {
            cancelSearch();
            searchResults = [];
            error = '';
            selectedIndex = 0;
            render();
            return;
        }
        debounceTimer = window.setTimeout(search, 250);
    });
    input.addEventListener('keydown', (event) => {
        const items = currentItems();
        if (event.key === 'ArrowDown' && items.length) {
            event.preventDefault();
            selectedIndex = (selectedIndex + 1) % items.length;
            updateSelection();
        }
        if (event.key === 'ArrowUp' && items.length) {
            event.preventDefault();
            selectedIndex = (selectedIndex - 1 + items.length) % items.length;
            updateSelection();
        }
        if (event.key === 'Enter' && items[selectedIndex]) {
            event.preventDefault();
            goToItem(items[selectedIndex]);
        }
    });
    window.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openSearch();
        }
        if (event.key === 'Escape' && !overlay.hidden) closeSearch();
        if (event.altKey && ['i', 'p'].includes(event.key.toLowerCase())) {
            const commandKey = event.key.toLowerCase() === 'i' ? 'invoice' : 'payment';
            const command = commands.find((item) => item.key === commandKey);
            if (command) {
                event.preventDefault();
                goToItem(command);
            }
        }
    });

    render();
}

function initializePageBackButton() {
    const button = document.getElementById('page-back-button');
    if (!button) return;

    button.addEventListener('click', () => {
        const fallback = button.dataset.fallbackUrl || '/dashboard';
        if (window.history.length > 1 && document.referrer) {
            try {
                const referrer = new URL(document.referrer);
                if (referrer.origin === window.location.origin && !referrer.pathname.startsWith('/login')) {
                    window.history.back();
                    return;
                }
            } catch {
                // Use the safe dashboard fallback below.
            }
        }
        window.location.assign(fallback);
    });
}

Alpine.data('customerForm', (duplicateUrl) => ({
    matches: [],
    checking: false,
    shippingSame: true,
    async checkDuplicates() {
        const form = new FormData(this.$root);
        const params = new URLSearchParams();
        ['name', 'primary_phone', 'secondary_phone', 'email', 'tax_id'].forEach((key) => {
            if (form.get(key)) params.set(key, form.get(key));
        });
        if (!params.toString()) return;
        this.checking = true;
        try {
            const response = await fetch(`${duplicateUrl}?${params}`, {headers: {'Accept': 'application/json'}});
            if (response.ok) this.matches = (await response.json()).data;
        } finally {
            this.checking = false;
        }
    },
}));

Alpine.data('customerMergePicker', (searchUrl) => ({
    query: '',
    results: [],
    selected: null,
    async search() {
        if (this.query.trim().length < 2) {
            this.results = [];
            return;
        }
        const response = await fetch(`${searchUrl}?q=${encodeURIComponent(this.query)}`, {headers: {'Accept': 'application/json'}});
        if (response.ok) this.results = (await response.json()).data;
    },
    choose(customer) {
        this.selected = customer;
        this.query = `${customer.code} — ${customer.name}`;
        this.results = [];
    },
    validateSelection(event) {
        if (!this.selected) event.preventDefault();
    },
}));

Alpine.data('inventoryTransfer', () => ({
    items: [{product_id: '', quantity: '1'}],
    add() { this.items.push({product_id: '', quantity: '1'}); },
    remove(index) { if (this.items.length > 1) this.items.splice(index, 1); },
}));

Alpine.data('invoiceEditor', () => ({
    products: [],
    rows: [],
    charges: [],
    taxMode: 'standard',
    invoiceDiscountType: '',
    invoiceDiscountValue: 0,
    shippingCharge: 0,
    roundOff: 0,
    barcode: '',
    totals: {subtotal: 0, discount: 0, tax: 0, grand: 0},
    init() {
        let config = {};
        try {
            config = JSON.parse(this.$root.querySelector('[data-editor-data]')?.textContent || '{}');
        } catch {
            config = {};
        }
        this.products = Array.isArray(config.products) ? config.products : [];
        const initialRows = Array.isArray(config.rows) ? config.rows : [];
        this.rows = initialRows.length ? initialRows : [{product_id: '', stock_location_id: '', description: '', quantity: 1, rate: 0, discount_type: '', discount_value: 0, tax_rate: 0, tax_inclusive: 0}];
        const initialCharges = Array.isArray(config.initial?.charges) ? config.initial.charges : [];
        this.charges = initialCharges.map((charge) => ({
            label: String(charge?.label || ''),
            amount: Number(charge?.amount || 0),
        }));
        this.taxMode = this.$root.querySelector('[name="tax_mode"]')?.value || 'standard';
        this.invoiceDiscountType = String(config.initial?.invoice_discount_type || '');
        this.invoiceDiscountValue = Number(config.initial?.invoice_discount_value || 0);
        this.shippingCharge = Number(config.initial?.shipping_charge || 0);
        this.roundOff = Number(config.initial?.round_off || 0);
        this.recalculate();
    },
    add() { this.rows.push({product_id: '', stock_location_id: '', description: '', quantity: 1, rate: 0, discount_type: '', discount_value: 0, tax_rate: 0, tax_inclusive: 0}); },
    remove(index) { if (this.rows.length > 1) this.rows.splice(index, 1); this.recalculate(); },
    choose(row) {
        const product = this.products.find((item) => String(item.id) === String(row.product_id));
        if (!product) return;
        row.description = product.name;
        row.rate = Number(product.sale_price);
        row.tax_rate = Number(product.tax_rate || 0);
        row.tax_inclusive = product.tax_inclusive ? 1 : 0;
        this.recalculate();
    },
    scan() {
        const product = this.products.find((item) => item.barcode && item.barcode === this.barcode.trim());
        if (!product) {
            window.alert('No active product matches that barcode.');
            return;
        }
        const blank = this.rows.find((row) => !row.product_id);
        const row = blank || {product_id: '', stock_location_id: '', description: '', quantity: 1, rate: 0, discount_type: '', discount_value: 0, tax_rate: 0, tax_inclusive: 0};
        if (!blank) this.rows.push(row);
        row.product_id = product.id;
        this.choose(row);
        this.barcode = '';
    },
    lineTotal(row) {
        return Number(row._lineTotal || 0);
    },
    addCharge() {
        this.charges.push({label: '', amount: 0});
        this.$nextTick(() => this.recalculate());
    },
    removeCharge(index) {
        this.charges.splice(index, 1);
        this.recalculate();
    },
    chargesTotal() {
        return this.charges.reduce((sum, charge) => sum + Math.max(0, Number(charge.amount || 0)), 0);
    },
    recalculate() {
        const round = (value) => Math.round((value + Number.EPSILON) * 100) / 100;
        const prepared = this.rows.map((row) => {
            const gross = round(Math.max(0, Number(row.quantity || 0) * Number(row.rate || 0)));
            const value = Math.max(0, Number(row.discount_value || 0));
            const discount = Math.min(gross, row.discount_type === 'percentage' ? round(gross * value / 100) : row.discount_type === 'flat' ? value : 0);
            return {row, gross, discount: round(discount), net: round(gross - discount)};
        });
        const subtotal = round(prepared.reduce((sum, item) => sum + item.gross, 0));
        const afterItem = round(prepared.reduce((sum, item) => sum + item.net, 0));
        const discountValue = Math.max(0, Number(this.invoiceDiscountValue || 0));
        const invoiceDiscount = Math.min(afterItem, this.invoiceDiscountType === 'percentage' ? round(afterItem * discountValue / 100) : this.invoiceDiscountType === 'flat' ? discountValue : 0);
        let remaining = round(invoiceDiscount);
        let tax = 0;
        let lineTotal = 0;
        prepared.forEach((item, index) => {
            const share = index === prepared.length - 1 ? remaining : afterItem > 0 ? Math.min(remaining, round(item.net * invoiceDiscount / afterItem)) : 0;
            remaining = round(remaining - share);
            const net = round(item.net - share);
            const rate = this.taxMode === 'none' ? 0 : Math.max(0, Math.min(100, Number(item.row.tax_rate || 0)));
            const inclusive = Number(item.row.tax_inclusive) === 1;
            const itemTax = inclusive && rate > 0 ? round(net - round(net / (1 + rate / 100))) : round(net * rate / 100);
            item.row._lineTotal = inclusive ? net : round(net + itemTax);
            tax = round(tax + itemTax);
            lineTotal = round(lineTotal + item.row._lineTotal);
        });
        this.totals = {
            subtotal,
            discount: round(prepared.reduce((sum, item) => sum + item.discount, 0) + invoiceDiscount),
            tax,
            grand: round(lineTotal + Math.max(0, Number(this.shippingCharge || 0)) + this.chargesTotal() + Number(this.roundOff || 0)),
        };
    },
    money(value) { return Number(value || 0).toFixed(2); },
}));

Alpine.data('customerProductBreakdown', () => ({
    categories: [],
    active: '',
    init() {
        let config = {};
        try {
            config = JSON.parse(this.$root.querySelector('[data-breakdown-data]')?.textContent || '{}');
        } catch {
            config = {};
        }
        this.categories = Array.isArray(config.categories) ? config.categories : [];
        this.active = this.categories[0]?.key || '';
    },
    activeCategory() {
        return this.categories.find((category) => category.key === this.active) || this.categories[0] || {products: []};
    },
    activeProducts() {
        return this.activeCategory().products || [];
    },
    number(value) {
        return Number(value || 0).toLocaleString(undefined, {maximumFractionDigits: 4});
    },
    money(value) {
        return Number(value || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    },
}));

Alpine.data('paymentForm', () => ({
    amount: 0,
    allocations: {},
    init() {
        let config = {};
        try {
            config = JSON.parse(this.$root.querySelector('[data-payment-data]')?.textContent || '{}');
        } catch {
            config = {};
        }
        this.amount = Number(config.amount || 0);
        this.allocations = config.allocations && typeof config.allocations === 'object' ? config.allocations : {};
    },
    allocated() { return Object.values(this.allocations).reduce((sum, value) => sum + Number(value || 0), 0); },
    unallocated() { return Math.max(0, this.amount - this.allocated()); },
}));

Alpine.data('invoiceSharing', () => ({
    config: {},
    visible: false,
    status: '',
    init() {
        this.config = this.$root.dataset;
    },
    open() {
        this.status = '';
        this.visible = true;
    },
    close() {
        this.visible = false;
        this.status = '';
    },
    async sharePdf() {
        this.status = 'Preparing the PDF…';
        try {
            const response = await fetch(this.config.pdfUrl, {headers: {'Accept': 'application/pdf'}});
            if (!response.ok) throw new Error('PDF request failed');
            const blob = await response.blob();
            const file = new File([blob], `${this.config.invoiceNumber || 'invoice'}.pdf`, {type: 'application/pdf'});
            if (navigator.share && navigator.canShare?.({files: [file]})) {
                await navigator.share({title: `Bill ${this.config.invoiceNumber || ''}`.trim(), text: `Bill ${this.config.invoiceNumber || ''} for ${this.config.customerName || 'customer'}`.trim(), files: [file]});
                this.status = 'Share sheet opened.';
                return;
            }
            if (navigator.share) {
                await navigator.share({title: `Bill ${this.config.invoiceNumber || ''}`.trim(), text: `Bill ${this.config.invoiceNumber || ''} for ${this.config.customerName || 'customer'}`.trim(), url: this.config.pdfUrl});
                this.status = 'Share sheet opened with the secure PDF link.';
                return;
            }
            window.open(this.config.whatsappUrl || this.config.pdfUrl, '_blank', 'noopener');
            this.status = this.config.whatsappUrl ? 'WhatsApp opened with the bill link.' : 'The secure PDF link opened.';
        } catch (error) {
            if (error?.name === 'AbortError') {
                this.status = '';
                return;
            }
            window.open(this.config.whatsappUrl || this.config.pdfUrl, '_blank', 'noopener');
            this.status = this.config.whatsappUrl ? 'WhatsApp opened with the bill link.' : 'The secure PDF link opened.';
        }
    },
}));

Alpine.data('purchaseEditor', () => ({
    products: [],
    rows: [],
    additional: 0,
    roundOff: 0,
    totals: {subtotal: 0, discount: 0, tax: 0, grand: 0},
    init() {
        let config = {};
        try {
            config = JSON.parse(this.$root.querySelector('[data-editor-data]')?.textContent || '{}');
        } catch {
            config = {};
        }
        this.products = Array.isArray(config.products) ? config.products : [];
        const initialRows = Array.isArray(config.rows) ? config.rows : [];
        this.rows = initialRows.length ? initialRows : [{product_id: '', stock_location_id: '', description: '', quantity: 1, rate: 0, discount_amount: 0}];
        this.additional = Number(config.initial?.additional_charge || 0);
        this.roundOff = Number(config.initial?.round_off || 0);
        this.recalculate();
    },
    add() { this.rows.push({product_id: '', stock_location_id: '', description: '', quantity: 1, rate: 0, discount_amount: 0}); },
    remove(index) { if (this.rows.length > 1) this.rows.splice(index, 1); this.recalculate(); },
    choose(row) {
        const product = this.products.find((item) => String(item.id) === String(row.product_id));
        if (!product) return;
        row.description = product.name;
        row.rate = Number(product.purchase_price || 0);
        row.stock_location_id = product.default_stock_location_id || '';
        this.recalculate();
    },
    recalculate() {
        let subtotal = 0;
        let discount = 0;
        let tax = 0;
        this.rows.forEach((row) => {
            const product = this.products.find((item) => String(item.id) === String(row.product_id));
            const gross = Math.max(0, Number(row.quantity || 0) * Number(row.rate || 0));
            const lineDiscount = Math.min(gross, Number(row.discount_amount || 0));
            subtotal += gross;
            discount += lineDiscount;
            tax += (gross - lineDiscount) * Number(product?.tax_rate?.rate || 0) / 100;
        });
        this.totals = {subtotal, discount, tax, grand: subtotal - discount + tax + Number(this.additional || 0) + Number(this.roundOff || 0)};
    },
    money(value) { return Number(value || 0).toFixed(2); },
}));

Alpine.data('voucherEditor', () => ({
    rows: [],
    init() {
        let config = {};
        try {
            config = JSON.parse(this.$root.querySelector('[data-editor-data]')?.textContent || '{}');
        } catch {
            config = {};
        }
        const initialRows = Array.isArray(config.rows) ? config.rows : [];
        this.rows = initialRows.length ? initialRows : [
        {account_id: '', debit: '', credit: '', customer_id: '', supplier_id: '', description: ''},
        {account_id: '', debit: '', credit: '', customer_id: '', supplier_id: '', description: ''},
        ];
    },
    add() { this.rows.push({account_id: '', debit: '', credit: '', customer_id: '', supplier_id: '', description: ''}); },
    remove(index) { if (this.rows.length > 2) this.rows.splice(index, 1); },
    setDebit(row) { if (Number(row.debit) > 0) row.credit = ''; },
    setCredit(row) { if (Number(row.credit) > 0) row.debit = ''; },
    debits() { return this.rows.reduce((sum, row) => sum + Number(row.debit || 0), 0); },
    credits() { return this.rows.reduce((sum, row) => sum + Number(row.credit || 0), 0); },
    difference() { return this.debits() - this.credits(); },
}));

Alpine.start();
initializeGlobalSearch();
initializePageBackButton();

if ('serviceWorker' in navigator && window.location.protocol === 'https:') {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

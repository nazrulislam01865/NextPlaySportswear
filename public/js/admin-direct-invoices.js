// Route-local admin direct-invoice editor. All prices and quantities on this
// screen are preview-only; the server validates and recalculates before save.
(() => {
    'use strict';
    const toMinor = value => {
        const match = String(value ?? '').trim().match(/^(\d+)(?:\.(\d{0,2}))?$/);
        if (!match) return 0;
        const minor = Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
        return Number.isSafeInteger(minor) ? minor : 0;
    };
    const number = (value, fallback = 0) => {
        const n = Number(value);
        return Number.isSafeInteger(n) && n >= 0 ? n : fallback;
    };
    const presetLabels = ['Size', 'Material', 'Print', 'Colour', 'Product details / size breakdown'];
    const defaultSpecs = () => presetLabels.map(label => ({label, value: '', fixed: true, errorIndex: null}));
    const normalizeSpecs = specs => {
        const values = specs && typeof specs === 'object' ? Object.entries(specs) : [];
        return values.length ? values.map(([index, spec]) => {
            const value = spec && typeof spec === 'object' ? spec : {};
            return {label: String(value.label ?? ''), value: String(value.value ?? ''), fixed: presetLabels.includes(String(value.label ?? '')), errorIndex: String(value.validation_index ?? index)};
        }) : defaultSpecs();
    };
    function stringAddress(value) {
        return typeof value === 'string' ? value : '';
    }

    // Reuse the admin Media Upload dropzone for a single private multipart
    // attachment. A selected file remains local until the draft is saved.
    window.directInvoiceArtwork = row => ({
        dragging: false,
        busy: false,
        fileName: '',
        fileType: '',
        fileSize: '',
        error: '',
        browse() { this.$refs.input.click(); },
        isFileDrag(event) { return Array.from(event.dataTransfer?.types ?? []).includes('Files'); },
        startDrag(event) { this.dragging = this.isFileDrag(event); },
        endDrag(event) {
            if (!event.currentTarget.contains(event.relatedTarget)) this.dragging = false;
        },
        drop(event) {
            this.dragging = false;
            const files = event.dataTransfer?.files;
            if (!files?.length) return;
            if (!this.validate(files)) return;
            try {
                // Assign the native FileList so ordinary form validation and
                // Laravel's multipart upload limits still apply.
                const transfer = new DataTransfer();
                transfer.items.add(files[0]);
                this.$refs.input.files = transfer.files;
                this.accept(files[0]);
            } catch (_) {
                this.error = 'Drag and drop is unavailable in this browser. Use Browse Files to select the attachment.';
            }
        },
        choose(files) {
            // Cancelling the picker keeps any existing saved attachment.
            if (!files?.length) return;
            if (!this.validate(files)) {
                this.$refs.input.value = '';
                this.fileName = this.fileType = this.fileSize = '';
                return;
            }
            this.accept(files[0]);
            this.$nextTick(() => this.$refs.replace?.focus());
        },
        validate(files) {
            this.error = '';
            if (files.length !== 1) {
                this.error = 'Choose one artwork or requirement file for this item.';
                return false;
            }
            const file = files[0];
            if (!/\.(pdf|jpe?g|png|webp)$/i.test(file.name)) {
                this.error = 'Choose a PDF, JPG, JPEG, PNG or WebP file.';
                return false;
            }
            if (!file.size || file.size > 25 * 1024 * 1024) {
                this.error = 'Choose a non-empty file no larger than 25 MB.';
                return false;
            }
            const others = Array.from(this.$refs.input.form.querySelectorAll('[data-direct-invoice-artwork-input]'))
                .filter(input => input !== this.$refs.input)
                .reduce((sum, input) => sum + (input.files?.[0]?.size || 0), 0);
            if (others + file.size > 50 * 1024 * 1024) {
                this.error = 'Total new artwork uploads cannot exceed 50 MB per invoice. Remove a file or choose a smaller one.';
                return false;
            }
            return true;
        },
        savedType(name) {
            const extension = String(name ?? '').split('.').pop().toUpperCase();
            return /^(PDF|JPG|JPEG|PNG|WEBP)$/.test(extension) ? extension : 'File';
        },
        formatFileSize(bytes) {
            if (!Number.isSafeInteger(bytes) || bytes <= 0) return '';
            if (bytes < 1024) return bytes+' B';
            if (bytes < 1024 * 1024) return Math.round(bytes / 1024)+' KB';
            return (bytes / (1024 * 1024)).toFixed(1)+' MB';
        },
        accept(file) {
            this.fileName = file.name;
            this.fileType = this.savedType(file.name);
            this.fileSize = this.formatFileSize(file.size);
            row.remove_artwork = false;
            this.error = '';
        },
        remove() {
            this.error = '';
            if (this.fileName) {
                // Cancelling a replacement restores the previously saved file.
                this.$refs.input.value = '';
                this.fileName = this.fileType = this.fileSize = '';
                row.remove_artwork = false;
            } else if (row.artwork_name) {
                row.remove_artwork = true;
            }
            this.$nextTick(() => {
                if (row.remove_artwork && row.artwork_name) this.$refs.undo?.focus();
                else if (row.artwork_name) this.$refs.replace?.focus();
                else this.$root.querySelector('.np-mu-browse')?.focus();
            });
        },
        undoRemove() {
            row.remove_artwork = false;
            this.error = '';
            this.$nextTick(() => this.$refs.replace?.focus());
        },
    });

    window.directInvoiceEditor = (initial = {}, config = {}) => {
        // Keep timers and native AbortController outside the Alpine reactive object.
        let remoteAreaTimer = null;
        let remoteAreaRequest = null;
        let remoteAreaKey = '';
        const cancelRemoteArea = () => {
            if (remoteAreaTimer !== null) clearTimeout(remoteAreaTimer);
            remoteAreaTimer = null;
            remoteAreaRequest?.abort();
            remoteAreaRequest = null;
            remoteAreaKey = '';
        };
        return ({

        customerId: String(initial.user_id ?? ''),
        customerLabel: [initial.customer_name, initial.customer_email].filter(Boolean).join(' · '),
        customerName: String(initial.customer_name ?? ''),
        customerEmail: String(initial.customer_email ?? ''),
        company: String(initial.company ?? ''),
        phone: String(initial.customer_phone ?? ''),
        country: config.selectedCountry && config.selectedCountry.id === initial.country ? String(initial.country ?? '') : '',
        countryLabel: config.selectedCountry && config.selectedCountry.id === initial.country ? String(config.selectedCountry.label ?? '') : '',
        billingAddress: stringAddress(initial.billing_address),
        shippingAddress: stringAddress(initial.shipping_address),
        postalCode: String(initial.postal_code ?? ''),
        deliveryState: String(initial.state ?? ''),
        deliveryCity: String(initial.city ?? ''),
        remoteAreaStatus: 'idle',
        currency: config.selectedCurrency && config.selectedCurrency.id === initial.currency ? String(initial.currency) : '',
        currencyLabel: config.selectedCurrency && config.selectedCurrency.id === initial.currency ? String(config.selectedCurrency.label ?? '') : '',
        issueDate: String(initial.issue_date ?? ''),
        shipping: String(initial.shipping ?? '0.00'),
        remoteFee: String(initial.remote_fee ?? '0.00'),
        discount: String(initial.discount ?? '0.00'),
        taxRate: String(initial.tax_rate ?? '0'),
        depositPercent: String(initial.deposit_percent ?? '100'),
        terms: String(initial.terms ?? ''),
        rows: [],
        nextKey: 0,
        init() {
            const values = Object.values(initial.items ?? {}).filter(row => row && typeof row === 'object');
            if (values.length) values.forEach((row, index) => this.addRow(row.source_type || 'catalogue', {...row, errorIndex: String(row.validation_index ?? index)}));
            else this.addRow('catalogue');
            if (config.remoteAreaStatusUrl) this.queueRemoteAreaCheck();
        },
        destroy() { cancelRemoteArea(); },
        queueRemoteAreaCheck(force = false) {
            if (!config.remoteAreaStatusUrl) return;
            const payload = {
                country: String(this.country || '').trim().toUpperCase(),
                postal_code: String(this.postalCode || '').trim(),
                state: String(this.deliveryState || '').trim(),
                city: String(this.deliveryCity || '').trim(),
            };
            if (!/^[A-Z]{2}$/.test(payload.country) || payload.postal_code.replace(/[^A-Za-z0-9]/g,'').length < 3 ||
                payload.postal_code.length > 30 || !/^[A-Za-z0-9 -]+$/.test(payload.postal_code)) {
                cancelRemoteArea();
                this.remoteAreaStatus = 'idle';
                return;
            }
            const key = JSON.stringify(payload);
            if (key === remoteAreaKey && !force) return;
            cancelRemoteArea();
            remoteAreaKey = key;
            this.remoteAreaStatus = 'pending';
            remoteAreaTimer = setTimeout(async () => {
                remoteAreaTimer = null;
                const controller = new AbortController();
                remoteAreaRequest = controller;
                try {
                    const url = new URL(config.remoteAreaStatusUrl, window.location.href);
                    if (url.origin !== window.location.origin) throw new Error('Invalid check endpoint');
                    const response = await fetch(url.href, {
                        method:'POST', credentials:'same-origin', signal:controller.signal,
                        headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':config.csrfToken || ''},
                        body:JSON.stringify(payload)
                    });
                    if (!response.ok) throw new Error('Remote-area check failed');
                    const result = await response.json();
                    if (remoteAreaRequest !== controller || controller.signal.aborted || remoteAreaKey !== key) return;
                    if (typeof result.remote !== 'boolean') throw new Error('Invalid check result');
                    this.remoteAreaStatus = result.remote ? 'remote' : 'standard';
                } catch (e) {
                    if (remoteAreaRequest === controller && !controller.signal.aborted && remoteAreaKey === key) {
                        this.remoteAreaStatus = 'error';
                        remoteAreaKey = '';
                    }
                } finally {
                    if (remoteAreaRequest === controller) remoteAreaRequest = null;
                }
            },350);
        },
        addRow(type = 'catalogue', row = {}) {
            if (this.rows.length >= (config.maxItems || 30)) return;
            this.rows.push({
                key: ++this.nextKey,
                errorIndex: row.errorIndex ?? null,
                id: String(row.id ?? ''),
                source_type: type === 'custom' ? 'custom' : 'catalogue',
                item_type: row.item_type === 'sample' ? 'sample' : 'regular',
                product_id: String(row.product_id ?? ''),
                image_url: String(row.image_url ?? ''),
                name: String(row.name ?? ''),
                sku: String(row.sku ?? ''),
                category: String(row.category ?? ''),
                quantity: String(row.quantity ?? 1),
                unit_price: String(row.unit_price ?? ''),
                currency: String(row.currency ?? this.currency),
                base_price: row.base_price ?? '',
                sample_available: row.sample_available ?? null,
                sample_charge: row.sample_charge ?? '',
                minimum_quantity: number(row.minimum_quantity, 1) || 1,
                maximum_quantity: row.maximum_quantity == null ? null : number(row.maximum_quantity),
                track_inventory: !!row.track_inventory,
                stock_quantity: number(row.stock_quantity),
                allow_backorder: !!row.allow_backorder,
                specifications: normalizeSpecs(row.specifications),
                catalogue_specifications: Array.isArray(row.catalogue_specifications) ? row.catalogue_specifications.filter(s => s && typeof s === 'object').slice(0,35).map(s => ({label:String(s.label ?? ''), value:String(s.value ?? '')})) : [],
                artwork_name: String(row.artwork_name ?? ''),
                artwork_size: Number.isSafeInteger(Number(row.artwork_size)) && Number(row.artwork_size) > 0 ? Number(row.artwork_size) : null,
                remove_artwork: row.remove_artwork === true || String(row.remove_artwork ?? '0') === '1',
                expanded: (Array.isArray(row.specifications) && row.specifications.some(s => s && typeof s === 'object' && String(s.value ?? '').trim())) || !!row.artwork_name || Object.keys(config.errors ?? {}).some(key => row.errorIndex !== undefined && (key.startsWith('items.'+row.errorIndex+'.specifications') || key === 'items.'+row.errorIndex+'.artwork' || key === 'items.'+row.errorIndex+'.remove_artwork')),
            });
        },
        removeRow(index) {
            if (this.rows.length <= 1) return;
            this.rows.splice(index, 1);
        },
        setSource(row, type) {
            if (row.source_type === type) return;
            row.source_type = type;
            row.product_id = '';
            row.image_url = '';
            row.catalogue_specifications = [];
            row.name = '';
            row.sku = '';
            row.category = '';
            row.base_price = '';
            row.sample_charge = '';
            row.sample_available = null;
            row.minimum_quantity = 1;
            row.maximum_quantity = null;
            row.track_inventory = false;
            row.stock_quantity = 0;
            row.allow_backorder = false;
            row.unit_price = '';
            row.quantity = '1';
            row.currency = this.currency;
        },
        chooseCustomer(result) {
            if (!result?.id || String(result.id) === this.customerId) return;
            this.customerId = String(result.id);
            this.customerLabel = String(result.label || [result.name, result.email].filter(Boolean).join(' · '));
            this.customerName = String(result.name ?? '');
            this.customerEmail = String(result.email ?? '');
            this.company = String(result.company ?? '');
            this.phone = String(result.phone ?? '');
            this.country = String(result.country ?? '');
            this.countryLabel = String(result.country_label ?? '');
            this.billingAddress = stringAddress(result.billing_address);
            this.shippingAddress = stringAddress(result.shipping_address);
            // Only structured delivery fields supplied by the linked customer lookup.
            this.postalCode = String(result.postal_code ?? '');
            this.deliveryCity = String(result.city ?? '');
            this.deliveryState = String(result.state ?? '');
            this.queueRemoteAreaCheck();
        },
        clearCustomer() {
            this.customerId = '';
            this.customerLabel = '';
            // Preserve manually edited contact/address fields when unlinking a customer.
            this.queueRemoteAreaCheck();
        },
        chooseCountry(result) {
            this.country = String(result?.id ?? result?.value ?? '');
            this.countryLabel = this.country ? String(result?.label ?? '') : '';
            this.queueRemoteAreaCheck();
        },
        chooseProduct(row, result) {
            if (!result?.id || String(result.id) === row.product_id) return;
            row.product_id = String(result.id);
            row.image_url = String(result.image_url ?? '');
            row.catalogue_specifications = Array.isArray(result.catalogue_specifications) ? result.catalogue_specifications.filter(s => s && typeof s === 'object').slice(0,35).map(s => ({label:String(s.label ?? ''), value:String(s.value ?? '')})) : [];
            row.name = String(result.name ?? '');
            row.sku = String(result.sku ?? '');
            row.category = String(result.category ?? '');
            row.currency = String(result.currency || this.currency);
            row.minimum_quantity = number(result.minimum_quantity, 1) || 1;
            row.maximum_quantity = result.maximum_quantity == null ? null : number(result.maximum_quantity);
            row.track_inventory = !!result.track_inventory;
            row.stock_quantity = number(result.stock_quantity);
            row.allow_backorder = !!result.allow_backorder;
            row.sample_available = !!result.sample_available;
            row.base_price = result.base_price ?? '';
            row.sample_charge = result.sample_charge ?? '';
            if (row.item_type === 'sample' && !row.sample_available) row.item_type = 'regular';
            row.quantity = String(this.minimum(row));
            this.resetSuggestedPrice(row);
        },
        clearProduct(row) {
            row.product_id = '';
            row.image_url = '';
            row.catalogue_specifications = [];
            row.name = '';
            row.sku = '';
            row.category = '';
            row.base_price = '';
            row.sample_charge = '';
            row.sample_available = null;
            row.minimum_quantity = 1;
            row.maximum_quantity = null;
            row.track_inventory = false;
            row.stock_quantity = 0;
            row.allow_backorder = false;
            row.unit_price = '';
            row.quantity = '1';
        },
        setItemType(row, type) {
            if (type === 'sample' && row.source_type === 'catalogue' && row.sample_available === false) return;
            if (row.item_type === type) return;
            row.item_type = type;
            row.quantity = String(this.minimum(row));
            this.resetSuggestedPrice(row);
        },
        minimum(row) { return row.item_type === 'sample' || row.source_type === 'custom' ? 1 : row.minimum_quantity; },
        maximum(row) {
            if (row.source_type === 'custom' || !row.product_id) return config.maxQuantity || 9999;
            const cap = Math.min(999, Math.max(this.minimum(row), row.maximum_quantity ?? 999));
            return row.track_inventory && !row.allow_backorder ? Math.min(cap, row.stock_quantity) : cap;
        },
        resetSuggestedPrice(row) {
            if (row.source_type !== 'catalogue' || !row.product_id) return;
            if (row.currency === this.currency) {
                row.unit_price = String(row.item_type === 'sample' ? (row.sample_charge ?? '') : (row.base_price ?? ''));
            } else {
                // Never relabel prices from a different currency as the invoice currency.
                row.unit_price = '';
            }
        },
        changeCurrency(result) {
            const value = String(result?.id ?? result?.value ?? '');
            if (!/^[A-Z]{3}$/.test(value) || this.currency === value) return;
            this.currency = value;
            this.currencyLabel = String(result.label ?? value);
            this.rows.forEach(row => {
                if (row.source_type === 'catalogue') this.resetSuggestedPrice(row);
                else row.unit_price = '';
            });
            // Currency change also requires commercial charges to be reconfirmed.
            this.shipping = this.remoteFee = this.discount = '0.00';
        },
        addSpec(row) {
            if (row.specifications.length < (config.maxSpecs || 35)) row.specifications.push({label: '', value: '', fixed: false, errorIndex: null});
        },
        removeSpec(row, index) { row.specifications.splice(index, 1); },
        format(minor) {
            const code = this.currency;
            const amount = (minor || 0) / 100;
            try { return new Intl.NumberFormat('en-US', {style: 'currency', currency: code}).format(amount); }
            catch (_) { return amount.toFixed(2); }

        },
        lineTotal(row) {
            const amount = number(row.quantity) * toMinor(row.unit_price);
            return Number.isSafeInteger(amount) ? amount : 0;
        },
        get subtotal() { return this.rows.reduce((sum, row) => sum + this.lineTotal(row), 0); },
        get totalQuantity() { return this.rows.reduce((sum, row) => sum + number(row.quantity), 0); },
        get shippingMinor() { return toMinor(this.shipping); },
        get remoteMinor() { return toMinor(this.remoteFee); },
        get discountMinor() { return toMinor(this.discount); },
        get taxMinor() {
            const taxable = Math.max(0, this.subtotal + this.shippingMinor + this.remoteMinor - this.discountMinor);
            return Math.round(taxable * toMinor(this.taxRate) / 10000);
        },
        get totalMinor() { return Math.max(0, this.subtotal + this.shippingMinor + this.remoteMinor - this.discountMinor) + this.taxMinor; },
        get requiredMinor() { return Math.ceil(this.totalMinor * Math.min(100, number(this.depositPercent)) / 100); },
        get orderType() {
            const types = new Set(this.rows.map(row => row.item_type));
            return types.size > 1 ? 'Mixed order' : (types.has('sample') ? 'Sample order' : 'Regular order');
        },
        fieldError(path) {
            // Server errors refer to the original submitted row/spec indexes.
            // Removing a row or specification must never move its error to another item.
            const parts = String(path).split('.');
            if (parts[0] === 'items' && parts.length > 1) {
                const row = this.rows[Number(parts[1])];
                if (!row || row.errorIndex === null) return '';
                parts[1] = row.errorIndex;
                if (parts[2] === 'specifications' && parts.length > 3) {
                    const spec = row.specifications[Number(parts[3])];
                    if (!spec || spec.errorIndex === null) return '';
                    parts[3] = spec.errorIndex;
                }
            }
            const entry = config.errors?.[parts.join('.')];
            return Array.isArray(entry) ? entry[0] : (entry || '');
        },
        });
    };

    // Native clipboard can be unavailable on an isolated HTTP installation.
    // In that case leave the selected text visible for copy by keyboard.
    window.copyDirectInvoiceLink = async (field, status) => {
        if (!(field instanceof HTMLInputElement) || !field.value) return;
        try {
            if (!navigator.clipboard?.writeText) throw new Error('Clipboard is unavailable.');
            await navigator.clipboard.writeText(field.value);
            status.textContent = 'Payment link copied.';
        } catch (_) {
            field.classList.add('np-di-copy--revealed');
            field.removeAttribute('tabindex');
            field.focus();
            field.select();
            status.textContent = 'Payment link selected. Use your copy shortcut.';
        }
    };
})();

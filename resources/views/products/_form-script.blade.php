<script>
function productFormPreview(initial) {
    return {
        name: initial.name,
        storage: initial.storage,
        color: initial.color,
        model: initial.model,
        brandId: initial.brandId,
        brands: initial.brands,
        purchasePrice: initial.purchasePrice,
        salePrice: initial.salePrice,
        quantity: initial.quantity,
        unit: initial.unit,
        status: initial.status,

        displayName() {
            const brand = this.brands[this.brandId] || '';
            const base = this.name.trim() || [brand, this.model.trim()].filter(Boolean).join(' ') || 'New Product Name';
            const parts = [this.storage.trim(), this.color.trim()].filter(Boolean);
            return parts.length ? `${base} (${parts.join(' / ')})` : base;
        },

        profit() {
            const sale = parseFloat(this.salePrice) || 0;
            const purchase = parseFloat(this.purchasePrice) || 0;
            return sale - purchase;
        },

        marginPct() {
            const sale = parseFloat(this.salePrice) || 0;
            if (sale <= 0) return 0;
            return (this.profit() / sale) * 100;
        },

        formatMoney(value) {
            const num = parseFloat(value) || 0;
            if (typeof window.formatBDT === 'function') {
                return window.formatBDT(num);
            }
            const sign = num < 0 ? '-' : '';
            return `${sign}৳${Math.abs(num).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }
    };
}

// IMEI rows: each unit has IMEI 1 and/or IMEI 2. Scanner input arrives as a
// barcode-scanned event (see app.js), so scans are routed to the focused field.
function imeiTable(initialRows, initialErrors) {
    let nextKey = 0;
    const makeRow = (row = {}) => ({ key: nextKey++, imei_1: row.imei_1 ?? '', imei_2: row.imei_2 ?? '' });

    return {
        rows: (Array.isArray(initialRows) && initialRows.length ? initialRows : [{}]).map(makeRow),
        serverErrors: initialErrors ?? {},
        active: null,

        init() {
            this.$watch('okCount', (count) => window.dispatchEvent(new CustomEvent('imei-count', { detail: count })));
            window.dispatchEvent(new CustomEvent('imei-count', { detail: this.okCount }));
        },

        get okCount() {
            return this.rows.filter((_, index) => this.clientIssue(index) === '').length;
        },

        normalize(value) {
            return String(value ?? '').replace(/[\s-]+/g, '');
        },

        clientIssue(index) {
            const row = this.rows[index];
            const first = this.normalize(row.imei_1);
            const second = this.normalize(row.imei_2);

            if (!first && !second) {
                return 'Enter IMEI 1 or IMEI 2 for this unit.';
            }

            if ((first && !/^\d{8,20}$/.test(first)) || (second && !/^\d{8,20}$/.test(second))) {
                return 'An IMEI must be 8 to 20 digits.';
            }

            const others = this.rows
                .filter((_, otherIndex) => otherIndex !== index)
                .flatMap((other) => [this.normalize(other.imei_1), this.normalize(other.imei_2)]);

            if ((first && (first === second || others.includes(first))) || (second && others.includes(second))) {
                return 'This IMEI is already listed.';
            }

            return '';
        },

        rowMessage(index) {
            return this.serverErrors[`imeis.${index}.imei_1`] ?? this.serverErrors[`imeis.${index}.imei_2`] ?? this.clientIssue(index);
        },

        activate(index, field) {
            this.active = { index, field };
        },

        deactivate() {
            this.active = null;
        },

        receiveScan(code) {
            if (!this.active) {
                return;
            }

            const { index, field } = this.active;
            this.rows[index][field] = this.normalize(code);
            this.advance(index, field);
        },

        advance(index, field) {
            const row = this.rows[index];

            if (!this.normalize(row.imei_1) && !this.normalize(row.imei_2)) {
                return;
            }

            if (field === 'imei_1' && !this.normalize(row.imei_2)) {
                this.focusField(index, 'imei_2');

                return;
            }

            if (index < this.rows.length - 1) {
                this.focusField(index + 1, 'imei_1');

                return;
            }

            this.addRow();
        },

        addRow() {
            this.rows.push(makeRow());
            this.focusField(this.rows.length - 1, 'imei_1');
        },

        removeRow(index) {
            this.active = null;

            if (this.rows.length === 1) {
                this.rows[0].imei_1 = '';
                this.rows[0].imei_2 = '';

                return;
            }

            this.rows.splice(index, 1);
        },

        focusField(index, field) {
            this.$nextTick(() => this.$el.querySelector(`[data-imei-index="${index}"][data-imei-field="${field}"]`)?.focus());
        },
    };
}
</script>

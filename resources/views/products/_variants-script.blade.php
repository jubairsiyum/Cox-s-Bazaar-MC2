<script>
function productCreateForm(initial) {
    const source = initial ?? {};
    const text = (value) => String(value ?? '');
    const sourceDetails = source.details ?? {};
    const firstMessage = (value) => (Array.isArray(value) ? value[0] ?? '' : value ?? '');
    let nextKey = 0;

    const makeVariant = (variant = {}) => ({
        key: nextKey++,
        storage: text(variant.storage),
        color: text(variant.color),
        imei_1: text(variant.imei_1),
        imei_2: text(variant.imei_2),
    });

    const initialVariants = Array.isArray(source.variants) && source.variants.length ? source.variants : [{}];

    return {
        details: {
            name: text(sourceDetails.name),
            brandId: text(sourceDetails.brandId),
            categoryId: text(sourceDetails.categoryId),
            model: text(sourceDetails.model),
            locationId: text(sourceDetails.locationId),
            purchasePrice: text(sourceDetails.purchasePrice),
            salePrice: text(sourceDetails.salePrice),
            status: text(sourceDetails.status) || 'active',
            note: text(sourceDetails.note),
        },
        brands: source.brands ?? {},
        categories: source.categories ?? {},
        locations: source.locations ?? {},
        variants: initialVariants.map(makeVariant),
        serverErrors: source.errors ?? {},
        armed: null,
        lastScan: '',
        enterAt: 0,

        toggleStatus() {
            this.details.status = this.details.status === 'active' ? 'inactive' : 'active';
        },

        get statusLabel() {
            return this.details.status === 'active' ? 'Active' : 'Inactive';
        },

        addVariant() {
            if (this.armed) {
                this.armed = { index: this.armed.index + 1, field: this.armed.field };
            }

            this.variants.unshift(makeVariant());
        },

        removeVariant(index) {
            if (this.variants.length === 1) {
                this.variants[0].storage = '';
                this.variants[0].color = '';
                this.variants[0].imei_1 = '';
                this.variants[0].imei_2 = '';
            } else {
                this.variants.splice(index, 1);
            }

            if (this.armed && this.armed.index === index) {
                this.armed = null;
            } else if (this.armed && this.armed.index > index) {
                this.armed = { index: this.armed.index - 1, field: this.armed.field };
            }
        },

        activateScan(index, field) {
            this.armed = { index, field };
            this.$nextTick(() => document.querySelector(`[data-variant-index="${index}"][data-imei-field="${field}"]`)?.focus());
        },

        isArmed(index, field) {
            return this.armed !== null && this.armed.index === index && this.armed.field === field;
        },

        get scanning() {
            return this.armed !== null;
        },

        receiveScan(code) {
            // A scanner types into the focused field and presses Enter, which already advances via advanceFrom().
            if (!this.armed || Date.now() - this.enterAt < 600) {
                return;
            }

            const { index, field } = this.armed;
            const value = this.normalizeImei(code);

            this.variants[index][field] = value;
            this.lastScan = value;
            this.advanceFrom(index, field);
        },

        advanceFrom(index, field) {
            const card = this.variants[index];

            if (!card || !this.normalizeImei(card[field])) {
                return;
            }

            this.enterAt = Date.now();

            if (field === 'imei_1' && !this.normalizeImei(card.imei_2)) {
                this.activateScan(index, 'imei_2');

                return;
            }

            this.addVariant();
            this.activateScan(0, 'imei_1');
        },

        variantNumber(index) {
            return this.variants.length - index;
        },

        serverError(index, field) {
            return firstMessage(this.serverErrors[`variants.${index}.${field}`]) || firstMessage(this.serverErrors[`variants.${index}`]) || '';
        },

        normalizeImei(value) {
            return String(value ?? '').replace(/[\s-]+/g, '');
        },

        clientIssue(index) {
            const card = this.variants[index];

            if (!card) {
                return '';
            }

            const first = this.normalizeImei(card.imei_1);
            const second = this.normalizeImei(card.imei_2);

            if (!first && !second) {
                return 'Enter IMEI 1 or IMEI 2 for this unit.';
            }

            if ((first && !/^\d{8,20}$/.test(first)) || (second && !/^\d{8,20}$/.test(second))) {
                return 'An IMEI must be 8 to 20 digits.';
            }

            const others = this.variants
                .filter((_, otherIndex) => otherIndex !== index)
                .flatMap((other) => [this.normalizeImei(other.imei_1), this.normalizeImei(other.imei_2)]);

            if ((first && (first === second || others.includes(first))) || (second && others.includes(second))) {
                return 'This IMEI is already listed.';
            }

            return '';
        },

        rowMessage(index) {
            return this.serverError(index, 'imei_1') || this.serverError(index, 'imei_2') || this.clientIssue(index);
        },

        get okCount() {
            return this.variants.filter((_, index) => this.clientIssue(index) === '').length;
        },

        get units() {
            return this.variants.map((card, index) => {
                const storage = (card.storage ?? '').trim();
                const color = (card.color ?? '').trim();
                const label = [`Variant ${this.variantNumber(index)}`, storage, color].filter(Boolean).join(' · ');

                return {
                    index,
                    key: card.key,
                    label,
                    storage,
                    color,
                    imei_1: card.imei_1,
                    imei_2: card.imei_2,
                    issue: this.serverError(index, 'storage') || this.serverError(index, 'color') || this.rowMessage(index),
                };
            });
        },

        displayName() {
            const brand = this.brands[this.details.brandId] || '';
            const base = this.details.name.trim() || [brand, this.details.model.trim()].filter(Boolean).join(' ') || 'New Product';
            const validIndex = this.variants.findIndex((_, index) => this.clientIssue(index) === '');

            if (validIndex === -1) {
                return base;
            }

            const card = this.variants[validIndex];
            const parts = [(card.storage ?? '').trim(), (card.color ?? '').trim()].filter(Boolean);

            return parts.length ? `${base} (${parts.join(' / ')})` : base;
        },

        profit() {
            const sale = parseFloat(this.details.salePrice) || 0;
            const purchase = parseFloat(this.details.purchasePrice) || 0;
            return sale - purchase;
        },

        marginPct() {
            const sale = parseFloat(this.details.salePrice) || 0;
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
        },
    };
}
</script>

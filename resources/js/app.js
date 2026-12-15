import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('availabilityCalendar', (config) => ({
    availabilityUrl: config.availabilityUrl,
    month: config.initialMonth,
    days: [],
    totalStock: 0,
    loading: true,
    error: '',

    async init() {
        await this.load(this.month);
    },

    async load(month) {
        this.loading = true;
        this.error = '';

        try {
            const response = await fetch(`${this.availabilityUrl}?month=${encodeURIComponent(month)}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Gagal memuat ketersediaan.');
            }

            this.month = data.month;
            this.totalStock = data.total_stock;
            this.days = data.days;
        } catch (error) {
            this.error = error.message || 'Gagal memuat ketersediaan.';
        } finally {
            this.loading = false;
        }
    },

    shiftMonth(delta) {
        const [year, month] = this.month.split('-').map(Number);
        const next = new Date(year, month - 1 + delta, 1);
        const value = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`;
        this.load(value);
    },

    monthLabel() {
        if (!this.month) {
            return '';
        }

        const [year, month] = this.month.split('-').map(Number);
        const label = new Date(year, month - 1, 1).toLocaleDateString('id-ID', {
            month: 'long',
            year: 'numeric',
        });

        return label.charAt(0).toUpperCase() + label.slice(1);
    },

    calendarCells() {
        if (!this.month || this.days.length === 0) {
            return [];
        }

        const [year, month] = this.month.split('-').map(Number);
        const firstDay = new Date(year, month - 1, 1).getDay();
        const offset = (firstDay + 6) % 7;
        const cells = [];

        for (let index = 0; index < offset; index++) {
            cells.push(null);
        }

        for (const day of this.days) {
            const date = new Date(`${day.date}T00:00:00`);
            cells.push({
                ...day,
                dayNumber: date.getDate(),
            });
        }

        return cells;
    },

    statusClass(status) {
        if (status === 'available') {
            return 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200';
        }

        if (status === 'limited') {
            return 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-200';
        }

        return 'bg-rose-50 text-rose-600 ring-1 ring-inset ring-rose-200';
    },
}));

Alpine.data('productBooking', (config) => ({
    availabilityUrl: config.availabilityUrl,
    productName: config.productName,
    whatsapp: config.whatsapp,
    startDate: config.startDate || '',
    endDate: config.endDate || '',
    qtyNote: '',
    variants: config.variants || [],
    rangeLoading: false,
    rangeError: '',
    rangeChecked: false,

    init() {
        if (this.startDate && this.endDate) {
            this.checkRange();
        }
    },

    async checkRange() {
        if (!this.startDate || !this.endDate) {
            this.rangeChecked = false;
            this.rangeError = '';

            return;
        }

        if (this.endDate < this.startDate) {
            this.rangeError = 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.';
            this.rangeChecked = false;

            return;
        }

        this.rangeLoading = true;
        this.rangeError = '';

        try {
            const params = new URLSearchParams({
                start: this.startDate,
                end: this.endDate,
            });
            const response = await fetch(`${this.availabilityUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok) {
                const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                throw new Error(firstError || data.message || 'Gagal memeriksa ketersediaan.');
            }

            this.variants = data.variants;
            this.rangeChecked = true;
        } catch (error) {
            this.rangeError = error.message || 'Gagal memeriksa ketersediaan.';
            this.rangeChecked = false;
        } finally {
            this.rangeLoading = false;
        }
    },

    variantLabel(variant) {
        const parts = [variant.size, variant.color].filter((value) => value !== null && value !== '');

        return parts.length > 0 ? parts.join(' / ') : variant.sku;
    },

    get waLink() {
        if (!this.whatsapp) {
            return '#';
        }

        let message = `Halo Ganapatra, saya ingin menyewa ${this.productName}.`;

        if (this.startDate && this.endDate) {
            message += ` Tanggal: ${this.startDate} s/d ${this.endDate}.`;
        }

        if (this.qtyNote) {
            message += ` Kebutuhan: ${this.qtyNote}.`;
        }

        return `https://wa.me/${this.whatsapp}?text=${encodeURIComponent(message)}`;
    },
}));

const parseDateValue = (value) => {
    if (!value) {
        return null;
    }

    const parts = String(value).slice(0, 10).split('-').map(Number);

    if (parts.length !== 3 || parts.some((part) => Number.isNaN(part) || part <= 0)) {
        return null;
    }

    return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
};

const formatDateValue = (date) => date.toISOString().slice(0, 10);

const addDaysToDate = (value, days) => {
    const date = parseDateValue(value);

    if (!date) {
        return '';
    }

    date.setUTCDate(date.getUTCDate() + days);

    return formatDateValue(date);
};

const diffCalendarDays = (from, to) => {
    const start = parseDateValue(from);
    const end = parseDateValue(to);

    if (!start || !end) {
        return 0;
    }

    return Math.round((end.getTime() - start.getTime()) / 86400000);
};

Alpine.data('rentalForm', (config) => {
    const initial = config.initial || {};
    const initialItems = initial.items && initial.items.length > 0
        ? initial.items
        : [{ product_variant_id: '', qty: 1, price_per_day: '' }];
    const initialPreparers = initial.preparers || [];

    return {
        availabilityUrl: config.availabilityUrl,
        pricingMode: config.pricingMode || 'per_package',
        maxDays: config.maxDays || 14,
        leadDays: config.leadDays ?? 4,
        returnDays: config.returnDays ?? 2,
        bufferDays: config.bufferDays ?? 0,
        ignoreRentalId: config.ignoreRentalId || null,
        mode: config.mode || 'create',
        variants: config.variants || [],
        members: config.members || [],
        customers: config.customers || [],
        customerMode: initial.customerMode || (initial.customer_id ? 'existing' : 'new'),
        availability: {},
        availabilityLoading: false,
        availabilityError: '',
        depositTouched: Boolean(initial.deposit_touched),

        form: {
            customer_id: initial.customer_id || '',
            new_customer: {
                name: initial.new_customer?.name || '',
                phone: initial.new_customer?.phone || '',
                email: initial.new_customer?.email || '',
                institution: initial.new_customer?.institution || '',
                address: initial.new_customer?.address || '',
                id_card_no: initial.new_customer?.id_card_no || '',
                notes: initial.new_customer?.notes || '',
            },
            event_start_date: initial.event_start_date || '',
            event_end_date: initial.event_end_date || '',
            start_date: initial.start_date || '',
            end_date: initial.end_date || '',
            items: initialItems.map((item) => ({
                product_variant_id: item.product_variant_id ?? '',
                qty: Number(item.qty ?? 1) || 1,
                price_per_day: item.price_per_day ?? '',
            })),
            discount: initial.discount ?? 0,
            deposit: initial.deposit ?? '',
            notes: initial.notes || '',
            referrer_id: initial.referrer_id || '',
            preparers: initialPreparers.map((row) => ({
                member_id: row.member_id ?? '',
                weight: Number(row.weight ?? 1) || 1,
            })),
        },

        init() {
            if (this.form.deposit === '' || this.form.deposit === null) {
                this.recalcDeposit();
            }

            this.refreshAvailability();
        },

        groupedVariants() {
            const groups = {};

            for (const variant of this.variants) {
                const name = variant.product_name || 'Produk';

                if (!groups[name]) {
                    groups[name] = [];
                }

                groups[name].push(variant);
            }

            return Object.entries(groups).map(([name, items]) => ({ name, items }));
        },

        variantById(id) {
            return this.variants.find((variant) => String(variant.id) === String(id)) || null;
        },

        variantLabel(variant) {
            const parts = [variant.size, variant.color].filter((value) => value !== null && value !== '' && value !== undefined);

            return parts.length > 0 ? parts.join(' / ') : variant.sku;
        },

        onEventDateChange() {
            if (this.form.event_start_date) {
                this.form.start_date = addDaysToDate(this.form.event_start_date, -this.leadDays);
            }

            if (this.form.event_end_date) {
                this.form.end_date = addDaysToDate(this.form.event_end_date, this.returnDays);
            }

            this.refreshAvailability();
        },

        eventDays() {
            const days = diffCalendarDays(this.form.event_start_date, this.form.event_end_date) + 1;

            return days > 0 ? days : 1;
        },

        lineDays() {
            return this.pricingMode === 'per_day' ? this.eventDays() : 1;
        },

        addItem() {
            this.form.items.push({ product_variant_id: '', qty: 1, price_per_day: '' });
        },

        removeItem(index) {
            this.form.items.splice(index, 1);

            if (this.form.items.length === 0) {
                this.addItem();
            }

            this.recalcDeposit();
            this.refreshAvailability();
        },

        onVariantChange(item) {
            const variant = this.variantById(item.product_variant_id);

            if (variant) {
                item.price_per_day = variant.price_per_day;
            }

            this.recalcDeposit();
            this.refreshAvailability();
        },

        onQtyOrDateChange() {
            this.recalcDeposit();
        },

        lineTotal(item) {
            return (Number(item.qty) || 0) * (Number(item.price_per_day) || 0) * this.lineDays();
        },

        subtotal() {
            return this.form.items.reduce((total, item) => total + this.lineTotal(item), 0);
        },

        discountValue() {
            return Number(this.form.discount) || 0;
        },

        grandTotal() {
            return this.subtotal() - this.discountValue();
        },

        defaultDeposit() {
            return this.form.items.reduce((total, item) => {
                const variant = this.variantById(item.product_variant_id);

                return total + (Number(variant?.deposit) || 0) * (Number(item.qty) || 0);
            }, 0);
        },

        recalcDeposit() {
            if (!this.depositTouched) {
                this.form.deposit = this.defaultDeposit();
            }
        },

        onDepositInput() {
            this.depositTouched = true;
        },

        addPreparer() {
            this.form.preparers.push({ member_id: '', weight: 1 });
        },

        removePreparer(index) {
            this.form.preparers.splice(index, 1);
        },

        async refreshAvailability() {
            const variantIds = [...new Set(
                this.form.items
                    .map((item) => item.product_variant_id)
                    .filter((id) => id !== '' && id !== null && id !== undefined),
            )];

            if (!this.form.start_date || !this.form.end_date || variantIds.length === 0) {
                this.availability = {};
                this.availabilityError = '';

                return;
            }

            this.availabilityLoading = true;
            this.availabilityError = '';

            try {
                const params = new URLSearchParams({
                    start_date: this.form.start_date,
                    end_date: this.form.end_date,
                });

                for (const id of variantIds) {
                    params.append('variant_ids[]', id);
                }

                if (this.ignoreRentalId) {
                    params.append('ignore_rental_id', this.ignoreRentalId);
                }

                const response = await fetch(`${this.availabilityUrl}?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                const data = await response.json();

                if (!response.ok) {
                    const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    throw new Error(firstError || data.message || 'Gagal memeriksa ketersediaan.');
                }

                const map = {};

                for (const row of data.variants || []) {
                    map[String(row.id)] = row.available;
                }

                this.availability = map;
            } catch (error) {
                this.availabilityError = error.message || 'Gagal memeriksa ketersediaan.';
                this.availability = {};
            } finally {
                this.availabilityLoading = false;
            }
        },

        hasVariantAvailability(item) {
            if (item.product_variant_id === '' || item.product_variant_id === null) {
                return false;
            }

            return Object.prototype.hasOwnProperty.call(this.availability, String(item.product_variant_id));
        },

        variantAvailable(item) {
            return this.availability[String(item.product_variant_id)] ?? null;
        },

        rupiah(value) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Number(value) || 0);
        },
    };
});

Alpine.data('returnForm', (config) => ({
    endDate: config.endDate,
    items: config.items || [],
    returned_at: config.returned_at || '',
    condition_notes: config.condition_notes || '',
    penalty_amount: config.penalty_amount ?? 0,
    penaltyTouched: Boolean(config.penaltyTouched),

    lateDays() {
        const days = diffCalendarDays(this.endDate, this.returned_at);

        return days > 0 ? days : 0;
    },

    autoPenalty() {
        const perDay = this.items.reduce((total, item) => {
            return total + (Number(item.qty) || 0) * (Number(item.late_fee_per_day) || 0);
        }, 0);

        return this.lateDays() * perDay;
    },

    onReturnedAtChange() {
        if (!this.penaltyTouched) {
            this.penalty_amount = this.autoPenalty();
        }
    },

    onPenaltyInput() {
        this.penaltyTouched = true;
    },

    resetPenalty() {
        this.penaltyTouched = false;
        this.penalty_amount = this.autoPenalty();
    },

    rupiah(value) {
        return 'Rp ' + new Intl.NumberFormat('id-ID').format(Number(value) || 0);
    },
}));

Alpine.data('scheduleCalendar', (config) => ({
    month: config.month,
    rentals: config.rentals || [],
    showUrlBase: config.showUrlBase || '/admin/schedule',

    monthLabel() {
        if (!this.month) {
            return '';
        }

        const [year, month] = this.month.split('-').map(Number);
        const label = new Date(year, month - 1, 1).toLocaleDateString('id-ID', {
            month: 'long',
            year: 'numeric',
        });

        return label.charAt(0).toUpperCase() + label.slice(1);
    },

    cells() {
        if (!this.month) {
            return [];
        }

        const [year, month] = this.month.split('-').map(Number);
        const firstDay = new Date(year, month - 1, 1).getDay();
        const offset = (firstDay + 6) % 7;
        const daysInMonth = new Date(year, month, 0).getDate();
        const cells = [];

        for (let index = 0; index < offset; index++) {
            cells.push(null);
        }

        for (let day = 1; day <= daysInMonth; day++) {
            const date = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const entries = this.rentals
                .filter((rental) => rental.start_date <= date && date <= rental.end_date)
                .map((rental) => ({
                    rental,
                    isSend: rental.start_date === date,
                    isEvent: rental.event_start_date <= date && date <= rental.event_end_date,
                    isReturn: rental.end_date === date,
                    title: `${rental.code} — ${rental.status_label} · Kirim ${rental.start_date} · Acara ${rental.event_start_date} s/d ${rental.event_end_date} · Batas kembali ${rental.end_date}`,
                }));

            cells.push({ date, dayNumber: day, entries });
        }

        return cells;
    },

    statusColor(status) {
        const classes = {
            draft: 'border-slate-300 bg-slate-100 text-slate-700',
            booked: 'border-sky-300 bg-sky-50 text-sky-800',
            picked_up: 'border-amber-300 bg-amber-50 text-amber-800',
            returned: 'border-emerald-300 bg-emerald-50 text-emerald-800',
            completed: 'border-emerald-500 bg-emerald-100 text-emerald-900',
            cancelled: 'border-rose-200 bg-rose-50 text-rose-700',
        };

        return classes[status] || 'border-slate-200 bg-slate-50 text-slate-700';
    },
}));

Alpine.start();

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

Alpine.start();

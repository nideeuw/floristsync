export default function checkout(cfg) {
    return {
        method: cfg.method,
        subtotal: cfg.subtotal,
        items: cfg.items,
        courier: cfg.courier,
        service: cfg.service,
        destinationId: cfg.destinationId,
        destinationLabel: cfg.destinationLabel,
        results: [],
        options: [],
        searching: false,
        loading: false,
        error: '',
        timer: null,
        requestId: 0,
        submitting: false,

        get selected() {
            return this.options.find(o => o.service === this.service) || null;
        },
        get shipping() {
            return this.method === 'delivery' && this.selected ? Number(this.selected.cost) : 0;
        },
        get total() {
            return this.subtotal + this.shipping;
        },
        get canSubmit() {
            return this.method === 'pickup' || (!!this.destinationId && !!this.selected);
        },
        get groups() {
            const labels = { regular: 'Regular', express: 'Express', instant: 'Instant' };
            return Object.keys(labels)
                .map(key => ({ key, label: labels[key], items: this.options.filter(o => this.kind(o) === key) }))
                .filter(g => g.items.length);
        },

        init() {
            // A server error on a delivery field must never sit inside a collapsed block.
            if (cfg.forceDelivery) {
                this.method = 'delivery';
            }

            this.$watch('method', () => this.loadCosts());
            this.$watch('courier', () => { this.service = ''; this.loadCosts(); });

            if (this.method === 'delivery' && this.destinationId) {
                this.loadCosts();
            }

            if (cfg.hasErrors) {
                setTimeout(() => this.scrollToError(), 150);
            }
        },

        // Mobile: jump to the first visible field error. Desktop: show the red summary at the top.
        scrollToError() {
            const mobile = window.matchMedia('(max-width: 1023px)').matches;
            const first = Array.from(this.$root.querySelectorAll('[data-field-error]'))
                .find(el => el.offsetParent !== null);
            const summary = document.getElementById('checkout-errors');
            const target = mobile && first ? first : (summary || first);

            if (!target) return;

            target.scrollIntoView({ behavior: 'smooth', block: mobile && first ? 'center' : 'start' });

            if (!mobile && summary) {
                summary.focus({ preventScroll: true });
            }
        },

        kind(option) {
            const text = ((option.service || '') + ' ' + (option.description || '')).toLowerCase();

            if (/instant|same.?day|sameday|sds|gojek|grab/.test(text)) return 'instant';
            if (/express|kilat|next.?day|boost|\b(yes|ons|nds)\b/.test(text)) return 'express';

            return 'regular';
        },

        async request(url, options = {}) {
            const res = await fetch(url, {
                ...options,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': cfg.csrf,
                },
            });
            const body = await res.json().catch(() => ({}));

            if (!res.ok) {
                throw new Error(body.message || 'Request failed. Please try again.');
            }

            return body.data || [];
        },

        onDestinationInput() {
            this.destinationId = null;
            this.options = [];
            this.service = '';
            clearTimeout(this.timer);

            if (this.destinationLabel.trim().length < 3) {
                this.results = [];
                return;
            }

            this.timer = setTimeout(() => this.searchDestinations(), 400);
        },

        async searchDestinations() {
            this.searching = true;
            this.error = '';

            try {
                this.results = await this.request(
                    cfg.destinationsUrl + '?q=' + encodeURIComponent(this.destinationLabel.trim())
                );
            } catch (e) {
                this.results = [];
                this.error = e.message;
            } finally {
                this.searching = false;
            }
        },

        pickDestination(place) {
            this.destinationId = place.id;
            this.destinationLabel = place.label
                || [place.subdistrict_name, place.district_name, place.city_name, place.province_name].filter(Boolean).join(', ');
            this.results = [];
            this.service = '';
            this.loadCosts();
        },

        async loadCosts() {
            if (this.method !== 'delivery' || !this.destinationId) {
                this.options = [];
                return;
            }

            const id = ++this.requestId;
            this.loading = true;
            this.error = '';

            try {
                const data = await this.request(cfg.costUrl, {
                    method: 'POST',
                    body: JSON.stringify({
                        destination_id: this.destinationId,
                        courier: this.courier,
                        items: this.items,
                    }),
                });

                if (id !== this.requestId) return;

                this.options = data;

                if (!this.options.some(o => o.service === this.service)) {
                    this.service = '';
                }
            } catch (e) {
                if (id !== this.requestId) return;
                this.options = [];
                this.service = '';
                this.error = e.message;
            } finally {
                if (id === this.requestId) this.loading = false;
            }
        },

        rupiah(n) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                maximumFractionDigits: 0
            }).format(n);
        },
    };
}

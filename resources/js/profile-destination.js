export default function profileDestination(cfg) {
    return {
        id: cfg.id,
        label: cfg.label,
        results: [],
        searching: false,
        error: '',
        timer: null,
        requestId: 0,

        name(place) {
            return place.label
                || [place.subdistrict_name, place.district_name, place.city_name, place.province_name].filter(Boolean).join(', ');
        },

        announce(zip) {
            window.dispatchEvent(new CustomEvent('destination-picked', { detail: { zip: zip || null } }));
        },

        onInput() {
            this.id = null;
            this.error = '';
            this.announce(null);
            clearTimeout(this.timer);

            if (this.label.trim().length < 3) {
                this.results = [];
                return;
            }

            this.timer = setTimeout(() => this.search(), 400);
        },

        async search() {
            const requestId = ++this.requestId;
            this.searching = true;

            try {
                const res = await fetch(cfg.url + '?q=' + encodeURIComponent(this.label.trim()), {
                    headers: { 'Accept': 'application/json' },
                });
                const body = await res.json().catch(() => ({}));

                if (requestId !== this.requestId) return;

                if (!res.ok) {
                    throw new Error(body.message || 'Search failed. Please try again.');
                }

                this.results = body.data || [];
            } catch (e) {
                if (requestId !== this.requestId) return;
                this.results = [];
                this.error = e.message;
            } finally {
                if (requestId === this.requestId) this.searching = false;
            }
        },

        pick(place) {
            this.id = place.id;
            this.label = this.name(place);
            this.results = [];
            this.announce(place.zip_code);
        },
    };
}

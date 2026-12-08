export default function cartView(itemsData) {
    return {
        items: itemsData,
        selected: itemsData.map(i => i.id),
        get allSelected() {
            return this.items.length > 0 && this.selected.length === this.items.length;
        },
        toggleAll() {
            if (this.allSelected) {
                this.selected = [];
            } else {
                this.selected = this.items.map(i => i.id);
            }
        },
        get selectedSubtotal() {
            const sel = this.selected.map(Number);
            return this.items
                .filter(i => sel.includes(Number(i.id)))
                .reduce((sum, i) => sum + i.subtotal, 0);
        },
        rupiah(n) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(n);
        }
    };
}

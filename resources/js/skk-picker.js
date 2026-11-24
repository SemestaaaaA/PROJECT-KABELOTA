// Kotak pencarian jabatan SKK (combobox). Daftar (~500 jabatan) diambil sekali dari route skk.catalog lalu
// disaring di browser: setiap kata yang diketik harus cocok dengan jabatan, subklasifikasi, atau klasifikasi.
// Memilih jabatan mengisi jenjangnya otomatis (masih bisa diubah). "Tulis sendiri" untuk jabatan di luar daftar.
let catalog = null;
const load = (url) => (catalog ??= fetch(url, { headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : []))
    .then((rows) => rows.map((r) => ({ ...r, hay: `${r.j} ${r.s} ${r.k}`.toLowerCase() })))
    .catch(() => { catalog = null; return []; }));

const LIMIT = 60;

export default ({ url, row, other }) => ({
    q: '',
    open: false,
    active: -1,
    rows: [],
    loading: false,
    init() {
        this.q = row.jabatan_kerja === other ? '' : row.jabatan_kerja;
    },
    async ensure() {
        if (this.rows.length) return;
        this.loading = true;
        this.rows = await load(url);
        this.loading = false;
    },
    async focusIn() { this.open = true; await this.ensure(); },
    results() {
        const words = this.q.toLowerCase().split(/\s+/).filter(Boolean);
        const out = [];
        for (const r of this.rows) {
            if (words.every((w) => r.hay.includes(w))) out.push(r);
            if (out.length >= LIMIT) break;
        }
        return out;
    },
    groups() {
        const map = new Map();
        this.results().forEach((r, i) => {
            if (!map.has(r.k)) map.set(r.k, []);
            map.get(r.k).push({ ...r, i });
        });
        return [...map].map(([k, items]) => ({ k, items }));
    },
    choose(r) {
        row.jabatan_kerja = r.j;
        row.jabatan_kerja_other = '';
        row.jenjang = String(r.l);
        this.q = r.j;
        this.open = false;
        this.active = -1;
    },
    writeOwn() {
        row.jabatan_kerja = other;
        row.jabatan_kerja_other = this.q.trim();
        this.open = false;
        this.$nextTick(() => this.$root.querySelector('[data-other]')?.focus());
    },
    typed() {
        this.open = true;
        this.active = -1;
    },
    key(e) {
        const list = this.results();
        if (e.key === 'ArrowDown') { e.preventDefault(); this.open = true; this.active = Math.min(this.active + 1, list.length - 1); this.scroll(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); this.active = Math.max(this.active - 1, 0); this.scroll(); }
        else if (e.key === 'Enter' && this.open && list[this.active]) { e.preventDefault(); this.choose(list[this.active]); }
        else if (e.key === 'Escape') { this.open = false; }
    },
    scroll() { this.$nextTick(() => this.$root.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' })); },
    close() {
        this.open = false;
        // Kotak dikosongkan: SKK ini dihapus isinya. Teks lain yang tidak dipilih dari daftar kembali ke pilihan terakhir.
        if (!this.q.trim()) { if (row.jabatan_kerja !== other) row.jabatan_kerja = ''; return; }
        if (row.jabatan_kerja && row.jabatan_kerja !== other) this.q = row.jabatan_kerja;
    },
});

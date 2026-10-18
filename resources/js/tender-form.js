// War Tender form (company/tenders/form.blade.php): position rows in three kelompok, added and removed in place,
// and a live price preview. The server validates everything again and decides the real price (JobPrices::tenderQuote).
//
// Rows stay sorted by kelompok in one flat list, so the input names positions[i][...] follow the order on screen
// and validation errors (positions.i.field) come back to the row that caused them.

const FIELDS = {
    title: '', title_other: '', education: '', education_other: '', skk_field: '', skk_field_other: '',
    skk_level: '', experience_years: '', experience_years_other: '', quota: 1,
};

export default function tenderForm(cfg) {
    let uid = 0;
    const order = Object.keys(cfg.groups);
    const rank = (group) => order.indexOf(group);
    const make = (row, orig = null) => {
        const made = { ...FIELDS, ...row, uid: ++uid, orig, skk_level: row.skk_level == null ? '' : String(row.skk_level) };
        // Non SKK: the disabled bidang select shows Non SKK (it is not posted).
        if (made.skk_level === '' && cfg.nonSkk) made.skk_field = cfg.nonSkk;
        return made;
    };

    return {
        rows: cfg.rows.map((row, i) => make(row, i)).sort((a, b) => rank(a.group) - rank(b.group)),
        days: cfg.days ?? '',
        errors: cfg.errors ?? {},
        announce: '',

        inGroup(group) {
            return this.rows.filter((row) => row.group === group);
        },
        index(row) {
            return this.rows.indexOf(row);
        },
        name(row, field) {
            return `positions[${this.index(row)}][${field}]`;
        },
        err(row, field) {
            return row.orig === null ? '' : (this.errors[`positions.${row.orig}.${field}`] ?? [])[0] ?? '';
        },
        clear(row, field) {
            if (row.orig !== null) delete this.errors[`positions.${row.orig}.${field}`];
        },
        quota(row) {
            const n = parseInt(row.quota, 10);
            return Number.isFinite(n) && n > 0 ? n : 1;
        },
        headcount() {
            return this.rows.reduce((sum, row) => sum + this.quota(row), 0);
        },
        groupCount(group) {
            return this.inGroup(group).reduce((sum, row) => sum + this.quota(row), 0);
        },
        full() {
            return this.rows.length >= cfg.maxRows || this.headcount() >= cfg.limit;
        },
        over() {
            return this.headcount() > cfg.limit;
        },
        // Name shown on the row header: the chosen option, or the typed text for Lainnya.
        label(row) {
            return row.title === cfg.other ? row.title_other.trim() : row.title;
        },
        // "Lainnya (isi sendiri)": move focus to the text input that appears; a known option clears the error.
        picked(row, field) {
            this.clear(row, field);
            if (field === 'skk_field' && cfg.nonSkk && row.skk_field === cfg.nonSkk) {
                row.skk_level = '';
            }
            if (row[field] === cfg.other) {
                this.$nextTick(() => document.getElementById(`tp-${field}-o-${row.uid}`)?.focus());
            }
        },
        // Jenjang Non SKK means bidang Non SKK too (the bidang select is disabled then); a jenjang needs a bidang.
        levelPicked(row) {
            this.clear(row, 'skk_field');
            if (row.skk_level === '') {
                row.skk_field = cfg.nonSkk;
                row.skk_field_other = '';
            } else if (row.skk_field === cfg.nonSkk) {
                row.skk_field = '';
            }
        },
        add(group) {
            if (this.full()) return;
            const row = make({ group, skk_level: '', skk_field: cfg.nonSkk });
            // Insert after the last row of this kelompok (or of an earlier one).
            let at = 0;
            this.rows.forEach((r, i) => { if (rank(r.group) <= rank(group)) at = i + 1; });
            this.rows.splice(at, 0, row);
            this.announce = `Posisi baru ditambahkan ke ${cfg.groups[group]}.`;
            this.$nextTick(() => document.getElementById(`tp-title-${row.uid}`)?.focus());
        },
        remove(row) {
            const label = this.label(row) || 'tanpa nama';
            this.rows.splice(this.index(row), 1);
            this.announce = `Posisi ${label} dihapus.`;
            this.$nextTick(() => document.getElementById(`tp-add-${row.group}`)?.focus());
        },

        // Price preview, same rule as JobPrices::tenderQuote.
        blocks() {
            return Math.max(0, Math.ceil(this.headcount() / cfg.price.size) - 1);
        },
        onAir() {
            const base = cfg.price.baseDays;
            if (!cfg.price.custom) return cfg.price.fixedDays ?? base;
            const d = parseInt(this.days, 10);
            return d > base ? Math.min(d, cfg.price.maxDays) : base;
        },
        extraDays() {
            return Math.max(0, this.onAir() - cfg.price.baseDays);
        },
        total() {
            return cfg.price.base + this.blocks() * cfg.price.block + (cfg.price.custom ? this.extraDays() * cfg.price.rate : 0);
        },
        rupiah(n) {
            return 'Rp' + Number(n).toLocaleString('id-ID');
        },
    };
}

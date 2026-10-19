// Testimoni carousel: one active card, neighbours dimmed. The position of each card is a data attribute
// (CSS does the moving with transform/opacity only). Arrow keys, buttons, clicking a side card and swipe all work.
export default (count) => ({
    active: 0,
    count,
    startX: null,
    live: '',

    pos(i) {
        const half = Math.floor(this.count / 2);
        const o = ((i - this.active + this.count + half) % this.count) - half;
        return o === 0 ? 'active' : o === -1 ? 'prev' : o === 1 ? 'next' : o < 0 ? 'far-prev' : 'far-next';
    },

    go(i) {
        if (this.count < 1) return;
        this.active = (i + this.count) % this.count;
        this.live = `Testimoni ${this.active + 1} dari ${this.count}`;
    },
    next() { this.go(this.active + 1); },
    prev() { this.go(this.active - 1); },

    // Only side cards react to a click; the active card keeps normal text selection.
    pick(i) { if (this.pos(i) !== 'active') this.go(i); },

    down(e) { this.startX = e.clientX; },
    up(e) {
        if (this.startX === null) return;
        const dx = e.clientX - this.startX;
        this.startX = null;
        if (Math.abs(dx) > 40) dx < 0 ? this.next() : this.prev();
    },
});

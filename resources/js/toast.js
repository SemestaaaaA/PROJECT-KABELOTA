// Short notices at the top of the page: window.kbToast('Tersimpan.', { type: 'success' }).
// The visible toast never takes focus; the text is announced through one polite live region.
// It stays ~2.5 s, pauses while hovered or focused, and can be closed with its button or Esc.

const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const ICONS = { success: 'ph-check-circle', info: 'ph-info', warning: 'ph-warning', error: 'ph-warning-circle' };

function stack() {
    let el = document.querySelector('[data-toast-stack]');
    if (!el) {
        el = document.createElement('div');
        el.className = 'toast-stack';
        el.dataset.toastStack = '';
        document.body.append(el);
    }
    return el;
}

function announce(message) {
    const live = document.querySelector('[data-toast-live]');
    if (!live) return;
    live.textContent = '';
    // A fresh text node after a tick so screen readers announce repeats too.
    setTimeout(() => { live.textContent = message; }, 60);
}

export function kbToast(message, { type = 'success', duration = 2500 } = {}) {
    if (!message) return () => {};
    const el = document.createElement('div');
    el.className = `toast kb-toast is-${ICONS[type] ? type : 'info'}`;
    el.innerHTML = `<i class="ph ${ICONS[type] ?? ICONS.info}" aria-hidden="true"></i><span class="kb-toast-msg" aria-hidden="true"></span>`
        + '<button type="button" class="kb-toast-x" aria-label="Tutup pemberitahuan"><i class="ph ph-x" aria-hidden="true"></i></button>';
    el.querySelector('.kb-toast-msg').textContent = message;
    stack().append(el);
    announce(message);

    let timer;
    let left = duration;
    let startedAt = 0;
    let closed = false;
    const close = () => {
        if (closed) return;
        closed = true;
        clearTimeout(timer);
        el.classList.remove('is-in');
        el.classList.add('is-out');
        setTimeout(() => el.remove(), reduce ? 160 : 280);
    };
    const run = () => { startedAt = Date.now(); timer = setTimeout(close, Math.max(left, 700)); };
    const pause = () => { clearTimeout(timer); left -= Date.now() - startedAt; };

    el.addEventListener('mouseenter', pause);
    el.addEventListener('mouseleave', run);
    el.addEventListener('focusin', pause);
    el.addEventListener('focusout', (e) => { if (!el.contains(e.relatedTarget)) run(); });
    el.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
    el.querySelector('.kb-toast-x').addEventListener('click', close);

    requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('is-in')));
    run();

    return close;
}

window.kbToast = kbToast;

// Server flash: session()->flash('toast', ...) puts the message on the stack as data-flash.
const flash = document.querySelector('[data-toast-stack][data-flash]');
if (flash) {
    try {
        const { message, type } = JSON.parse(flash.dataset.flash);
        setTimeout(() => kbToast(message, { type }), 120);
    } catch { /* malformed flash: ignore */ }
}

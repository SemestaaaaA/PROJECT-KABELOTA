// New in-web notifications as toasts in the bottom-right corner, plus the bell's unread count.
// Polls /notifikasi/baru every 30 s while the tab is visible (and right away when it comes back);
// shared hosting has no websocket. Used on the site and in the admin panel.

const POLL_MS = 30000;
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

function corner() {
    let el = document.querySelector('[data-notif-stack]');
    if (!el) {
        el = document.createElement('div');
        el.className = 'notif-stack';
        el.dataset.notifStack = '';
        el.setAttribute('role', 'region');
        el.setAttribute('aria-label', 'Notifikasi baru');
        document.body.append(el);
    }
    return el;
}

function announce(text) {
    const live = document.querySelector('[data-toast-live]');
    if (live) { live.textContent = ''; setTimeout(() => { live.textContent = text; }, 60); }
}

export function notifToast({ title, body, open }) {
    const el = document.createElement('div');
    el.className = 'notif-toast';
    el.innerHTML = '<span class="notif-ic" aria-hidden="true"><i class="ph ph-bell-ringing"></i></span>'
        + '<div class="notif-txt"><b></b><p></p><a class="notif-open">Buka</a></div>'
        + '<button type="button" class="notif-x" aria-label="Tutup notifikasi"><i class="ph ph-x" aria-hidden="true"></i></button>'
        + '<span class="notif-bar" aria-hidden="true"></span>';
    el.querySelector('b').textContent = title;
    const p = el.querySelector('p');
    body ? (p.textContent = body) : p.remove();
    el.querySelector('.notif-open').href = open;
    corner().prepend(el);
    announce(`${title}. ${body || ''}`);

    let timer;
    const close = () => {
        clearTimeout(timer);
        el.classList.add('is-out');
        setTimeout(() => el.remove(), reduce ? 120 : 260);
    };
    const run = () => { timer = setTimeout(close, 8000); };
    el.addEventListener('mouseenter', () => { clearTimeout(timer); el.classList.add('is-held'); });
    el.addEventListener('mouseleave', () => { el.classList.remove('is-held'); run(); });
    el.addEventListener('focusin', () => { clearTimeout(timer); el.classList.add('is-held'); });
    el.querySelector('.notif-x').addEventListener('click', close);
    requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('is-in')));
    run();
}

export function startNotifFeed(feedUrl, since, onItem = notifToast) {
    let busy = false;
    const poll = async () => {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const res = await fetch(`${feedUrl}?setelah=${encodeURIComponent(since)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();
            since = data.now;
            data.items.slice().reverse().forEach((item) => onItem(item));
            if (data.items.length) window.dispatchEvent(new CustomEvent('kb-notif-items', { detail: data.items }));
            window.dispatchEvent(new CustomEvent('kb-notif-count', { detail: data.unread }));
        } catch { /* offline or logged out: try again next round */ } finally {
            busy = false;
        }
    };
    setInterval(poll, POLL_MS);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
}

const feed = document.querySelector('[data-notif-feed]');
if (feed) startNotifFeed(feed.dataset.notifFeed, feed.dataset.notifSince);

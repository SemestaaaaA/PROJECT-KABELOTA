// Dot grid behind the hero headline that reacts to the mouse (desktop with a fine pointer only).
// Dots near the cursor drift away and warm to yellow. Touch, coarse pointers and reduced motion keep the static CSS dots.
const STEP = 22;
const RADIUS = 150;
const PUSH = 20;

function init() {
    const host = document.querySelector('.hero-copy');
    if (!host) return;
    const fine = matchMedia('(hover: hover) and (pointer: fine)').matches;
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!fine || calm || matchMedia('(max-width: 860px)').matches) return;

    const canvas = document.createElement('canvas');
    canvas.className = 'hero-dots';
    canvas.setAttribute('aria-hidden', 'true');
    host.prepend(canvas);
    host.classList.add('has-dots');
    const ctx = canvas.getContext('2d');

    let w = 0, h = 0, dpr = 1, ink, hot, raf = 0;
    const mouse = { x: -9999, y: -9999, sx: -9999, sy: -9999, power: 0, target: 0 };

    const colors = () => {
        const cs = getComputedStyle(host);
        const mix = parseFloat(cs.getPropertyValue('--dot-mix')) || 45;
        ink = { c: cs.getPropertyValue('--line-strong').trim() || '#B9B9B3', a: Math.min(1, mix / 100) };
        hot = cs.getPropertyValue('--yellow').trim() || '#F5B800';
    };

    const size = () => {
        const r = canvas.getBoundingClientRect();
        dpr = Math.min(2, devicePixelRatio || 1);
        w = r.width; h = r.height;
        canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    };

    const draw = () => {
        ctx.clearRect(0, 0, w, h);
        const cols = Math.ceil(w / STEP) + 1, rows = Math.ceil(h / STEP) + 1;
        for (let i = 0; i < cols; i++) {
            for (let j = 0; j < rows; j++) {
                let x = i * STEP + STEP / 2, y = j * STEP + STEP / 2;
                const dx = x - mouse.sx, dy = y - mouse.sy, d = Math.hypot(dx, dy);
                let f = 0;
                if (d < RADIUS && mouse.power > 0.001) {
                    f = (1 - d / RADIUS) ** 2 * mouse.power;
                    const k = d || 1;
                    x += (dx / k) * PUSH * f; y += (dy / k) * PUSH * f;
                }
                ctx.globalAlpha = f > 0 ? Math.min(1, ink.a + f * 0.7) : ink.a;
                ctx.fillStyle = f > 0.08 ? hot : ink.c;
                ctx.beginPath();
                ctx.arc(x, y, 1.4 + f * 2.2, 0, 6.2832);
                ctx.fill();
            }
        }
    };

    const tick = () => {
        mouse.sx += (mouse.x - mouse.sx) * 0.22;
        mouse.sy += (mouse.y - mouse.sy) * 0.22;
        mouse.power += (mouse.target - mouse.power) * 0.14;
        draw();
        const moving = Math.abs(mouse.x - mouse.sx) > 0.3 || Math.abs(mouse.y - mouse.sy) > 0.3;
        raf = moving || Math.abs(mouse.target - mouse.power) > 0.004 ? requestAnimationFrame(tick) : 0;
    };
    const wake = () => { if (!raf) raf = requestAnimationFrame(tick); };

    addEventListener('pointermove', (e) => {
        const r = canvas.getBoundingClientRect();
        const x = e.clientX - r.left, y = e.clientY - r.top;
        const inside = x > -RADIUS && y > -RADIUS && x < w + RADIUS && y < h + RADIUS;
        if (inside && mouse.target === 0) { mouse.sx = x; mouse.sy = y; }
        mouse.x = x; mouse.y = y; mouse.target = inside ? 1 : 0;
        wake();
    }, { passive: true });
    document.documentElement.addEventListener('pointerleave', () => { mouse.target = 0; wake(); });
    new ResizeObserver(() => { size(); draw(); }).observe(canvas);
    new MutationObserver(() => { colors(); draw(); }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'class'] });
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => { colors(); draw(); });
    colors(); size(); draw();
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

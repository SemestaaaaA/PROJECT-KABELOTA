// Phones (Chrome Android) can lose read access to a picked file from Drive, Photos
// or Downloads before the form is sent, and the browser then aborts the submit with
// "File Anda tidak dapat diakses". Reading the bytes into memory right after the pick
// means the submit never touches the device file again.

export const FILE_ERROR = 'File tidak dapat dibaca dari perangkat. Pilih ulang file dari penyimpanan HP (jangan dari Google Drive yang belum diunduh).';

const DOWNSCALE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const DOWNSCALE_OVER = 1.5 * 1024 * 1024;
const MAX_SIDE = 1600;

const inMemory = new WeakSet();
const pending = new WeakMap();

function errorEl(input) {
    let el = input.id ? document.querySelector(`[data-file-err-for="${input.id}"]`) : null;
    if (!el) {
        el = document.createElement('p');
        el.className = 'file-err';
        el.setAttribute('aria-live', 'polite');
        if (input.id) el.dataset.fileErrFor = input.id;
        const fld = input.closest('.fld');
        fld ? fld.append(el) : (input.closest('.doc') ?? input).after(el);
    }
    if (!el.id) el.id = `file-err-${input.id || Math.random().toString(36).slice(2)}`;
    return el;
}

function setError(input, message) {
    const el = errorEl(input);
    el.textContent = message;
    // .err only while visible, so the load-time .fld .err linker in app.js skips empty regions.
    el.classList.toggle('err', !!message);
    const ids = (input.getAttribute('aria-describedby') || '').split(' ').filter((id) => id && id !== el.id);
    if (message) {
        input.setAttribute('aria-invalid', 'true');
        ids.push(el.id);
    } else {
        input.removeAttribute('aria-invalid');
    }
    ids.length ? input.setAttribute('aria-describedby', ids.join(' ')) : input.removeAttribute('aria-describedby');
}

async function downscale(file) {
    if (!DOWNSCALE_TYPES.includes(file.type) || file.size <= DOWNSCALE_OVER || typeof createImageBitmap !== 'function') return file;
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, file.type, 0.85));
        if (!blob || !blob.size || blob.size >= file.size || blob.type !== file.type) return file;
        return new File([blob], file.name, { type: file.type, lastModified: file.lastModified });
    } catch (e) {
        return file;
    }
}

async function readIntoMemory(file, opts) {
    if (inMemory.has(file)) return file;
    if (!file.size) throw new Error('empty file');
    const buffer = await file.arrayBuffer();
    if (!buffer.byteLength) throw new Error('empty read');
    let copy = new File([buffer], file.name, { type: file.type, lastModified: file.lastModified });
    if (opts.downscale) copy = await downscale(copy);
    inMemory.add(copy);
    return copy;
}

/**
 * Replace the input's files with in-memory copies. Resolves to the first file,
 * or null when nothing is selected or the device file can no longer be read
 * (the input is then cleared and an inline error is shown).
 */
export function stabilizeFile(input, opts = {}) {
    if (pending.has(input)) return pending.get(input);
    const files = Array.from(input.files || []);
    if (!files.length) return Promise.resolve(null);
    if (files.every((f) => inMemory.has(f))) return Promise.resolve(files[0]);
    const downscaleOpt = opts.downscale ?? input.hasAttribute('data-downscale');

    const job = Promise.all(files.map((f) => readIntoMemory(f, { downscale: downscaleOpt })))
        .then((copies) => {
            // The user may have picked another file while this one was read.
            if (input.files[0] !== files[0]) return input.files[0] ?? null;
            const dt = new DataTransfer();
            copies.forEach((c) => dt.items.add(c));
            input.files = dt.files;
            setError(input, '');
            return input.files[0];
        })
        .catch(() => {
            input.value = '';
            setError(input, FILE_ERROR);
            input.dispatchEvent(new CustomEvent('kb-file-invalid', { bubbles: true }));
            return null;
        })
        .finally(() => pending.delete(input));
    pending.set(input, job);
    return job;
}

// Read every picked file at once, whether or not the field has its own handler.
// Capture phase so the read is already underway when Alpine's @change runs.
document.addEventListener('change', (e) => {
    if (e.target instanceof HTMLInputElement && e.target.type === 'file') stabilizeFile(e.target);
}, true);

// Safety net: never let a form send a file that is empty or still on the device.
const resubmitting = new WeakSet();
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || resubmitting.has(form)) return;
    const inputs = Array.from(form.querySelectorAll('input[type=file]')).filter((i) => i.files?.length);
    const unsafe = inputs.filter((i) => pending.has(i) || Array.from(i.files).some((f) => !inMemory.has(f) || !f.size));
    if (!unsafe.length) return;

    e.preventDefault();
    e.stopImmediatePropagation();
    const submitter = e.submitter;
    Promise.all(unsafe.map((i) => stabilizeFile(i))).then((results) => {
        const failed = unsafe.find((_, n) => !results[n]);
        if (failed) {
            // Next task, so a wizard step revealed by kb-file-invalid is visible first.
            setTimeout(() => {
                failed.focus({ preventScroll: true });
                errorEl(failed).scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            }, 0);
            return;
        }
        resubmitting.add(form);
        try {
            submitter && submitter.form === form ? form.requestSubmit(submitter) : form.requestSubmit();
        } finally {
            resubmitting.delete(form);
        }
    });
}, true);

// Create the live regions up front so screen readers announce later errors.
const prepare = () => document.querySelectorAll('input[type=file]').forEach(errorEl);
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', prepare) : prepare();

window.kbStabilizeFile = stabilizeFile;

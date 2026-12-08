import { formatBytes } from './format';

/**
 * PB-69 (hand-test fix): the browser half of every upload slot (FileDropzone). A chosen file is
 * checked here first (its type and size, with the same sentences as the server), sent to
 * POST /uploads with its progress, and removed with DELETE once the Undo has passed.
 */

export const UPLOAD_URL = '/uploads';

/** How long Remove can be undone before the file is deleted from the server. */
export const UNDO_MS = 8000;

export const WRONG_TYPE = 'Upload a PDF, JPG or PNG file.';
export const FAILED = 'The upload didn’t finish. Check your connection and try again.';

/** The file extensions an `accept` list allows: ".pdf,application/pdf" gives ['pdf']. */
export function acceptedExtensions(accept = '') {
    return accept
        .split(',')
        .map((part) => part.trim().toLowerCase())
        .filter((part) => part.startsWith('.'))
        .map((part) => part.slice(1));
}

/** "PDF", "JPG" or "PNG" from a file's name (the server sends the type it detected). */
export function fileTypeLabel(name = '') {
    const extension = name.includes('.') ? name.split('.').pop().toUpperCase() : '';
    return extension === 'JPEG' ? 'JPG' : extension || 'File';
}

/**
 * Why this file can't be uploaded, or null. The server checks again (the real type, read from
 * the content); this only saves sending a file that will be refused.
 */
export function checkFile(file, { accept, maxBytes, tooLargeMessage, wrongTypeMessage = WRONG_TYPE } = {}) {
    if (!file) return null;
    const allowed = acceptedExtensions(accept);
    const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
    if (allowed.length && !allowed.includes(extension)) return wrongTypeMessage;
    if (maxBytes && file.size > maxBytes) {
        const rule = tooLargeMessage ?? `Files must be ${formatBytes(maxBytes).replace('.0 ', ' ')} or smaller.`;
        return `This file is ${formatBytes(file.size)}. ${rule}`;
    }
    return null;
}

/**
 * What a screen reader hears as a file uploads: once as it starts, at each quarter, and when
 * it is done. Returns the sentence for this percentage, or null when there is nothing new
 * (`last` is the last quarter announced).
 */
export function progressAnnouncement(name, percent, last) {
    const quarter = Math.min(100, Math.floor(percent / 25) * 25);
    if (quarter <= last) return null;
    if (quarter >= 100) return { quarter, text: `${name} uploaded.` };
    if (quarter === 0) return { quarter, text: `Uploading ${name}.` };
    return { quarter, text: `${name}: ${quarter}% uploaded.` };
}

/**
 * A form's required upload slots that are still empty: each gets its sentence as an error and
 * the first one takes the focus. Returns true when any is missing (don't send the form). The
 * server checks again.
 */
export function missingUploads(form, required) {
    const missing = Object.keys(required).filter((field) => !form.data[field]);
    if (missing.length === 0) return false;
    form.setError(Object.fromEntries(missing.map((field) => [field, required[field]])));
    if (typeof document !== 'undefined') document.getElementById(missing[0])?.focus();
    return true;
}

/** The ids the server takes in place of the uploaded files: { salary_slip: '01J…' }. */
export function uploadIds(data, fields) {
    return Object.fromEntries(fields.map((field) => [field, data[field]?.id ?? null]));
}

/** Laravel's CSRF token, from the XSRF-TOKEN cookie it sets on every response. */
export function xsrfToken(cookie = typeof document === 'undefined' ? '' : document.cookie) {
    const match = cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

const jsonHeaders = () => ({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() });

/**
 * Sends one file for a slot. Resolves { file } (id, name, size, type, url) or { error }: the
 * server's own sentence when it refused the file (422), or FAILED with `retry: true` when the
 * upload didn't finish (no connection, a server error), so the slot can offer Try again.
 */
export function sendFile(file, purpose, onProgress = () => {}) {
    return new Promise((resolve) => {
        const request = new XMLHttpRequest();
        request.open('POST', UPLOAD_URL);
        for (const [name, value] of Object.entries(jsonHeaders())) request.setRequestHeader(name, value);
        request.responseType = 'json';
        request.upload.onprogress = (event) => event.lengthComputable && onProgress(Math.round((event.loaded / event.total) * 100));
        request.onload = () => {
            if (request.status === 201) return resolve({ file: request.response });
            const refused = request.status === 422 ? Object.values(request.response?.errors ?? {})[0]?.[0] : null;
            if (refused) return resolve({ error: refused, retry: false });
            if (request.status === 429) return resolve({ error: 'Too many uploads in a minute. Wait a moment, then try again.', retry: true });
            return resolve({ error: FAILED, retry: true });
        };
        request.onerror = () => resolve({ error: FAILED, retry: true });
        const body = new FormData();
        body.append('purpose', purpose);
        body.append('file', file);
        onProgress(0);
        request.send(body);
    });
}

/** Deletes a file on the server. keepalive lets it finish while the page is closing. */
export function deleteFile(url) {
    return fetch(url, { method: 'DELETE', headers: jsonHeaders(), credentials: 'same-origin', keepalive: true }).catch(() => {});
}

/*
 * Removals waiting for their Undo to pass. Each runs when its time is up, when its toast is
 * closed, or when the page is being left, whichever comes first, and only once.
 */
const pending = new Map();

export function scheduleRemoval(key, run, ms = UNDO_MS) {
    cancelRemoval(key);
    const timer = setTimeout(() => runRemoval(key), ms);
    pending.set(key, { run, timer });
}

export function cancelRemoval(key) {
    const removal = pending.get(key);
    if (!removal) return false;
    clearTimeout(removal.timer);
    pending.delete(key);
    return true;
}

export function runRemoval(key) {
    const removal = pending.get(key);
    if (!removal) return;
    clearTimeout(removal.timer);
    pending.delete(key);
    removal.run();
}

export function runAllRemovals() {
    for (const key of [...pending.keys()]) runRemoval(key);
}

if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
    window.addEventListener('pagehide', runAllRemovals);
}

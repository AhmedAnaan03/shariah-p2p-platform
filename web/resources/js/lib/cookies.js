/**
 * Writes a first-party cookie from the browser (PB-64): the landing page's mode for the visit and
 * a guest's theme choice. The server lists these names as unencrypted (bootstrap/app.php), so it
 * can read what the browser wrote.
 *
 * Wrapped in try/catch: a browser that blocks cookies (or a sandboxed frame) throws on
 * `document.cookie`, and a remembered preference must never break the page. Returns whether the
 * cookie was written. With no `maxAge` it is a session cookie, gone when the browser closes.
 */
export function writeCookie(name, value, { maxAge } = {}, doc = globalThis.document) {
    try {
        if (!doc) return false;
        const parts = [`${name}=${encodeURIComponent(value)}`, 'path=/', 'SameSite=Lax'];
        if (maxAge !== undefined) parts.push(`max-age=${maxAge}`);
        doc.cookie = parts.join('; ');
        return true;
    } catch {
        return false;
    }
}

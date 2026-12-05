import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * PB-65 review, item 3: every cookie the browser writes is in the Privacy Policy's Cookies table
 * (tests/Feature/Legal/CookiesDocumentedTest.php checks the server's). Cookies are written only
 * through lib/cookies.js (writeCookie); its first argument is a name or a constant holding one.
 */
const JS = fileURLToPath(new URL('../', import.meta.url)); // resources/js/
const PRIVACY = fileURLToPath(new URL('../../legal/privacy-1.0.md', import.meta.url));

function sourceFiles(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return sourceFiles(path);
        return /\.(jsx?|mjs)$/.test(name) && !/\.test\./.test(name) ? [path] : [];
    });
}

function documented() {
    const section = readFileSync(PRIVACY, 'utf8').split('## Cookies')[1].split('\n## ')[0];
    return [...section.matchAll(/^\| `([^`]+)`/gm)].map((match) => match[1]);
}

describe('cookies the browser writes (PB-65)', () => {
    const files = sourceFiles(JS).map((path) => [relative(JS, path), readFileSync(path, 'utf8')]);
    const all = files.map(([, source]) => source).join('\n');

    it('TC-65-JS-C01 only lib/cookies.js touches document.cookie', () => {
        const writers = files.filter(([path, source]) => path !== 'lib/cookies.js' && /document\.cookie\s*=|\.cookie\s*=\s*parts/.test(source)).map(([path]) => path);
        expect(writers).toEqual([]);
    });

    it('TC-65-JS-C02 every name passed to writeCookie is in the Privacy Policy', () => {
        const names = [...all.matchAll(/writeCookie\(\s*([^,]+),/g)]
            .map((match) => match[1].trim())
            .filter((arg) => arg !== 'name') // the helper's own signature
            .map((arg) => {
                const literal = arg.match(/^['"`]([^'"`]+)['"`]$/);
                if (literal) return literal[1];
                const constant = all.match(new RegExp(`(?:const|let)\\s+${arg}\\s*=\\s*['"\`]([^'"\`]+)['"\`]`));
                return constant ? constant[1] : `unresolved:${arg}`;
            });

        expect(names.length).toBeGreaterThanOrEqual(3);
        expect(names.filter((name) => name.startsWith('unresolved:'))).toEqual([]);
        expect(new Set(names)).toEqual(new Set(['landing_mode', 'theme_choice', 'theme_system_at_choice']));
        for (const name of names) {
            expect(documented(), name).toContain(name);
        }
    });
});

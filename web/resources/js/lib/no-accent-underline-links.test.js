import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * REDESIGN-4: links come in three looks, all in TextLink (action, inline, back). The old blue
 * underlined link (text-accent-ink with an underline) must not come back anywhere else, whether in
 * a class string or a stylesheet rule. Anything that needs a link look uses TextLink, or its
 * `linkClasses()` for an element that only looks like a link.
 */
const ROOT = fileURLToPath(new URL('../../', import.meta.url)); // resources/
const ALLOWED = ['js/components/TextLink.jsx'];

const ACCENT = /(?<![\w-])(?:[\w-]+:)*(?:text|decoration)-accent(?:-ink|-strong)?(?![\w-])|var\(--(?:color-)?accent(?:-ink|-strong)?\)/;
const UNDERLINE = /(?<![\w-])(?:[\w-]+:)*underline(?![\w-])|text-decoration(?:-line)?:\s*underline/;

/** True when one class string or CSS line pairs an accent colour with an underline. */
export function isAccentUnderline(text) {
    return ACCENT.test(text) && UNDERLINE.test(text);
}

function sourceFiles(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return sourceFiles(path);
        return /\.(jsx?|css)$/.test(name) && !/\.test\.jsx?$/.test(name) ? [path] : [];
    });
}

describe('no accent underlined links outside TextLink', () => {
    const files = sourceFiles(join(ROOT, 'js'))
        .concat(sourceFiles(join(ROOT, 'css')))
        .filter((file) => !ALLOWED.includes(file.slice(ROOT.length)));

    it('TC-R4-G01 the rule catches the old style (invalid) and passes the new ones (valid)', () => {
        expect(isAccentUnderline('font-medium text-accent-ink underline underline-offset-2')).toBe(true);
        expect(isAccentUnderline("link: 'text-accent-ink underline-offset-4 hover:underline'")).toBe(true);
        expect(isAccentUnderline('color: var(--accent-ink); text-decoration: underline;')).toBe(true);
        expect(isAccentUnderline('text-ink underline decoration-ink/35 underline-offset-4')).toBe(false);
        expect(isAccentUnderline('text-caption text-accent-ink uppercase')).toBe(false);
        expect(isAccentUnderline('')).toBe(false);
    });

    it('TC-R4-G02 scans every page, component, helper and stylesheet', () => {
        expect(files.length).toBeGreaterThan(100);
        expect(files.some((f) => f.endsWith('Breadcrumbs.jsx'))).toBe(true);
        expect(files.some((f) => f.endsWith('app.css'))).toBe(true);
    });

    it('TC-R4-G03 finds none', () => {
        const hits = files.flatMap((file) =>
            readFileSync(file, 'utf8')
                .split('\n')
                .flatMap((line, i) => (isAccentUnderline(line) ? [`${file.slice(ROOT.length)}:${i + 1}: ${line.trim().slice(0, 120)}`] : [])),
        );
        expect(hits).toEqual([]);
    });
});

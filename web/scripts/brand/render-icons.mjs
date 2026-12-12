// Renders the logo's PNG and ICO fallbacks from the SVG sources that scripts/brand/build-logo.py
// writes, in headless Chromium (the same engine the screenshots use), so every size is drawn
// from the vector rather than scaled from another bitmap. Chrome as in scripts/screenshots.mjs. ImageMagick packs the ICO.
//
//   node scripts/brand/render-icons.mjs                 the files in public/
//   node scripts/brand/render-icons.mjs --wordmark=DIR  also logo-wordmark.svg and a 2000 px PNG of it
//   node scripts/brand/render-icons.mjs --preview=DIR   also the favicon at 16, 32 and 48 px, on a
//                                                       light and a dark tab bar, to judge by eye
import { execFileSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const web = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const brand = join(web, 'resources/brand');
const pub = join(web, 'public');
const arg = (name) => process.argv.find((a) => a.startsWith(`--${name}=`))?.split('=')[1];

const CHROME = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
const page = await browser.newPage();

// One SVG drawn at width x height CSS pixels (device scale 1) on `background` (transparent if none).
async function render(svgFile, out, width, height = width, background = null, scheme = 'light') {
    await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: scheme }]);
    await page.setViewport({ width, height, deviceScaleFactor: 1 });
    const svg = readFileSync(svgFile, 'utf8');
    await page.setContent(
        `<style>html,body{margin:0;background:${background ?? 'transparent'}}img{display:block;width:${width}px;height:${height}px}</style>` +
            `<img src="data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}">`,
    );
    await page.$eval('img', (img) => img.decode());
    await page.screenshot({ path: out, omitBackground: !background, clip: { x: 0, y: 0, width, height } });
}

const work = mkdtempSync(join(tmpdir(), 'amanah-icons-'));

// favicon.ico: 16, 32 and 48 px, the light-bar tile (also fine on a dark bar: it has its own tile).
for (const size of [16, 32, 48]) await render(join(brand, 'icon-favicon.svg'), join(work, `favicon-${size}.png`), size);
execFileSync('magick', [16, 32, 48].map((s) => join(work, `favicon-${s}.png`)).concat(join(pub, 'favicon.ico')));

// The touch icon (no transparency: iOS fills it black) and the web-app manifest's icons.
await render(join(brand, 'icon-square.svg'), join(pub, 'apple-touch-icon.png'), 180, 180, '#161A21');
await render(join(brand, 'icon-square.svg'), join(pub, 'icon-192.png'), 192, 192, '#161A21');
await render(join(brand, 'icon-square.svg'), join(pub, 'icon-512.png'), 512, 512, '#161A21');

const wordmark = arg('wordmark');
if (wordmark) {
    mkdirSync(wordmark, { recursive: true });
    for (const variant of ['', '-dark', '-shariah', '-shariah-dark']) {
        const svgFile = join(brand, `logo-wordmark${variant}.svg`);
        const [, , w, h] = readFileSync(svgFile, 'utf8').match(/viewBox="([^"]+)"/)[1].split(' ').map(Number);
        copyFileSync(svgFile, join(wordmark, `logo-wordmark${variant}.svg`));
        await render(svgFile, join(wordmark, `logo-wordmark${variant}-2000.png`), 2000, Math.round((2000 * h) / w));
    }
}

const preview = arg('preview');
if (preview) {
    mkdirSync(preview, { recursive: true });
    for (const [scheme, bar] of [['light', '#DEE1E6'], ['dark', '#35363A']]) {
        for (const file of ['favicon.svg', 'favicon-shariah.svg']) {
            for (const size of [16, 32, 48]) {
                await render(join(pub, file), join(preview, `${file.replace('.svg', '')}-${scheme}-${size}.png`), size, size, bar, scheme);
            }
        }
    }
}

await browser.close();
rmSync(work, { recursive: true });
execFileSync('oxipng', ['-q', '-o', '4', '--strip', 'safe', ...['apple-touch-icon', 'icon-192', 'icon-512'].map((n) => join(pub, `${n}.png`))]);
console.log('Wrote public/favicon.ico, apple-touch-icon.png, icon-192.png, icon-512.png' + (wordmark ? `, ${wordmark}` : '') + (preview ? `, ${preview}` : ''));

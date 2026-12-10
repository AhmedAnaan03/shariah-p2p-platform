// Render a Mermaid file to PNG with the web app's Playwright: node render_mermaid.mjs in.mmd out.png
// Mermaid itself is not a project dependency: point MERMAID_JS at a mermaid.min.js (npm i mermaid@11 in a temp folder).
import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const web = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'web');
const { chromium } = createRequire(join(web, 'package.json'))('playwright');
const [input, output] = process.argv.slice(2);
const mermaidJs = process.env.MERMAID_JS;
if (!mermaidJs) throw new Error('Set MERMAID_JS to the path of mermaid.min.js');

const browser = await chromium.launch({ channel: process.env.CAPTURE_CHANNEL ?? 'chrome' });
const page = await browser.newPage({ deviceScaleFactor: 1, viewport: { width: 2400, height: 1600 } });
await page.setContent('<!doctype html><body style="margin:0;background:#fff"><div id="d"></div></body>');
await page.addScriptTag({ content: readFileSync(mermaidJs, 'utf8') });
await page.evaluate(async (src) => {
    window.mermaid.initialize({ startOnLoad: false, theme: 'neutral', er: { useMaxWidth: false } });
    const { svg } = await window.mermaid.render('erd', src);
    document.getElementById('d').innerHTML = svg;
}, readFileSync(input, 'utf8'));
// Keep the vector version beside the PNG: it scales to any page size in the report.
writeFileSync(output.replace(/\.png$/, '.svg'), await page.locator('#d').innerHTML());
// Chrome cannot paint a screenshot much past 16,000 px: draw the PNG 6,000 px wide.
await page.evaluate(() => {
    const svg = document.querySelector('#d svg');
    svg.style.maxWidth = 'none';
    svg.style.width = '6000px';
    svg.style.height = 'auto';
});
const box = await page.locator('#d svg').boundingBox();
await page.setViewportSize({ width: Math.ceil(box.width), height: Math.ceil(box.height) });
await page.locator('#d svg').screenshot({ path: output });
await browser.close();

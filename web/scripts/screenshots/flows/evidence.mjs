// Evidence: response headers (CSP with its nonce, no HSTS on localhost), the risk service's /health,
// and a green CI run on GitHub.
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { BASE, FLOWS, RISK, TMP, part, session, settle, snap } from '../capture.mjs';

const escape = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

FLOWS.evidence = async () => {
    let page;
    if (part('headers')) {
        // Headless Chrome has no DevTools window to photograph, so the headers the browser received
        // for GET /login are laid out the way DevTools' Headers tab lists them.
        page = await session(null);
        const response = await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
        const headers = await response.allHeaders();
        const rows = Object.entries(headers)
            .filter(([name]) => !['set-cookie', 'date'].includes(name))
            .sort(([a], [b]) => a.localeCompare(b))
            .map(([name, value]) => `<tr><th>${escape(name)}</th><td>${escape(value).replace(/(nonce-[^']+)/g, '<mark>$1</mark>')}</td></tr>`)
            .join('');
        const hsts = 'strict-transport-security' in headers;
        const html = `<!doctype html><meta charset="utf-8"><title>Response headers</title><style>
            body{font:13px/1.5 -apple-system,system-ui,sans-serif;margin:0;background:#fff;color:#1f1f1f}
            header{background:#f1f3f4;border-bottom:1px solid #d0d7de;padding:8px 14px;font-weight:600}
            .req{padding:10px 14px;border-bottom:1px solid #e5e7eb}.req b{display:inline-block;width:130px;color:#5f6368;font-weight:500}
            h2{font-size:13px;margin:0;padding:8px 14px;background:#f8f9fa;border-bottom:1px solid #e5e7eb}
            table{border-collapse:collapse;width:100%}th{text-align:left;vertical-align:top;width:250px;padding:5px 14px;color:#5f6368;font-weight:500}
            td{padding:5px 14px 5px 0;font-family:ui-monospace,Menlo,monospace;font-size:12px;word-break:break-all}
            mark{background:#fff3b0}.note{margin:12px 14px;padding:10px 12px;border-radius:6px;background:${hsts ? '#fde8e8' : '#e6f4ea'}}</style>
            <header>Network › login › Headers</header>
            <div class="req"><b>Request URL</b>http://localhost:8000/login<br><b>Request method</b>GET<br><b>Status code</b>${response.status()} ${escape(response.statusText())}</div>
            <h2>Response headers (${Object.keys(headers).length - 2} shown; cookies and date left out)</h2><table>${rows}</table>
            <div class="note">${hsts ? 'Strict-Transport-Security WAS sent' : 'No <b>strict-transport-security</b> header: the app never sends HSTS for localhost or an IP address, so the HTTPS demo cannot lock the browser onto HTTPS for localhost.'}</div>`;
        const file = join(TMP, 'headers.html');
        writeFileSync(file, html);
        await page.goto(`file://${file}`);
        await snap(page, {
            file: '5.5/06-guest-response-headers',
            role: 'Guest',
            url: 'GET /login (response headers)',
            fr: 'NFR1',
            caption:
                'The response headers of the sign-in page with the built assets served and the Content-Security-Policy on. The policy allows scripts and styles only from the app itself or with the per-request nonce (highlighted), and forbids framing; the other headers block MIME sniffing and limit the referrer. No Strict-Transport-Security header is sent on localhost.',
        });
        await page.context().close();
    }

    if (part('health')) {
        page = await session(null);
        // The browser shows raw JSON on one line; the same answer is laid out indented, as a JSON viewer would.
        const response = await page.request.get(`${RISK}/health`);
        const body = JSON.stringify(await response.json(), null, 2);
        const file = join(TMP, 'health.html');
        writeFileSync(
            file,
            `<!doctype html><meta charset="utf-8"><title>/health</title><style>
            body{margin:0;font:13px/1.5 -apple-system,system-ui,sans-serif;background:#fff;color:#1f1f1f}
            header{background:#f1f3f4;border-bottom:1px solid #d0d7de;padding:8px 14px}
            pre{margin:0;padding:14px;font:13px/1.55 ui-monospace,Menlo,monospace}</style>
            <header><b>GET</b> ${escape(RISK)}/health &nbsp;·&nbsp; ${response.status()} ${escape(response.statusText())} &nbsp;·&nbsp; ${escape(response.headers()['content-type'] ?? '')}</header>
            <pre>${escape(body)}</pre>`,
        );
        await page.goto(`file://${file}`);
        await snap(page, {
            file: '5.2/02-risk-service-health',
            role: 'System',
            url: `${RISK}/health`,
            fr: 'FR4',
            caption:
                'The JSON answer of the Flask risk service’s /health endpoint. It reports that both models (individual and SME) are loaded at version 1.0.0, that the installed numpy, scikit-learn and XGBoost versions match the ones the models were trained with, and that credit report parsing is available. Laravel checks this before every demo reset.',
        });
        await page.context().close();
    }

    if (part('ci')) {
        page = await session(null);
        const run = process.env.CAPTURE_CI_RUN ?? '48315038603';
        await page.goto(`https://github.com/AhmedAnaan03/shariah-p2p-platform/actions/runs/${run}`, { waitUntil: 'networkidle' });
        await settle(page);
        page.problems = []; // GitHub's own console messages are not the app's.
        await snap(page, {
            file: '5.2/01-github-ci-run-green',
            role: 'System',
            viewportOnly: true,
            fr: 'NFR1, NFR3',
            caption:
                'A green run of the GitHub Actions CI workflow on the main branch after the last feature was merged. It has two jobs: "Laravel tests (web)" builds the front end, runs the Vitest suite, the colour-contrast check and the PHPUnit suite, and "pytest (risk-service)" runs the Python tests of the scoring service. Warnings count as failures, and a pull request is merged only when every check is green.',
        });
        await page.context().close();
    }
};

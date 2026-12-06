// PB-44: HTTPS for the demo environment. `php artisan serve` speaks only plain HTTP, so this small
// proxy serves https://localhost:8443 and passes each request to the app on 127.0.0.1:8000,
// telling Laravel it arrived over HTTPS (X-Forwarded-Proto; bootstrap/app.php trusts only a proxy
// on this machine). The app then sends `upgrade-insecure-requests`, and with
// SESSION_SECURE_COOKIE=true its cookies are HTTPS-only. Neither the app nor this proxy sends HSTS
// here: a browser would remember it for localhost on every port and force the plain-HTTP app on
// localhost:8000 onto HTTPS too.
//
//   npm run build && php artisan serve       the built app (the Vite dev server is plain HTTP;
//                                            see docs/uat/UAT-GUIDE.md to keep composer run dev)
//   npm run serve:https                      then open https://localhost:8443
//
// The certificate is self-signed for localhost (made once with openssl, kept in
// storage/framework/https, not committed), so the browser asks once to accept it. A real
// deployment gets its certificate from the web server (web/README.md, "Security").
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import http from 'node:http';
import https from 'node:https';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const DIR = resolve(ROOT, 'storage/framework/https');
const KEY = resolve(DIR, 'localhost-key.pem');
const CERT = resolve(DIR, 'localhost.pem');
const PORT = Number(process.env.HTTPS_PORT ?? 8443);
const TARGET = new URL(process.env.HTTPS_TARGET ?? 'http://127.0.0.1:8000');

// The built assets (/build/...) are files PHP's server sends without Laravel, so they come back
// without the app's security headers; the proxy adds them, as a web server would in a deployment.
const STATIC_HEADERS = {
    'x-content-type-options': 'nosniff',
    'cross-origin-resource-policy': 'same-origin',
    'permissions-policy': 'camera=(), microphone=(), geolocation=(), payment=()',
};

if (!existsSync(KEY) || !existsSync(CERT)) {
    execFileSync(
        'openssl',
        [
            'req',
            '-x509',
            '-newkey',
            'rsa:2048',
            '-nodes',
            '-sha256',
            '-days',
            '365',
            '-keyout',
            KEY,
            '-out',
            CERT,
            '-subj',
            '/CN=localhost',
            '-addext',
            'subjectAltName=DNS:localhost,IP:127.0.0.1',
        ],
        {
            stdio: 'ignore',
        },
    );
    console.log(`Made a self-signed certificate for localhost in ${DIR}.`);
}

https
    .createServer({ key: readFileSync(KEY), cert: readFileSync(CERT) }, (request, response) => {
        const upstream = http.request(
            {
                hostname: TARGET.hostname,
                port: TARGET.port,
                method: request.method,
                path: request.url,
                headers: {
                    ...request.headers,
                    'x-forwarded-proto': 'https',
                    'x-forwarded-host': request.headers.host ?? `localhost:${PORT}`,
                    'x-forwarded-port': String(PORT),
                    'x-forwarded-for': request.socket.remoteAddress ?? '',
                },
            },
            (reply) => {
                response.writeHead(reply.statusCode ?? 502, { ...STATIC_HEADERS, ...reply.headers });
                reply.pipe(response);
            },
        );
        upstream.on('error', () => {
            response.writeHead(502, { 'content-type': 'text/plain' });
            response.end(`The app isn't answering on ${TARGET.origin}: start it with php artisan serve.`);
        });
        request.pipe(upstream);
    })
    .listen(PORT, () => console.log(`HTTPS: https://localhost:${PORT} → ${TARGET.origin}`));

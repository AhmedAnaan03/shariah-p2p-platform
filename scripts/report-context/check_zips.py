#!/usr/bin/env python3
"""Fail if a report zip holds anything that must never leave this machine.

    python3 scripts/report-context/check_zips.py ~/Desktop/FYP-report/*.zip

Checks every entry's path, then the text of every text entry:
- forbidden files: any .env, CLAUDE.md, Kaggle files, raw datasets, database dumps with data,
  ~/db-backups, storage/ uploads, vendor/ or node_modules/, PDFs (credit reports or anything
  extracted from one), private keys;
- secret-shaped strings: APP_KEY=, DB_PASSWORD=, password=, tokens (GitHub, OpenAI-style,
  AWS, Laravel base64 keys, Kaggle keys, private key blocks);
- the real values of this machine's secrets (read from web/.env and ~/.kaggle/kaggle.json, never
  printed);
- local paths (/Users/...) and tunnel URLs.
The demo passwords in the UAT login sheet are allowed by name: they are public in the repository.
Exit code 1 if anything is found.
"""
from __future__ import annotations

import json
import re
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

FORBIDDEN_PATHS = [
    (r'(^|/)\.env($|\.)(?!example)', 'an .env file'),
    (r'(^|/)CLAUDE\.md$', 'CLAUDE.md'),
    (r'(?i)kaggle\.json|(^|/)\.kaggle/', 'a Kaggle file'),
    (r'(?i)\.(parquet|feather|pkl|joblib|sqlite|db)$', 'a dataset or binary model file'),
    (r'(?i)(^|/)(data|datasets?|raw)/.*\.(csv|zip|gz|xlsx?)$', 'a raw dataset'),
    (r'(?i)(accepted_2007|rejected_2007|SBAnational|loan\.csv$)', 'a raw dataset'),
    (r'(?i)db-backups|\.sql\.gz$|backup.*\.sql$', 'a database backup'),
    (r'(^|/)storage/(app|framework|logs)/', 'storage/ uploads or logs'),
    (r'(^|/)(vendor|node_modules|\.venv)/', 'vendor, node_modules or a virtualenv'),
    (r'(?i)\.pdf$', 'a PDF (credit reports and documents stay out)'),
    (r'(?i)\.(pem|key|p12|pfx|crt)$', 'a key or certificate'),
]

SECRET_TEXT = [
    (r'(?m)^\s*(APP_KEY|DB_PASSWORD|RISK_SERVICE_KEY|MAIL_PASSWORD|KAGGLE_KEY|AWS_SECRET_ACCESS_KEY|REDIS_PASSWORD)\s*=\s*\S+', 'an .env-style secret'),
    (r'APP_KEY=\S', 'APP_KEY='),
    (r'base64:[A-Za-z0-9+/]{40,}={0,2}', 'a Laravel base64 key'),
    (r'(?i)\bpassword\s*=\s*["\']?(?!\$|\{|\(|null|none|false|true|\'?\s*$)[^\s"\'<>,;)]{4,}', 'password='),
    (r'gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}', 'a GitHub token'),
    (r'\bsk-(ant-)?[A-Za-z0-9_-]{20,}', 'an API key'),
    (r'\bAKIA[0-9A-Z]{16}\b', 'an AWS key'),
    (r'"key"\s*:\s*"[0-9a-f]{32}"', 'a Kaggle key'),
    (r'-----BEGIN [A-Z ]*PRIVATE KEY-----', 'a private key'),
    (r'(?i)INSERT INTO `', 'a database dump with data'),
    (r'(?<![\w./-])(/Users/[a-z][\w.-]*/|/home/[a-z][\w.-]*/)|[A-Z]:\\Users\\', 'a local path'),
    (r'(?i)https?://[a-z0-9-]+\.(trycloudflare\.com|ngrok(-free)?\.(io|app))', 'a tunnel URL'),
]

# Public demo credentials (docs/uat/UAT-LOGINS.md and the README already publish them).
ALLOWED = ['Demo#2026', 'Uat#2026']

TEXT = ('.md', '.txt', '.csv', '.tsv', '.json', '.xml', '.sql', '.php', '.py', '.js', '.mjs', '.jsx', '.yml', '.yaml', '.mmd', '.html', '.svg')


def real_secrets() -> dict[str, str]:
    values = {}
    env = ROOT / 'web' / '.env'
    if env.exists():
        for line in env.read_text().splitlines():
            if '=' in line and not line.lstrip().startswith('#'):
                k, v = line.split('=', 1)
                v = v.strip().strip('"')
                if re.search(r'KEY|SECRET|PASSWORD|TOKEN', k) and len(v) >= 6:
                    values[k] = v
    kaggle = Path.home() / '.kaggle' / 'kaggle.json'
    if kaggle.exists():
        try:
            data = json.loads(kaggle.read_text())
            if data.get('key'):
                values['kaggle key'] = data['key']
            if data.get('username'):
                values['kaggle username'] = data['username']
        except ValueError:
            pass
    return values


def check(path: Path, secrets: dict[str, str]) -> list[str]:
    found = []
    with zipfile.ZipFile(path) as z:
        for info in z.infolist():
            name = info.filename
            for pattern, what in FORBIDDEN_PATHS:
                if re.search(pattern, name):
                    found.append(f'{name}: {what}')
            if not name.endswith(TEXT):
                continue
            text = z.read(info).decode('utf-8', 'replace')
            for word in ALLOWED:
                text = text.replace(word, '<demo password>')
            for pattern, what in SECRET_TEXT:
                for m in re.finditer(pattern, text):
                    line = text.count('\n', 0, m.start()) + 1
                    found.append(f'{name}:{line}: {what}: {m.group(0)[:12]}...')
            for label, value in secrets.items():
                if value in text:
                    found.append(f'{name}: contains the real value of {label}')
    return found


def main(argv: list[str]) -> int:
    if not argv:
        print(__doc__)
        return 2
    secrets = real_secrets()
    bad = 0
    for arg in argv:
        found = check(Path(arg), secrets)
        print(f'{Path(arg).name}: {"OK" if not found else f"{len(found)} problem(s)"}')
        for f in found:
            print('   ', f)
        bad += len(found)
    print(f'Checked {len(argv)} zip(s) against {len(FORBIDDEN_PATHS)} path rules, {len(SECRET_TEXT)} text rules '
          f'and {len(secrets)} real secret values.')
    return 1 if bad else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

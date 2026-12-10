#!/usr/bin/env python3
"""Build the final report's context pack and the two zips.

    python3 scripts/report-context/generate.py [--skip-tests] [--zips-only]

Writes docs/report/context/ (git-ignored), then ~/Desktop/FYP-report/FYP-report-context.zip and
FYP-report-screenshots.zip (split by section if one is over 25 MB), then runs check_zips.py on
every zip it wrote. Needs: gh (signed in), the dev database (shariah_p2p), the risk service on
127.0.0.1:5001 and risk-service/.venv. It never writes a secret: .env values are read only to
connect and to call the risk service, and paths under the home folder are shortened.
"""
from __future__ import annotations

import argparse
import csv
import json
import os
import re
import shutil
import subprocess
import sys
import urllib.request
import xml.etree.ElementTree as ET
import zipfile
from datetime import date
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
WEB = ROOT / 'web'
RISK = ROOT / 'risk-service'
HERE = Path(__file__).resolve().parent
OUT = ROOT / 'docs' / 'report' / 'context'
SHOTS = ROOT / 'docs' / 'report' / 'screenshots'
DEST = Path.home() / 'Desktop' / 'FYP-report'
REPO = 'AhmedAnaan03/shariah-p2p-platform'
DB = 'shariah_p2p'
LIMIT = 25 * 1024 * 1024
problems: list[str] = []


def env(name: str) -> str:
    for line in (WEB / '.env').read_text().splitlines():
        if line.startswith(name + '='):
            return line.split('=', 1)[1].strip().strip('"')
    return ''


def clean(text: str) -> str:
    """Repo and home paths out of anything written."""
    return text.replace(str(ROOT), '{repo}').replace(str(Path.home()), '~')


def write(rel: str, text: str) -> None:
    path = OUT / rel
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(clean(text))


def copy(src: Path, rel: str) -> None:
    if not src.exists():
        problems.append(f'missing: {src.relative_to(ROOT)}')
        return
    dest = OUT / rel
    dest.parent.mkdir(parents=True, exist_ok=True)
    if src.is_dir():
        shutil.copytree(src, dest, dirs_exist_ok=True, ignore=shutil.ignore_patterns('__pycache__', '.DS_Store'))
    elif src.suffix in ('.md', '.csv', '.json', '.txt', '.php', '.py', '.jsx', '.js', '.yml', '.xml'):
        dest.write_text(clean(src.read_text()))
    else:
        shutil.copy2(src, dest)


def run(cmd, cwd=ROOT, check=True, env_extra=None, timeout=1800) -> str:
    e = {**os.environ, **(env_extra or {})}
    p = subprocess.run(cmd, cwd=cwd, capture_output=True, text=True, env=e, timeout=timeout, shell=isinstance(cmd, str))
    if check and p.returncode != 0:
        problems.append(f'command failed ({p.returncode}): {cmd if isinstance(cmd, str) else " ".join(cmd)}: {p.stderr.strip()[:300]}')
    return p.stdout


def gh_json(*args) -> list | dict:
    out = run(['gh', *args])
    return json.loads(out) if out.strip() else []


# ---------------------------------------------------------------- sprints

def sprints() -> None:
    fields = 'number,title,state,stateReason,labels,milestone,createdAt,closedAt,url,body'
    issues = gh_json('issue', 'list', '--repo', REPO, '--state', 'all', '--limit', '500', '--json', fields)
    prs = gh_json('pr', 'list', '--repo', REPO, '--state', 'all', '--limit', '500', '--json',
                  'number,title,state,createdAt,mergedAt,headRefName,url,additions,deletions,changedFiles,body')
    milestones = gh_json('api', f'repos/{REPO}/milestones?state=all&per_page=100')
    write('sprints/issues.json', json.dumps(issues, indent=2))
    write('sprints/pull-requests.json', json.dumps(prs, indent=2))
    write('sprints/milestones.json', json.dumps(milestones, indent=2))

    board = run(['gh', 'project', 'item-list', '1', '--owner', REPO.split('/')[0], '--limit', '500', '--format', 'json'], check=False)
    if board.strip():
        write('sprints/project-board.json', board)
        items = json.loads(board).get('items', [])
        keys = ['title', 'status', 'milestone', 'points', 'priority', 'epic', 'labels']
        lines = ['| ' + ' | '.join(k.title() for k in keys) + ' |', '|' + '---|' * len(keys)]
        for it in items:
            row = []
            for k in keys:
                v = it.get(k, '')
                if isinstance(v, dict):
                    v = v.get('title', '')
                if isinstance(v, list):
                    v = ', '.join(map(str, v))
                row.append(str(v).replace('|', '/'))
            lines.append('| ' + ' | '.join(row) + ' |')
        write('sprints/project-board.md', f'# Project board "FYP Product Backlog" ({len(items)} items)\n\n' + '\n'.join(lines) + '\n')
    else:
        problems.append('project board not read (gh project needs the read:project scope)')

    log = run(['git', 'log', 'main', '--stat', '--date=short', '--format=commit %h%nDate: %ad%nAuthor: %an%n%n    %s%n%n%b'])
    write('sprints/git-log-stat-main.txt', log)

    # Sprint table from the milestones, the issues in each and the PRs that closed them.
    by_ms: dict[str, list] = {}
    for i in issues:
        by_ms.setdefault((i.get('milestone') or {}).get('title') or 'No sprint', []).append(i)
    closes = {}
    for p in prs:
        for n in re.findall(r'(?i)closes\s+#(\d+)', p.get('body') or ''):
            closes.setdefault(int(n), []).append(p)
    lines = ['# Sprints', '',
             'Built from the GitHub milestones (one per sprint) and the issues in each. "Done" is an issue',
             'closed as completed; "not planned" was closed without being built; "open" was carried over.', '',
             '| Sprint | Due | Done | Not planned | Open (carried over) |', '|---|---|---|---|---|']
    for m in sorted(milestones, key=lambda m: m['number']):
        its = by_ms.get(m['title'], [])
        done = [i for i in its if i['state'] == 'CLOSED' and i.get('stateReason') != 'NOT_PLANNED']
        np_ = [i for i in its if i.get('stateReason') == 'NOT_PLANNED']
        op = [i for i in its if i['state'] == 'OPEN']
        lines.append(f"| {m['title']} | {(m.get('due_on') or '')[:10]} | {len(done)} | {len(np_)} | {len(op)} |")
    lines += ['', 'Retrospective notes, supervisor feedback and log sheets are not kept in the repository; add them by hand.', '']
    for m in sorted(milestones, key=lambda m: m['number']) + [{'title': 'No sprint', 'number': 99}]:
        its = by_ms.get(m['title'], [])
        if not its:
            continue
        lines += [f"## {m['title']}", '', '| Issue | Title | State | Closed | Pull requests |', '|---|---|---|---|---|']
        for i in sorted(its, key=lambda i: i['number']):
            state = 'not planned' if i.get('stateReason') == 'NOT_PLANNED' else i['state'].lower()
            pr = ', '.join(f"#{p['number']}" for p in closes.get(i['number'], []))
            lines.append(f"| #{i['number']} | {i['title'].replace('|', '/')} | {state} | {(i.get('closedAt') or '')[:10]} | {pr} |")
        lines.append('')
    lines += ['## Pull requests', '', '| PR | Title | State | Merged | Files | +/- |', '|---|---|---|---|---|---|']
    for p in sorted(prs, key=lambda p: p['number']):
        lines.append(f"| #{p['number']} | {p['title'].replace('|', '/')} | {p['state'].lower()} | {(p.get('mergedAt') or '')[:10]} | {p['changedFiles']} | +{p['additions']}/-{p['deletions']} |")
    write('sprints/SUMMARY.md', '\n'.join(lines) + '\n')


# ---------------------------------------------------------------- notes, decisions

def notes() -> None:
    for f in sorted((ROOT / 'docs' / 'report-notes').glob('*')):
        if f.is_file() and f.suffix in ('.md', '.png'):
            copy(f, f'report-notes/{f.name}')
    copy(ROOT / 'docs' / 'report-notes' / 'evidence', 'report-notes/evidence')
    copy(ROOT / 'docs' / 'decisions.md', 'decisions/decisions.md')
    copy(ROOT / 'docs' / 'BACKLOG.md', 'decisions/BACKLOG-original-snapshot.md')
    copy(ROOT / 'docs' / 'DEFINITION_OF_DONE.md', 'decisions/DEFINITION_OF_DONE.md')


# ---------------------------------------------------------------- architecture

def first_doc_line(path: Path) -> str:
    text = path.read_text()
    m = re.search(r'/\*\*(.*?)\*/\s*(?:#\[[^\]]*\]\s*)*(?:final\s+|abstract\s+|readonly\s+)*(?:class|trait|interface|enum)\s', text, re.S)
    if m:
        for line in m.group(1).splitlines():
            line = line.strip().lstrip('*').strip()
            if line and not line.startswith('@'):
                return line
    return ''


def inventory() -> str:
    groups = [('Models', 'app/Models'), ('Controllers', 'app/Http/Controllers'), ('Form requests', 'app/Http/Requests'),
              ('Middleware', 'app/Http/Middleware'), ('Policies', 'app/Policies'), ('Services', 'app/Services'),
              ('Support classes', 'app/Support'), ('Jobs', 'app/Jobs'), ('Console commands', 'app/Console/Commands'),
              ('Notifications', 'app/Notifications'), ('Exceptions', 'app/Exceptions')]
    out = ['# Laravel classes, one line each', '',
           'The line is the first sentence of the class\'s doc comment; "—" where the class has none.', '']
    for title, rel in groups:
        base = WEB / rel
        files = sorted(base.rglob('*.php')) if base.exists() else []
        if not files:
            continue
        out += [f'## {title} ({len(files)})', '', '| Class | What it does |', '|---|---|']
        for f in files:
            out.append(f'| `{f.relative_to(WEB / "app")}` | {first_doc_line(f).replace("|", "/") or "—"} |')
        out.append('')
    return '\n'.join(out)


def architecture() -> None:
    routes = run(['php', 'artisan', 'route:list', '--json'], cwd=WEB)
    write('architecture/routes.json', routes)
    write('architecture/routes.txt', run(['php', 'artisan', 'route:list', '--except-vendor'], cwd=WEB, env_extra={'COLUMNS': '200'}))
    copy(ROOT / 'docs' / 'erd.md', 'architecture/erd.md')
    copy(ROOT / 'docs' / 'api.md', 'architecture/risk-service-api.md')
    render_erd()

    pwd = env('DB_PASSWORD')
    user = env('DB_USERNAME') or 'root'
    if run(['mysql', f'-u{user}', '-N', '-e', 'select database()', DB], env_extra={'MYSQL_PWD': pwd}).strip() != DB:
        problems.append('schema dump skipped: could not open the dev database')
    else:
        schema = run(['mysqldump', f'-u{user}', '--no-data', '--skip-comments', '--no-tablespaces', '--routines', DB], env_extra={'MYSQL_PWD': pwd})
        schema = re.sub(r' AUTO_INCREMENT=\d+', '', schema)
        write('architecture/schema.sql', schema)
        cols = run(['mysql', f'-u{user}', '-B', '-e',
                    "select table_name, column_name, column_type, column_key, is_nullable, column_default, column_comment "
                    "from information_schema.columns where table_schema = database() order by table_name, ordinal_position", DB],
                   env_extra={'MYSQL_PWD': pwd})
        write('architecture/schema-columns.tsv', cols)
        rules = run(['mysql', f'-u{user}', '-B', '-e',
                     'select version, prohibited_sectors, allowed_contracts, reason, created_at from shariah_rule_versions order by version', DB],
                    env_extra={'MYSQL_PWD': pwd})
        write('architecture/shariah-rule-versions.tsv', rules)
    write('architecture/migrations.txt', '\n'.join(sorted(p.name for p in (WEB / 'database' / 'migrations').glob('*.php'))) + '\n')
    write('architecture/classes.md', inventory())
    write('architecture/shariah-rules.md', shariah_rules())
    write('architecture/frontend.md', frontend())
    flask_examples()
    write('architecture/stack.md', stack())


def render_erd() -> None:
    text = (ROOT / 'docs' / 'erd.md').read_text()
    m = re.search(r'```mermaid\n(.*?)```', text, re.S)
    if not m:
        problems.append('ERD: no mermaid block in docs/erd.md')
        return
    (OUT / 'architecture').mkdir(parents=True, exist_ok=True)
    (OUT / 'architecture' / 'erd.mmd').write_text(m.group(1))
    # render_mermaid.mjs also writes erd.svg beside the PNG.
    script = HERE / 'render_mermaid.mjs'
    if not os.environ.get('MERMAID_JS'):
        problems.append('ERD not rendered: set MERMAID_JS (see render_mermaid.mjs)')
        return
    p = subprocess.run(['node', str(script), str(OUT / 'architecture' / 'erd.mmd'), str(OUT / 'architecture' / 'erd.png')],
                       cwd=WEB, capture_output=True, text=True)
    if p.returncode != 0:
        problems.append(f'ERD not rendered: {p.stderr.strip()[:300]}')


def shariah_rules() -> str:
    """The rules as code: the violation codes and messages in ShariahCompliance."""
    src = (WEB / 'app' / 'Services' / 'ShariahCompliance.php').read_text()
    consts = re.findall(r"const\s+([A-Z_]+)\s*=\s*'([^']+)'", src)
    out = ['# Shariah rules as implemented', '',
           'Rule-based checks in `web/app/Services/ShariahCompliance.php`, with the configurable part (prohibited',
           'sectors and allowed contracts) versioned in `shariah_rule_versions` (see shariah-rule-versions.tsv).',
           'This is not a formal Shariah certification.', '',
           '| Constant | Value |', '|---|---|']
    out += [f'| `{k}` | `{v}` |' for k, v in consts]
    out += ['', '## Source', '', '```php', src, '```', '']
    rules_src = WEB / 'app' / 'Services' / 'ShariahRules.php'
    if rules_src.exists():
        out += ['## ShariahRules.php', '', '```php', rules_src.read_text(), '```', '']
    return '\n'.join(out)


def frontend() -> str:
    pages = sorted((WEB / 'resources' / 'js' / 'pages').rglob('*.jsx'))
    comps = sorted((WEB / 'resources' / 'js' / 'components').glob('*.jsx'))
    out = ['# Front end (React through Inertia)', '', f'## Pages ({len(pages)})', '']
    out += [f'- `{p.relative_to(WEB / "resources" / "js" / "pages")}`' for p in pages]
    out += ['', f'## Shared components ({len(comps)})', '']
    out += [f'- `{c.name}`' for c in comps]
    return '\n'.join(out) + '\n'


def flask_examples() -> None:
    """Real request and response bodies: the stored features of one scored request of each family."""
    key = env('RISK_SERVICE_KEY')
    url = env('RISK_SERVICE_URL') or 'http://127.0.0.1:5001'
    pwd, user = env('DB_PASSWORD'), env('DB_USERNAME') or 'root'
    lines = ['# Laravel to Flask: real request and response bodies', '',
             'Captured by the context generator from the running risk service, using the stored features of',
             'scored demo requests. The `X-Risk-Service-Key` header is sent but not shown.', '']
    try:
        health = json.load(urllib.request.urlopen(f'{url}/health', timeout=5))
        lines += ['## GET /health', '', '```json', json.dumps(health, indent=2), '```', '']
    except Exception as e:  # noqa: BLE001
        problems.append(f'risk service /health: {e}')
    for family, path in (('individual', '/score'), ('sme', '/score/sme')):
        row = run(['mysql', f'-u{user}', '-N', '-B', '-e',
                   f"select input_features from risk_scores where status='scored' and model_family='{family}' order by id limit 1", DB],
                  env_extra={'MYSQL_PWD': pwd}).strip()
        if not row:
            problems.append(f'no scored {family} request for the Flask example')
            continue
        body = {'features': json.loads(row)}
        req = urllib.request.Request(f'{url}{path}', data=json.dumps(body).encode(), method='POST',
                                     headers={'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Risk-Service-Key': key})
        try:
            resp = json.load(urllib.request.urlopen(req, timeout=15))
        except Exception as e:  # noqa: BLE001
            problems.append(f'risk service {path}: {e}')
            continue
        lines += [f'## POST {path} ({family} model)', '', 'Request:', '', '```json', json.dumps(body, indent=2), '```', '',
                  'Response (200):', '', '```json', json.dumps(resp, indent=2), '```', '']
    bad = dict(body) if 'body' in locals() else {'features': {}}
    req = urllib.request.Request(f'{url}/score', data=json.dumps({'features': {'loan_amnt': 'lots'}}).encode(), method='POST',
                                 headers={'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Risk-Service-Key': key})
    try:
        urllib.request.urlopen(req, timeout=15)
    except urllib.error.HTTPError as e:
        lines += [f'## POST /score with invalid features ({e.code})', '', '```json', json.dumps({'features': {'loan_amnt': 'lots'}}, indent=2),
                  '```', '', '```json', json.dumps(json.loads(e.read() or b'{}'), indent=2), '```', '']
    except Exception as e:  # noqa: BLE001
        problems.append(f'risk service invalid example: {e}')
    lines += ['## When the service is down', '',
              'Laravel writes a `pending` risk score with the submission, and the queued `ScoreCampaign` job calls',
              'Flask after the commit. If Flask cannot be reached it retries with back-off (`RiskScorer::backoffFor`) and',
              'the request waits in "Scoring pending"; an administrator cannot approve it until a score exists. See',
              'code-excerpts/ (RiskServiceClient.php, RiskScorer.php, ScoreCampaign.php).', '']
    write('architecture/laravel-flask-examples.md', '\n'.join(lines))
    _ = bad


def stack() -> str:
    composer = json.loads((WEB / 'composer.lock').read_text())
    locked = {p['name']: p['version'] for p in composer['packages'] + composer.get('packages-dev', [])}
    direct = json.loads((WEB / 'composer.json').read_text())
    npm_lock = json.loads((WEB / 'package-lock.json').read_text())['packages']
    pkg = json.loads((WEB / 'package.json').read_text())
    py = run([str(RISK / '.venv' / 'bin' / 'python'), '-m', 'pip', 'freeze'], check=False)
    want_py = {l.split('==')[0].lower() for f in ('requirements.txt', 'requirements-dev.txt', 'requirements-train.txt')
               if (RISK / f).exists() for l in (RISK / f).read_text().splitlines() if '==' in l}
    out = ['# Final stack, exact versions', '', f'Read on {date.today().isoformat()} from the lock files and the tools installed.', '',
           '## Runtimes', '', '| Tool | Version |', '|---|---|']
    for name, cmd in (('PHP', ['php', '-r', 'echo PHP_VERSION;']), ('Laravel', ['php', 'artisan', '--version']),
                      ('Composer', ['composer', '--version']), ('Node.js', ['node', '--version']), ('npm', ['npm', '--version']),
                      ('MySQL', ['mysql', '--version']), ('Python (risk service)', [str(RISK / '.venv' / 'bin' / 'python'), '--version'])):
        v = run(cmd, cwd=WEB, check=False).strip().splitlines()
        out.append(f'| {name} | {v[0] if v else "?"} |')
    for title, names in (('PHP packages (composer.json)', {**direct.get('require', {}), **direct.get('require-dev', {})}),):
        out += ['', f'## {title}', '', '| Package | Constraint | Installed |', '|---|---|---|']
        out += [f'| {n} | {c} | {locked.get(n, "—")} |' for n, c in names.items() if '/' in n]
    out += ['', '## JavaScript packages (package.json)', '', '| Package | Constraint | Installed |', '|---|---|---|']
    for n, c in {**pkg.get('dependencies', {}), **pkg.get('devDependencies', {})}.items():
        out.append(f'| {n} | {c} | {npm_lock.get("node_modules/" + n, {}).get("version", "—")} |')
    out += ['', '## Python packages (risk-service requirements files)', '', '| Package | Installed |', '|---|---|']
    for line in py.splitlines():
        if '==' in line and line.split('==')[0].lower() in want_py:
            out.append(f'| {line.split("==")[0]} | {line.split("==")[1]} |')
    out += ['', '## Changes from the proposal', '',
            'Every change of stack has a row in decisions/decisions.md with its reason and the alternatives. The',
            'fixed decisions (Laravel + React + Tailwind + MySQL 8, a Flask risk service with pandas, scikit-learn,',
            'XGBoost, imbalanced-learn and SHAP, a simulated wallet) were kept.', '']
    return '\n'.join(out)


# ---------------------------------------------------------------- ml

def ml() -> None:
    copy(RISK / 'models' / 'v1.0.0' / 'metadata.json', 'ml/individual-model/metadata.json')
    copy(RISK / 'models' / 'v1.0.0' / 'training_ranges.json', 'ml/individual-model/training_ranges.json')
    copy(RISK / 'models' / 'sme' / 'v1.0.0' / 'metadata.json', 'ml/sme-model/metadata.json')
    copy(RISK / 'models' / 'sme' / 'v1.0.0' / 'training_ranges.json', 'ml/sme-model/training_ranges.json')
    for f in sorted((RISK / 'reports').iterdir()):
        if f.is_file() and f.suffix in ('.md', '.csv'):
            copy(f, f'ml/individual-reports/{f.name}')
    copy(RISK / 'reports' / 'figures', 'ml/individual-reports/figures')
    for f in sorted((RISK / 'reports' / 'sme').iterdir()):
        if f.is_file() and f.suffix in ('.md', '.csv'):
            copy(f, f'ml/sme-reports/{f.name}')
    if (RISK / 'reports' / 'sme' / 'figures').exists():
        copy(RISK / 'reports' / 'sme' / 'figures', 'ml/sme-reports/figures')
    for f in ('DATA.md', 'DATA-SBA.md', 'README.md'):
        copy(RISK / f, f'ml/{f}')
    copy(ROOT / 'docs' / 'model-transfer.md', 'ml/model-transfer.md')
    copy(ROOT / 'docs' / 'report-notes' / 'evidence' / 'PB-67-model-comparison.csv', 'ml/PB-67-model-comparison.csv')


# ---------------------------------------------------------------- testing

def junit_counts(path: Path) -> tuple[dict, dict]:
    root = ET.parse(path).getroot()
    totals = {'tests': 0, 'failures': 0, 'errors': 0, 'skipped': 0}
    per_file: dict[str, dict] = {}
    for case in root.iter('testcase'):
        f = case.get('file') or case.get('classname') or '?'
        f = clean(f).replace('{repo}/', '')
        d = per_file.setdefault(f, {'tests': 0, 'failures': 0, 'errors': 0, 'skipped': 0})
        d['tests'] += 1
        totals['tests'] += 1
        for tag in ('failure', 'error', 'skipped'):
            if case.find(tag) is not None:
                key = {'failure': 'failures', 'error': 'errors', 'skipped': 'skipped'}[tag]
                d[key] += 1
                totals[key] += 1
    return totals, per_file


def testing(skip: bool) -> None:
    t = OUT / 'testing'
    t.mkdir(parents=True, exist_ok=True)
    suites = [
        ('php', 'PHPUnit (Laravel)', WEB, f'PAO_DISABLE=1 php artisan test --log-junit {t}/junit-php.xml', 'junit-php.xml'),
        ('js', 'Vitest (React)', WEB, f'npx vitest run --reporter=default --reporter=junit --outputFile.junit={t}/junit-js.xml', 'junit-js.xml'),
        ('py', 'pytest (risk service)', RISK, f'.venv/bin/python -m pytest --junitxml={t}/junit-py.xml -q', 'junit-py.xml'),
    ]
    summary = ['# Test results', '', f'All three suites run on {date.today().isoformat()} by the context generator; JUnit XML beside this file.',
               'Warnings fail every suite (phpunit.xml, pytest.ini, Vitest test-setup.js), as in CI.', '',
               '| Suite | Exit code | Tests | Failures | Errors | Skipped |', '|---|---|---|---|---|---|']
    detail = []
    for key, name, cwd, cmd, xml in suites:
        if not skip:
            p = subprocess.run(cmd, cwd=cwd, shell=True, capture_output=True, text=True, timeout=3600)
            (t / f'output-{key}.txt').write_text(clean(p.stdout[-20000:] + '\n' + p.stderr[-5000:]))
            code = p.returncode
            (t / f'output-{key}.txt').write_text(clean(f'exit code {code}\n\n' + p.stdout[-20000:] + '\n' + p.stderr[-5000:]))
            if code != 0:
                problems.append(f'{name} exited {code}')
        else:
            code = '(not run: --skip-tests)'
        if not (t / xml).exists():
            summary.append(f'| {name} | {code} | — | — | — | — |')
            continue
        (t / xml).write_text(clean((t / xml).read_text()))
        try:
            tot, per = junit_counts(t / xml)
        except ET.ParseError as e:
            problems.append(f'{xml} unreadable: {e}')
            summary.append(f'| {name} | {code} | ? | ? | ? | ? |')
            continue
        summary.append(f"| {name} | {code} | {tot['tests']} | {tot['failures']} | {tot['errors']} | {tot['skipped']} |")
        detail += [f'## {name}: tests per file', '', '| File | Tests | Failed |', '|---|---|---|']
        detail += [f"| `{f}` | {d['tests']} | {d['failures'] + d['errors']} |" for f, d in sorted(per.items())]
        detail.append('')
    write('testing/RESULTS.md', '\n'.join(summary + [''] + detail))

    # Test lists for the security sections.
    def listing(pattern: str) -> list[str]:
        out = []
        for f in sorted((WEB / 'tests').rglob('*Test.php')):
            src = f.read_text()
            if not re.search(pattern, src):
                continue
            names = re.findall(r'public function (test_?\w+)\(', src)
            hits = [n for n in names if re.search(pattern, n)] or names
            out.append(f'- `{f.relative_to(WEB)}` ({len(names)} tests): ' + ', '.join(f'`{n}`' for n in hits[:12]) + (' ...' if len(hits) > 12 else ''))
        return out
    write('testing/csrf-tests.md', '# CSRF tests\n\nTest files that exercise CSRF protection (a 419 or the CSRF middleware).\n\n'
          + '\n'.join(listing(r'(?i)csrf|419')) + '\n')
    write('testing/access-control-tests.md', '# Access-control tests\n\n'
          'Test files that assert a 403, or a 404 for another user\'s record: role, capability and ownership checks.\n\n'
          + '\n'.join(listing(r'assertForbidden|assertStatus\(403\)|assertNotFound\(\)|forbidden|cannot|denied')) + '\n')

    for n in ('PB-44', 'PB-45', 'PB-17', 'PB-26', 'PB-40'):
        for f in (ROOT / 'docs' / 'report-notes').glob(f'{n}*.md'):
            copy(f, f'testing/from-report-notes/{f.name}')
    for f in ('UAT-GUIDE.md', 'UAT-LOGINS.md'):
        copy(ROOT / 'docs' / 'uat' / f, f'testing/uat/{f}')
    write('testing/uat/README.md', '# UAT material\n\nThe tester packs are the parts of UAT-GUIDE.md (Part 1 a new customer, Part 2 investing,\n'
          'Part 3 borrowing as a person, and the parts after it), each with its tasks. UAT-LOGINS.md is the login\n'
          'sheet; the accounts are demo accounts on generated data. The sample documents testers upload\n'
          '(docs/uat/sample-documents/) are not included: they are generated PDFs, regenerated by\n'
          '`php artisan demo:make-credit-report --uat`. UAT results (forms, scores, comments) are not in the\n'
          'repository yet.\n')
    runs = gh_json('run', 'list', '--repo', REPO, '--limit', '20', '--json', 'databaseId,displayTitle,headBranch,event,status,conclusion,createdAt,updatedAt,url')
    write('testing/ci-last-20-runs.json', json.dumps(runs, indent=2))
    lines = ['# Last 20 CI runs (GitHub Actions)', '', '| Run | Title | Branch | Event | Conclusion | Started |', '|---|---|---|---|---|---|']
    lines += [f"| {r['databaseId']} | {r['displayTitle'][:70].replace('|', '/')} | {r['headBranch']} | {r['event']} | {r['conclusion'] or r['status']} | {r['createdAt'][:16].replace('T', ' ')} |" for r in runs]
    write('testing/ci-last-20-runs.md', '\n'.join(lines) + '\n')
    copy(ROOT / '.github' / 'workflows' / 'ci.yml', 'testing/ci.yml')
    # Accessibility: the full four-theme run (PB-56, scripts/report-context/axe-full/, made with
    # screenshots.mjs --axe-only --all --axe-json on its own seeded database and server), then the
    # results recorded item by item during development.
    for f in sorted((HERE / 'axe-full').iterdir()):
        copy(f, f'testing/axe-full/{f.name}')
    axe = [f for f in sorted((ROOT / 'docs' / 'report-notes').glob('*.md')) if re.search(r'(?i)\baxe\b', f.read_text())]
    lines = ['# Accessibility (axe-core) results', '',
             '**The full run (PB-56)** is in `axe-full/`: every page in all four themes, axe at 1440 and 390 px and the',
             'layout checks also at 820 px, with the built assets and the CSP on: 880 axe runs, no violations and no',
             'layout failures (`axe-full/SUMMARY.md`).', '',
             '**During development**, each item that changed pages or styling ran axe-core (WCAG 2.2 A/AA) on the pages it touched, in the',
             'light conventional theme (`npm run check:a11y -- <pages>`). The lines below are every mention in the',
             'report notes; the full notes are in report-notes/. `npm run check:contrast` checks every colour pair',
             'of the four themes in CI.', '']
    for f in axe:
        hits = [l.strip() for l in f.read_text().splitlines() if re.search(r'(?i)\baxe\b', l)]
        lines += [f'## {f.stem}', ''] + [f'- {h}' for h in hits[:8]] + ['']
    write('testing/accessibility.md', '\n'.join(lines))


# ---------------------------------------------------------------- incidents, code excerpts

EXCERPTS = [
    # (source, why, suggested lines or function)
    ('web/app/Http/Middleware/EnsureAccountType.php', 'Role-based access: account type gate on each portal (FR1, NFR1)', 'handle(), lines 25-42'),
    ('web/app/Http/Middleware/EnsureCapability.php', 'Capability gate: invest or borrow side of an Individual account', 'handle(), lines 24-35'),
    ('web/app/Policies/CampaignPolicy.php', 'Who may create, view and browse a campaign', 'create(), lines 47-70'),
    ('web/app/Policies/KycDocumentPolicy.php', 'Only the owner or an administrator sees a KYC document', 'whole file'),
    ('web/routes/web.php', 'How the middleware is applied to the route groups', 'the portal groups'),
    ('web/app/Http/Requests/Campaign/StoreCampaignRequest.php', 'Financing request server-side validation (FR10), incl. no rate in Shariah mode', 'rules(), lines 75-100'),
    ('web/app/Http/Controllers/Borrower/CampaignController.php', 'The controller that takes the validated request', 'store()'),
    ('web/app/Services/ShariahCompliance.php', 'Shariah rules at creation, pledge and repayment (FR8)', 'creationViolations(), lines 76-100; assertNoFixedPayments(), lines 156-170'),
    ('web/app/Services/ShariahRules.php', 'Versioned prohibited sectors and allowed contracts', 'whole file'),
    ('web/app/Services/PledgeService.php', 'Pledging: one transaction, row lock, all-or-nothing target (FR6)', 'pledgeLocked(), lines 66-95'),
    ('web/app/Services/WalletLedger.php', 'The double-entry wallet ledger the pledge and repayment write to', 'run() and post()'),
    ('web/app/Services/RepaymentService.php', 'Repayment and pro-rata distribution to investors (FR11)', 'payNext(), lines 60-95; distribution near line 279'),
    ('web/app/Support/InstalmentSplit.php', 'Largest-remainder split so shares add up to the cent', 'shares(), lines 25-45'),
    ('web/app/Services/RiskServiceClient.php', 'Laravel scoring client: key, timeout, errors (FR4)', 'score(), lines 38-70'),
    ('web/app/Services/RiskScorer.php', 'Pending score, queued job, retries with back-off when Flask is down', 'attempt(), lines 106-150'),
    ('web/app/Jobs/ScoreCampaign.php', 'The queued job that calls the scorer after the commit', 'whole file'),
    ('risk-service/app/score.py', 'Flask /score and /score/sme: validation, grade, SHAP factors (FR4, FR5)', 'score(), lines 67-100'),
    ('risk-service/app/validation.py', 'Feature validation for /score', 'whole file'),
    ('risk-service/ml/train.py', 'Training pipeline: stratified CV, imbalance handling inside folds', 'cross_validate(), lines 116-155; stage_imbalance(), lines 177-220'),
    ('risk-service/ml/pipelines.py', 'Preprocessing and estimator pipelines (imbalance handling inside the pipeline)', 'estimator(), line 166'),
    ('risk-service/ml/evaluate.py', 'Grade banding and holdout evaluation', 'grade bands'),
    ('risk-service/credit_report/parse.py', 'Credit report PDF parser (layout-based)', 'parse(), lines 293-335'),
    ('web/app/Services/CreditReportChecker.php', 'The automatic credit report checks (name, ID, freshness, findings, commitments)', 'run(), lines 63-81; commitments(), lines 209-228'),
    ('web/app/Support/Search/UserSearch.php', 'Command-palette search scoped to the signed-in user', 'records(), lines 57-82; byReference(), lines 111-126'),
    ('web/app/Support/Search/AdminSearch.php', 'Administrator search across the platform', 'whole file'),
    ('web/app/Support/DestructiveCommandGuard.php', 'The guard added after the database wipes (incidents/01)', 'whole file'),
]


def excerpts() -> None:
    lines = ['# Code excerpts', '',
             'Whole files, so an excerpt can be cut with its context. Each row suggests the best 20-25 lines for the',
             "report's 4.6.2 Sample Codes (line numbers as of the commit the zip was built from).", '',
             '| File | What it shows | Suggested excerpt |', '|---|---|---|']
    for src, why, where in EXCERPTS:
        path = ROOT / src
        if not path.exists():
            problems.append(f'excerpt missing: {src}')
            continue
        copy(path, f'code-excerpts/{src}')
        lines.append(f'| `{src}` ({len(path.read_text().splitlines())} lines) | {why} | {where} |')
    lines += ['', 'Suggested set for the eight figures in the plan: EnsureCapability or CampaignPolicy, StoreCampaignRequest,',
              'ShariahCompliance, PledgeService, RepaymentService with InstalmentSplit, RiskServiceClient with RiskScorer,',
              'score.py, train.py. Check the line numbers against the file before pasting.', '']
    write('code-excerpts/README.md', '\n'.join(lines))


def incidents() -> None:
    for f in sorted((HERE / 'incidents').glob('*.md')):
        copy(f, f'incidents/{f.name}')


# ---------------------------------------------------------------- index

def index() -> None:
    tmpl = (HERE / 'INDEX.md').read_text()
    shots = list(csv.DictReader((SHOTS / 'MANIFEST.csv').open())) if (SHOTS / 'MANIFEST.csv').exists() else []
    per = {}
    for r in shots:
        per[r['section']] = per.get(r['section'], 0) + 1
    shot_table = '\n'.join(f'| {s} | {n} |' for s, n in sorted(per.items()))
    files = sorted(p for p in OUT.rglob('*') if p.is_file())
    tree = {}
    for p in files:
        top = p.relative_to(OUT).parts[0]
        tree[top] = tree.get(top, 0) + 1
    text = (tmpl.replace('{{DATE}}', date.today().isoformat())
            .replace('{{COMMIT}}', run(['git', 'rev-parse', '--short', 'HEAD']).strip())
            .replace('{{SHOTS}}', shot_table or '| (none) | 0 |')
            .replace('{{FILES}}', '\n'.join(f'| `{k}/` | {v} |' for k, v in sorted(tree.items())))
            .replace('{{PROBLEMS}}', '\n'.join(f'- {p}' for p in problems) or '- None.'))
    write('00-INDEX.md', text)


# ---------------------------------------------------------------- zips

def zip_dir(src: Path, dest: Path, prefix: str, only=None) -> Path:
    with zipfile.ZipFile(dest, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for p in sorted(src.rglob('*')):
            if p.is_file() and p.name != '.DS_Store' and (only is None or only(p)):
                z.write(p, f'{prefix}/{p.relative_to(src)}')
    return dest


def zips() -> list[Path]:
    DEST.mkdir(parents=True, exist_ok=True)
    for old in DEST.glob('FYP-report-*.zip'):
        old.unlink()
    made = [zip_dir(OUT, DEST / 'FYP-report-context.zip', 'FYP-report-context')]
    shots = zip_dir(SHOTS, DEST / 'FYP-report-screenshots.zip', 'FYP-report-screenshots')
    if shots.stat().st_size <= LIMIT:
        made.append(shots)
    else:
        shots.unlink()
        # One zip per section; a section still over the limit is split into parts of whole files.
        for s in sorted(d.name for d in SHOTS.iterdir() if d.is_dir()):
            files = sorted((SHOTS / s).glob('*.png'))
            parts, size = [[]], 0
            for f in files:
                n = f.stat().st_size
                if parts[-1] and size + n > LIMIT * 0.97:
                    parts.append([])
                    size = 0
                parts[-1].append(f)
                size += n
            for i, chunk in enumerate(parts, 1):
                keep = {f.resolve() for f in chunk}
                name = f'FYP-report-screenshots-{s}' + (f'-part{i}' if len(parts) > 1 else '') + '.zip'
                z = zip_dir(SHOTS, DEST / name, 'FYP-report-screenshots',
                            only=lambda p, keep=keep: p.name == 'MANIFEST.csv' or p.resolve() in keep)
                if z.stat().st_size > LIMIT:
                    problems.append(f'{z.name} is still over 25 MB')
                made.append(z)
    if made[0].stat().st_size > LIMIT:
        problems.append('the context zip is over 25 MB')
    return made


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--skip-tests', action='store_true', help='keep the JUnit files already in docs/report/context/testing')
    ap.add_argument('--zips-only', action='store_true')
    a = ap.parse_args()
    if not a.zips_only:
        keep = {}
        if a.skip_tests and (OUT / 'testing').exists():
            keep = {p.name: p.read_bytes() for p in (OUT / 'testing').glob('*') if p.is_file() and (p.name.startswith(('junit-', 'output-', 'a11y')))}
        shutil.rmtree(OUT, ignore_errors=True)
        OUT.mkdir(parents=True)
        for n, b in keep.items():
            (OUT / 'testing').mkdir(exist_ok=True)
            (OUT / 'testing' / n).write_bytes(b)
        for step in (sprints, notes, architecture, ml, incidents, excerpts, lambda: testing(a.skip_tests)):
            try:
                step()
            except Exception as e:  # noqa: BLE001
                problems.append(f'{getattr(step, "__name__", "step")}: {type(e).__name__}: {e}')
        index()
    made = zips()
    for z in made:
        print(f'{z}  {z.stat().st_size / 1024 / 1024:.1f} MB')
    check = subprocess.run([sys.executable, str(HERE / 'check_zips.py'), *map(str, made)])
    for p in problems:
        print('problem:', p)
    return check.returncode or (1 if any('exited' in p or 'over 25 MB' in p for p in problems) else 0)


if __name__ == '__main__':
    sys.exit(main())

"""PB-69: the answers POST /credit-report/parse gives for generated SAMPLE reports, saved as
JSON for the web app's tests (web/tests/fixtures/credit-reports/). Laravel's CI has no Python,
so its tests fake the risk service with these; tests/test_credit_report_fixtures.py fails if
they no longer match what the parser returns, so the fakes can't drift from the real thing.

    python -m credit_report.fixtures        rewrite the files

Every report is for the same fictional person, with an A99 national ID.
"""
import io
import json
from pathlib import Path

from credit_report import generate
from credit_report.parse import Unreadable, check_format, parse, public

OUT = Path(__file__).resolve().parents[2] / "web" / "tests" / "fixtures" / "credit-reports"

PERSON = {"name": "Aisha Mohamed Ibrahim", "dob": "1990-03-12", "nid": "A990001", "report_date": "2026-11-30",
          "accounts": 2, "monthly_repayments": 3000}


def answer(variant):
    """What the endpoint answers for this variant of the person's report."""
    report = generate.apply_variant(generate.build_report(**PERSON), variant)
    pdf = io.BytesIO()
    generate.build(pdf, report)
    try:
        return {"readable": True, "report": public(parse(pdf.getvalue()))}
    except Unreadable as exc:
        return {"readable": False, "reason": exc.reason}


def render(variant):
    return json.dumps(answer(variant), indent=2, sort_keys=True) + "\n"


def render_format():
    """What POST /credit-report/format answers for the clean report: names and true/false only."""
    pdf = io.BytesIO()
    generate.build(pdf, generate.build_report(**PERSON))
    return json.dumps(check_format(pdf.getvalue()), indent=2, sort_keys=True) + "\n"


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    for variant in generate.VARIANTS:
        (OUT / f"{variant}.json").write_text(render(variant))
        print(OUT / f"{variant}.json")
    (OUT / "format-clean.json").write_text(render_format())
    print(OUT / "format-clean.json")


if __name__ == "__main__":
    main()

"""PB-70: the demo's risk grades, from the real committed models.

The web app's demo seeders (web/database/seeders/Demo) never write a grade: they choose who asks
for what, and the models grade it. Two fixtures keep those grades from drifting:

- fixtures/demo_requests.json: what each seeded request sends its model. The web app's
  DemoSeedTest writes it (UPDATE_DEMO_FINGERPRINT=1) and fails if the seed stops matching it.
- fixtures/demo_grades.json: the grade each request should get. Written by
  `UPDATE_DEMO_GRADES=1 pytest tests/test_demo_grades.py`, and only ever checked here.

So the same seed always gives the same grades, and changing either side fails a test.
"""

import json
import os
from collections import Counter
from pathlib import Path

import pytest

from app import create_app
from app.score import KEY_HEADER
from ml.version import VERSION

KEY = "test-secret-not-a-real-one"
FIXTURES = Path(__file__).parent / "fixtures"
REQUESTS = json.loads((FIXTURES / "demo_requests.json").read_text())
GRADES_FILE = FIXTURES / "demo_grades.json"
GRADES = "ABCDE"

# The bell the demo is built to show: about 10/20/35/25/10 per cent, for each model.
PER_MODEL = {"A": 3, "B": 6, "C": 10, "D": 8, "E": 3}


def _key(request):
    return f"{request['borrower']}: {request['title']}"


@pytest.fixture(scope="module")
def graded():
    """Every seeded request with the grade the real model gives it, asked as the web app asks."""
    app = create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY, "MODEL_VERSION": VERSION})
    client = app.test_client()
    out = []
    for request in REQUESTS:
        url = "/score/sme" if request["family"] == "sme" else "/score"
        response = client.post(url, json={"features": request["features"]}, headers={KEY_HEADER: KEY})
        assert response.status_code == 200, (_key(request), response.get_json())
        out.append({**request, "grade": response.get_json()["grade"]})
    return out


def test_every_request_gets_the_grade_recorded_for_it(graded):
    grades = {_key(r): r["grade"] for r in graded}
    assert len(grades) == len(REQUESTS) == 60
    if os.environ.get("UPDATE_DEMO_GRADES"):
        GRADES_FILE.write_text(json.dumps(grades, indent=2, ensure_ascii=False, sort_keys=True) + "\n")
    assert grades == json.loads(GRADES_FILE.read_text())


@pytest.mark.parametrize("family", ["individual", "sme"])
def test_each_models_grades_form_a_bell(graded, family):
    assert Counter(r["grade"] for r in graded if r["family"] == family) == PER_MODEL


@pytest.mark.parametrize("family", ["individual", "sme"])
@pytest.mark.parametrize("status", ["submitted", "live", "completed"])
def test_every_grade_is_waiting_live_and_completed(graded, family, status):
    grades = {r["grade"] for r in graded if r["family"] == family and r["status"] == status}
    assert "".join(sorted(grades)) == GRADES


def test_the_four_borrower_testers_see_different_grades(graded):
    patterns = {
        n: tuple(next(r["grade"] for r in graded if r["borrower"] == f"borrower{n}@amanah.test" and r["status"] == status) for status in ("completed", "repaying", "live"))
        for n in range(1, 5)
    }
    assert len(set(patterns.values())) == 4, patterns


def test_the_indicative_only_cases_are_still_there():
    smes = [r["features"] for r in REQUESTS if r["family"] == "sme"]
    assert any(f["amount_usd"] < 8000 for f in smes), "an amount below the model's training range"
    assert any(f["sector"] in {"fisheries", "agriculture"} for f in smes), "a sector the model pools"

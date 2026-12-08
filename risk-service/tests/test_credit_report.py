"""PB-69: the SAMPLE credit report generator, the parser and the two endpoints.

Every PDF here is generated dummy data (credit_report/generate.py) or the committed sample
(docs/uat/sample-documents/SAMPLE-credit-report-clean.pdf). No real report is ever used.
"""
import io
import json
from pathlib import Path

import pdfplumber
import pytest
from reportlab.pdfgen import canvas

from app import create_app
from app.score import KEY_HEADER
from credit_report import generate
from credit_report.parse import Unreadable, amount, check_format, iso_date, norm, parse, value

SAMPLE = Path(__file__).resolve().parents[2] / "docs/uat/sample-documents/SAMPLE-credit-report-clean.pdf"
KEY = "test-key"
PERSON = dict(name="MARIYAM TEST HASSAN", dob="1990-03-12", nid="A990101", report_date="2026-12-01", accounts=2,
              monthly_repayments=5000)


def pdf_bytes(report):
    out = io.BytesIO()
    generate.build(out, report)
    return out.getvalue()


@pytest.fixture(scope="module")
def base():
    return generate.build_report(**PERSON)


@pytest.fixture(scope="module")
def variants(base):
    """Every variant of one person's report, generated once for the module."""
    return {v: (generate.apply_variant(base, v), pdf_bytes(generate.apply_variant(base, v))) for v in generate.VARIANTS}


@pytest.fixture
def client():
    return create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY}).test_client()


# --- the committed sample -----------------------------------------------------------------

def test_tc_69_p01_the_committed_sample_parses_to_its_exact_fields():
    report = parse(SAMPLE.read_bytes())
    assert report["report_number"] == "W-0000999001/2026"
    assert report["generated_on"] == "2026-12-05"
    assert (report["name"], report["date_of_birth"], report["national_id"]) == ("AMINATH SHIFANA IBRAHIM", "1988-03-14", "A999123")
    assert report["overview"] == {"performing": 1, "non_performing": 0, "max_days_overdue_12m": 0, "facilities_overdue_12m": 0,
                                  "secured_open": 0, "unsecured_open": 1, "suits": 0, "dishonours": 0,
                                  "backed_for_others": 0, "inquiries_6m": 0}
    assert report["open_accounts"] == [{"product": "Personal Loan", "sanctioned": 120000, "outstanding": 58400,
                                        "instalment": 3050, "overdue": None, "classification": "Pass",
                                        "restructured_on": None, "days_past_due": ["OK"] * 24}]
    assert report["closed_accounts"] == [{"classification_at_closure": "Pass", "written_off": None}]
    assert (report["suits"], report["dishonours"], report["inquiries"]) == (0, 0, 0)


def test_tc_69_p02_the_generator_keeps_the_samples_layout_exactly():
    """The sample's data through the generator gives the committed sample's tables, cell for cell."""
    def tables(data):
        pdf = pdfplumber.open(io.BytesIO(data))
        keep = lambda o: o.get("object_type") != "char" or (abs(o["matrix"][1]) < 1e-3 and o["size"] < 18)  # noqa: E731
        return [t.extract() for p in pdf.pages for t in p.filter(keep).find_tables()], len(pdf.pages)

    assert tables(pdf_bytes(generate.sample_report())) == tables(SAMPLE.read_bytes())


def test_tc_69_p03_every_page_keeps_the_sample_marks_and_never_names_an_issuer_as_its_own():
    pages = pdfplumber.open(io.BytesIO(pdf_bytes(generate.sample_report()))).pages
    text = "\n".join(p.extract_text() for p in pages)
    assert "SAMPLE · Self Inquiry Consumer Credit Report" in text
    assert "SAMPLE CREDIT REPORT" in text and "not an official report" in text
    assert text.count("SAMPLE DOCUMENT: This is a generated test document") == 3
    # The watermark is drawn rotated, so it is read character by character, in drawing order.
    for page in pages:
        rotated = "".join(c["text"] for c in page.chars if abs(c["matrix"][1]) > 1e-3)
        assert rotated == "SAMPLE — NOT ISSUED BY THE MALDIVES MONETARY AUTHORITYFOR TESTING ONLY"
    assert "MMA" not in text and "emblem" not in text.lower()
    assert "Page 3 of 3" in text


# --- the variants -------------------------------------------------------------------------

def test_tc_69_p04_a_clean_report_parses_to_the_generated_values(variants, base):
    report = parse(variants["clean"][1])
    assert (report["name"], report["date_of_birth"], report["national_id"], report["generated_on"]) == \
        ("MARIYAM TEST HASSAN", "1990-03-12", "A990101", "2026-12-01")
    assert sum(a["instalment"] for a in report["open_accounts"]) == 5000
    assert [a["product"] for a in report["open_accounts"]] == [a.product for a in base.open_accounts]
    assert all(a["days_past_due"] == ["OK"] * 24 and a["classification"] == "Pass" for a in report["open_accounts"])


@pytest.mark.parametrize("variant, field, expected", [
    ("name-mismatch", "name", "MARIYAM HASSAN"),
    ("id-mismatch", "national_id", "A994422"),
    ("dob-mismatch", "date_of_birth", "1990-03-21"),
    ("stale", "generated_on", "2026-10-17"),
])
def test_tc_69_p05_identity_and_date_variants_change_only_their_field(variants, variant, field, expected):
    clean, report = parse(variants["clean"][1]), parse(variants[variant][1])
    assert report[field] == expected
    assert {k: v for k, v in report.items() if k not in (field, "_sections")} == \
        {k: v for k, v in clean.items() if k not in (field, "_sections")}


def test_tc_69_p06_the_overdue_variant_shows_days_past_due_and_an_amount_overdue(variants):
    report = parse(variants["overdue"][1])
    first = report["open_accounts"][0]
    assert first["days_past_due"][:4] == ["OK", "OK", 45, 75]
    assert first["overdue"] == 5000 and first["classification"] == "Special Mention"
    assert report["overview"]["max_days_overdue_12m"] == 75
    assert report["overview"]["facilities_overdue_12m"] == 1


def test_tc_69_p07_the_non_performing_variant_is_counted_as_non_performing(variants):
    report = parse(variants["non-performing"][1])
    assert report["open_accounts"][0]["classification"] == "Substandard"
    assert (report["overview"]["performing"], report["overview"]["non_performing"]) == (1, 1)


def test_tc_69_p08_the_suit_or_dishonour_variant_lists_one_of_each(variants):
    report = parse(variants["suit-or-dishonour"][1])
    assert (report["suits"], report["dishonours"]) == (1, 1)
    assert (report["overview"]["suits"], report["overview"]["dishonours"]) == (1, 1)


def test_tc_69_p09_the_undeclared_debt_variant_adds_an_open_loan_with_an_instalment(variants):
    report = parse(variants["undeclared-debt"][1])
    assert len(report["open_accounts"]) == 3
    assert report["open_accounts"][-1]["instalment"] == 2400
    assert sum(a["instalment"] for a in report["open_accounts"]) == 7400


def test_tc_69_p10_a_scanned_report_is_image_only(variants):
    with pytest.raises(Unreadable) as raised:
        parse(variants["scanned"][1])
    assert raised.value.reason == "image_only"
    assert check_format(variants["scanned"][1])["pdf_type"] == "image"


@pytest.mark.parametrize("variant", [v for v in generate.VARIANTS if v != "scanned"])
def test_tc_69_p11_overview_counts_and_facility_tables_agree_with_the_accounts(variants, variant):
    model, data = variants[variant]
    report = parse(data)
    overview = report["overview"]
    assert overview["performing"] + overview["non_performing"] == len(report["open_accounts"]) == len(model.open_accounts)
    assert overview["secured_open"] + overview["unsecured_open"] == len(model.open_accounts)
    for key in ("institution_type", "product"):
        rows = generate.facility_rows(model, key)
        assert sum(int(r[2]) for r in rows) == len(model.open_accounts)
        assert sum(int(r[6].replace(",", "")) for r in rows) == sum(a.outstanding for a in model.open_accounts)


def test_tc_69_p12_a_report_with_many_accounts_runs_onto_more_pages_and_counts_them():
    data = pdf_bytes(generate.build_report(**{**PERSON, "accounts": 4}))
    pdf = pdfplumber.open(io.BytesIO(data))
    total = len(pdf.pages)
    assert total > 3
    assert f"Page {total} of {total}" in pdf.pages[-1].extract_text()
    assert len(parse(data)["open_accounts"]) == 4


def test_tc_69_p13_the_generator_refuses_an_id_outside_the_fictional_range(tmp_path):
    with pytest.raises(SystemExit):
        generate.main(["--out", str(tmp_path / "x.pdf"), "--nid", "A123456"])


# --- reading rules ------------------------------------------------------------------------

@pytest.mark.parametrize("text, expected", [("ND", None), ("", None), (None, None), ("120,000", 120000),
                                            ("1,234.50", 1234.5), ("0", 0), ("MVR 3,050", 3050), ("abc", None)])
def test_tc_69_p14_amounts_lose_separators_and_nd_is_empty_not_zero(text, expected):
    assert amount(text) == expected


@pytest.mark.parametrize("text, expected", [("14-Mar-1988", "1988-03-14"), ("ND", None), ("1988-03-14", None),
                                            ("31-Feb-2026", "error")])
def test_tc_69_p15_dates_are_dd_mon_yyyy(text, expected):
    if expected == "error":
        with pytest.raises(ValueError):
            iso_date(text)
    else:
        assert iso_date(text) == expected


def test_tc_69_p16_labels_match_however_extraction_splits_or_joins_words():
    assert norm("Number ofInstallment") == norm("Number of\nInstallment") == "numberofinstallment"
    assert norm("Asset Classi fication") == "assetclassification"
    assert value("  ND ") is None and value(" Pass ") == "Pass"


def test_tc_69_p17_watermark_header_and_footer_are_never_read(monkeypatch, base):
    """Watermark, header and footer full of label words and wrong values: the parse is unchanged."""
    def on_page(c, doc):
        c.saveState()
        c.setFont("Helvetica-Bold", 22); c.translate(300, 400); c.rotate(52)
        c.drawCentredString(0, 0, "Report Number W-9999999999/2020 Name FAKE PERSON")
        c.restoreState()
        c.setFont("Helvetica", 6)
        c.drawString(30, 40, "Report Generated On 01-Jan-2020 Date of Birth 01-Jan-1950 ID Value A990000")
        c.drawString(30, 820, "Self Inquiry Consumer Credit Report Name OTHER PERSON")

    clean = parse(pdf_bytes(base))
    monkeypatch.setattr(generate, "on_page", on_page)
    monkeypatch.setattr(generate, "DISCLAIMER", "Number of Suits Filed 9 · Total Number of Performing Credit Facilities 9")
    assert parse(pdf_bytes(base)) == clean


def test_tc_69_p18_a_pdf_that_isnt_a_credit_report_is_unrecognised_and_junk_is_invalid():
    out = io.BytesIO()
    c = canvas.Canvas(out); c.drawString(72, 720, "Salary slip, November 2026"); c.showPage(); c.save()
    with pytest.raises(Unreadable) as raised:
        parse(out.getvalue())
    assert raised.value.reason == "unrecognised"
    with pytest.raises(Unreadable) as raised:
        parse(b"not a pdf at all")
    assert raised.value.reason == "invalid"


# --- what leaves the service ----------------------------------------------------------------

NEVER_SENT = ["SAMPLE HOUSE", "HULHUMALE", "MAAFANNU", "SMPL-", "EXAMPLE TRADING", "Accountant", "SAMPLE BANK PLC",
              "EXAMPLE FINANCE", "Female", "Department of National Registration", "Self Inquiry"]


def test_tc_69_p19_the_parse_endpoint_sends_the_whitelist_only(client):
    response = client.post("/credit-report/parse", data=SAMPLE.read_bytes(), headers={KEY_HEADER: KEY, "Content-Type": "application/pdf"})
    assert response.status_code == 200
    body = response.get_json()
    assert body["readable"] is True
    assert set(body["report"]) == {"report_number", "generated_on", "name", "date_of_birth", "national_id", "overview",
                                   "open_accounts", "closed_accounts", "suits", "dishonours", "inquiries"}
    assert set(body["report"]["open_accounts"][0]) == {"product", "sanctioned", "outstanding", "instalment", "overdue",
                                                       "classification", "restructured_on", "days_past_due"}
    text = json.dumps(body)
    for word in NEVER_SENT:
        assert word not in text, word


def test_tc_69_p20_the_parse_endpoint_says_why_a_report_was_unreadable(client, variants):
    response = client.post("/credit-report/parse", data=variants["scanned"][1], headers={KEY_HEADER: KEY})
    assert response.get_json() == {"readable": False, "reason": "image_only"}


def test_tc_69_p21_the_format_endpoint_returns_names_and_yes_or_no_only(client, variants):
    for data in (SAMPLE.read_bytes(), variants["overdue"][1], variants["suit-or-dishonour"][1]):
        body = client.post("/credit-report/format", data=data, headers={KEY_HEADER: KEY}).get_json()
        assert body["pdf_type"] == "text" and body["title_found"] is True
        assert all(v is True for v in body["sections"].values())
        assert all(isinstance(v, bool) for v in body["fields"].values())
        text = json.dumps(body)
        report = parse(data)
        for v in [report["report_number"], report["name"], report["national_id"], "1990", "1988", "2026", "Pass",
                  "Personal Loan", "3,050", "3050", "58400"] + NEVER_SENT:
            assert v not in text, v


@pytest.mark.parametrize("path", ["/credit-report/parse", "/credit-report/format"])
def test_tc_69_p22_both_endpoints_need_the_key_and_a_body(client, path):
    assert client.post(path, data=SAMPLE.read_bytes()).status_code == 401
    assert client.post(path, data=SAMPLE.read_bytes(), headers={KEY_HEADER: "wrong"}).status_code == 401
    assert client.post(path, data=b"", headers={KEY_HEADER: KEY}).status_code == 400


def test_tc_69_p23_nothing_from_a_report_is_logged(client, caplog):
    caplog.set_level("DEBUG")
    client.post("/credit-report/parse", data=SAMPLE.read_bytes(), headers={KEY_HEADER: KEY})
    client.post("/credit-report/format", data=SAMPLE.read_bytes(), headers={KEY_HEADER: KEY})
    for v in ["AMINATH", "A999123", "W-0000999001", "14-Mar-1988", "SAMPLE HOUSE"]:
        assert v not in caplog.text


def test_tc_69_p29_someone_with_no_open_loans_gets_none_unless_the_variant_needs_one():
    person = dict(name="Fathimath Zaha", dob="1985-06-01", nid="A991234", report_date="2026-12-01", accounts=0, monthly_repayments=0)
    report = generate.build_report(**person)
    for variant in [v for v in generate.VARIANTS if v not in ("overdue", "non-performing", "undeclared-debt")]:
        assert generate.apply_variant(report, variant).open_accounts == [], variant
    for variant in ("overdue", "non-performing"):
        assert len(generate.apply_variant(report, variant).open_accounts) == 1, variant


def test_tc_69_p30_different_people_get_different_report_numbers():
    # The same name with the ID's digits swapped: their character codes add up to the same total.
    a = generate.build_report("Ahmed Ali", "1990-01-01", "A990012", "2026-12-01")
    b = generate.build_report("Ahmed Ali", "1990-01-01", "A990021", "2026-12-01")
    assert a.report_number != b.report_number
    # The same person always gets the same number.
    assert generate.build_report("Ahmed Ali", "1990-01-01", "A990012", "2026-12-01").report_number == a.report_number

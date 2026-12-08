"""PB-69: read a self-inquiry consumer credit report PDF into the few fields the platform keeps.

How it reads a report:

1. Only upright, axis-aligned text of ordinary size counts. The watermark is drawn rotated
   and large, so every one of its characters is dropped before anything is read, wherever it
   falls on the page (pdfplumber marks it "upright", so the rotation matrix is what tells).
2. The report is recognised by its title phrase, "Self Inquiry Consumer Credit Report",
   anywhere in the text: the sample's "SAMPLE ·" prefix and a real report's emblem don't
   matter. No text at all means an image-only (scanned) PDF.
3. Tables are read by section name and label, never by position on the page: a section title
   (a line of text between tables) says which part of the report the rows below it belong
   to, and a label cell says which value sits next to or below it. Header, footer and
   watermark text never match a label, so they are never read.
4. "ND" (no data) is empty, not zero; amounts lose their thousands separators; dates are
   DD-Mon-YYYY and come back as YYYY-MM-DD.

What comes back is a whitelist: report number, generated date, name, date of birth, national
ID, the overview counts, per open account the product, amounts, classification, restructuring
date and 24-month days past due, per closed account the classification at closure and the
amount written off, and the number of suits, dishonours and inquiries. The raw text, the
address, the employer and every account number stay in this function: nothing else leaves it.
"""
import io
import logging
import re
from datetime import datetime

import pdfplumber

# pdfminer logs the tokens of every content stream at DEBUG level, which would include the
# report's text. Its loggers are held at WARNING here, whatever the app's level, so nothing
# from a report can reach a log.
logging.getLogger("pdfminer").setLevel(logging.WARNING)
logging.getLogger("pdfplumber").setLevel(logging.WARNING)

TITLE = "selfinquiryconsumercreditreport"

# Section titles, normalised (see norm()), to the key the rows below them are filed under.
SECTIONS = {
    "reportdetails": "report",
    "subjectdetails": "subject",
    "creditprofileoverview": "overview",
    "creditfacilitiesbasedoninstitutiontype": "by_institution",
    "creditfacilitiesbasedonproducttype": "by_product",
    "creditfacilitydetailsopenaccounts": "open",
    "creditfacilitydetailsclosedaccounts": "closed",
    "suitfileddetails": "suits",
    "chequedishonordetails": "dishonours",
    "inquiryhistorylast12months": "inquiries",
    # Sections read for nothing, named so their rows don't run on into the section above.
    "jointholderdetails": None, "guarantordetails": None, "securitydetails": None,
    "creditfacilitiesguaranteedbythesubject": None, "alternatedatasourcesummary": None,
    "telecomaccountdetailsactive": None, "closedtelecomaccountssummarylast24months": None,
    "insuranceaccountdetailsactive": None, "closedinsuranceaccountssummarylast24months": None,
    "stoaccountsdetailsactive": None, "closedstoaccountssummarylast24months": None,
    "employmenthistory": None, "addresshistory": None, "contactshistory": None,
    "disputehistory": None, "legend": None, "assetclassification24months": None,
    "amountoverduelast24months": None,
}

OVERVIEW = {
    "totalnumberofperformingcreditfacilities": "performing",
    "totalnumberofnonperformingcreditfacilities": "non_performing",
    "maximumnumberofdaysoverdueinthelast12months": "max_days_overdue_12m",
    "maximumnumberoffacilitiesoverdueinlast12months": "facilities_overdue_12m",
    "numberofsecuredopenaccounts": "secured_open",
    "numberofunsecuredopenaccounts": "unsecured_open",
    "numberofsuitsfiled": "suits",
    "numberofchequedishonors": "dishonours",
    # Loans the subject has backed for someone else. Stored under a neutral key: the
    # interface never shows the report's own wording for it (Shariah-mode wording lint).
    "numberofguaranteedloans": "backed_for_others",
    "numberofinquiriesinlast6months": "inquiries_6m",
}

# An open account's label cells (normalised) to the field kept. Labels not listed here, such
# as the account's interest outstanding or security coverage, are read past.
OPEN_LABELS = {
    "sanctionedamount": "sanctioned",
    "installmentamount": "instalment",
    "assetclassification": "classification",
    "totaloutstandingamount": "outstanding",
    "amountoverdue": "overdue",
    "restructuringdate": "restructured_on",
}
AMOUNTS = {"sanctioned", "instalment", "outstanding", "overdue"}
MONTH = re.compile(r"^[A-Z][a-z]{2} \d{2}$")
DATE = re.compile(r"^\d{2}-[A-Z][a-z]{2}-\d{4}$")

# The report's fields, for the format check (check_format): what "found and parsed" means.
FIELDS = ("report_number", "generated_on", "name", "date_of_birth", "national_id", "overview",
          "open_accounts", "closed_accounts", "suits", "dishonours", "inquiries")


class Unreadable(Exception):
    """The PDF isn't a report this parser can read. `reason` is image_only, unrecognised or invalid."""

    def __init__(self, reason):
        super().__init__(reason)
        self.reason = reason


def norm(text):
    """A label as compared: lower case, letters and digits only. Extraction runs words together
    ("Number ofInstallment") and splits them ("Asset Classi fication"); this matches either."""
    return re.sub(r"[^a-z0-9]", "", (text or "").lower())


def value(text):
    """A cell's text, trimmed, with "ND" (no data) and blank as None."""
    text = " ".join((text or "").split())
    return None if text in ("", "ND") else text


def amount(text):
    """An amount: "120,000" is 120000, "1,234.50" is 1234.5, "ND" is None (empty, not zero)."""
    text = value(text)
    if text is None:
        return None
    cleaned = text.replace(",", "").replace("MVR", "").strip()
    try:
        number = float(cleaned)
    except ValueError:
        return None
    return int(number) if number.is_integer() else number


def iso_date(text):
    """DD-Mon-YYYY as YYYY-MM-DD; None for "ND" or anything that isn't a date."""
    text = value(text)
    if text is None or not DATE.match(text):
        return None
    return datetime.strptime(text, "%d-%b-%Y").date().isoformat()


def count(text):
    n = amount(text)
    return int(n) if n is not None else None


def _keep(obj):
    """True for everything but watermark characters: rotated, or drawn larger than any text a
    report uses (the title is 12 pt; the watermark 22 pt)."""
    if obj.get("object_type") != "char":
        return True
    _, b, c, _, _, _ = obj["matrix"]
    return abs(b) < 1e-3 and abs(c) < 1e-3 and obj.get("size", 0) < 18


def _blocks(pdf):
    """The report as one sequence, in reading order: ("section", key) for a section title and
    ("rows", [[cell, ...], ...]) for a table."""
    blocks = []
    for page in pdf.pages:
        page = page.filter(_keep)
        tables = page.find_tables()
        items = []
        for t in tables:
            items += _table_items(t)
        boxes = [t.bbox for t in tables]
        for line in page.extract_text_lines():
            mid_x, mid_y = (line["x0"] + line["x1"]) / 2, (line["top"] + line["bottom"]) / 2
            if any(x0 <= mid_x <= x1 and top <= mid_y <= bottom for x0, top, x1, bottom in boxes):
                continue
            key = norm(line["text"])
            if key in SECTIONS:
                items.append((line["top"], "section", SECTIONS[key]))
        blocks += [(kind, data) for _, kind, data in sorted(items, key=lambda i: i[0])]
    return blocks


def _table_items(table):
    """A table's rows, with any row that is only a section title (a report may draw its section
    headings as one-cell tables) turned into a section marker. Each item keeps the table's top
    so the page's items still sort into reading order."""
    top = table.bbox[1]
    items, rows = [], []
    for n, row in enumerate(table.extract()):
        filled = [c for c in row if (c or "").strip()]
        if len(filled) == 1 and norm(filled[0]) in SECTIONS:
            if rows:
                items.append((top + n / 1000, "rows", rows))
                rows = []
            items.append((top + n / 1000, "section", SECTIONS[norm(filled[0])]))
        else:
            rows.append(row)
    if rows:
        items.append((top + 0.999, "rows", rows))
    return items


def _rows_by_section(blocks):
    sections, current = {}, None
    for kind, data in blocks:
        if kind == "section":
            current = data
            if current is not None:
                sections.setdefault(current, [])
        elif current is not None:
            sections.setdefault(current, []).extend([[c if c is not None else "" for c in row] for row in data])
    return sections


def _key_values(rows):
    """Label/value pairs from a key-value grid (label, value, label, value), and the cell under
    a label for a label row followed by a value row (the ID Value)."""
    found = {}
    for i, row in enumerate(rows):
        for j, cell in enumerate(row):
            key = norm(cell)
            if not key:
                continue
            right = next((row[k] for k in range(j + 1, len(row)) if (row[k] or "").strip()), None)
            below = rows[i + 1][j] if i + 1 < len(rows) and j < len(rows[i + 1]) else None
            found.setdefault(key, (right, below))
    return found


def _open_accounts(rows):
    accounts, current, dpd_rows = [], None, None
    for i, row in enumerate(rows):
        cells = [c for c in row if (c or "").strip()]
        if not cells:
            continue
        reported = next((k for k, c in enumerate(cells) if norm(c).startswith("reportedon")), None)
        if reported is not None:
            # An account's first row: number, institution, currency, product, "Reported on".
            current = {"product": value(cells[reported - 1]) if reported >= 1 else None, "sanctioned": None,
                       "outstanding": None, "instalment": None, "overdue": None, "classification": None,
                       "restructured_on": None, "days_past_due": []}
            accounts.append(current)
            dpd_rows = None
            continue
        if current is None:
            continue
        if norm(row[0]).startswith("dayspastdue"):
            dpd_rows = True
        if dpd_rows and any(MONTH.match((c or "").strip()) for c in row):
            below = rows[i + 1] if i + 1 < len(rows) else []
            for j, cell in enumerate(row):
                if MONTH.match((cell or "").strip()):
                    current["days_past_due"].append(_dpd(below[j] if j < len(below) else None))
            continue
        labels = {j: OPEN_LABELS[norm(c)] for j, c in enumerate(row) if norm(c) in OPEN_LABELS}
        if labels and i + 1 < len(rows):
            below = rows[i + 1]
            for j, field in labels.items():
                raw = below[j] if j < len(below) else None
                if field in AMOUNTS:
                    current[field] = amount(raw)
                elif field == "restructured_on":
                    current[field] = iso_date(raw)
                else:
                    current[field] = value(raw)
    return accounts


def _dpd(cell):
    """One month of days past due: "OK", a number of days, or None for no data ("ND")."""
    text = value(cell)
    if text is None:
        return None
    if text.upper() == "OK":
        return "OK"
    digits = text.replace(",", "").rstrip("+")
    return int(digits) if digits.isdigit() else text


def _closed_accounts(rows):
    header = next((r for r in rows if any(norm(c).startswith("assetclassificationatclosure") for c in r)), None)
    if header is None:
        return []
    col = {norm(c): j for j, c in enumerate(header)}
    closure = next((j for k, j in col.items() if k.startswith("assetclassificationatclosure")), None)
    written = next((j for k, j in col.items() if k.startswith("writtenoff")), None)
    accounts = []
    for row in rows:
        if (row[0] or "").strip().isdigit():
            accounts.append({
                "classification_at_closure": value(row[closure]) if closure is not None and closure < len(row) else None,
                "written_off": amount((row[written] or "").split("/")[0]) if written is not None and written < len(row) else None,
            })
    return accounts


def _listed(rows):
    """The entries in a list section (suits, dishonours, inquiries): rows numbered 1, 2, ...;
    "No Data found" has none."""
    return sum(1 for r in rows if (r[0] or "").strip().isdigit())


def parse(pdf_bytes):
    """The whitelisted fields of a credit report, or Unreadable."""
    try:
        pdf = pdfplumber.open(io.BytesIO(pdf_bytes))
        chars = sum(len(p.chars) for p in pdf.pages)
    except Exception as exc:  # not a PDF, or a damaged one: pdfminer raises several kinds
        raise Unreadable("invalid") from exc
    with pdf:
        if chars == 0:
            raise Unreadable("image_only")
        text = norm(" ".join(p.filter(_keep).extract_text() or "" for p in pdf.pages))
        if TITLE not in text:
            raise Unreadable("unrecognised")
        sections = _rows_by_section(_blocks(pdf))

    report = _key_values(sections.get("report", []))
    subject = _key_values(sections.get("subject", []))
    overview = {}
    for row in sections.get("overview", []):
        cells = [c for c in row if (c or "").strip()]
        if len(cells) >= 2 and norm(cells[0]) in OVERVIEW:
            overview[OVERVIEW[norm(cells[0])]] = count(cells[-1])

    def right(found, key):
        return value(found.get(key, (None, None))[0])

    national_id = value(subject.get("idvalue", (None, None))[1])
    return {
        "report_number": right(report, "reportnumber"),
        "generated_on": iso_date(right(report, "reportgeneratedon")),
        "name": right(subject, "name"),
        "date_of_birth": iso_date(right(subject, "dateofbirth")),
        "national_id": national_id,
        "overview": overview,
        "open_accounts": _open_accounts(sections.get("open", [])),
        "closed_accounts": _closed_accounts(sections.get("closed", [])),
        "suits": _listed(sections.get("suits", [])),
        "dishonours": _listed(sections.get("dishonours", [])),
        "inquiries": _listed(sections.get("inquiries", [])),
        "_sections": sorted(k for k in sections if k),
    }


def check_format(pdf_bytes):
    """Which parts of a report were found and read, as yes/no only, and the PDF type. Used by
    `php artisan credit-report:check-format` to try the parser on a real report without any of
    its values leaving this function: the result holds names and booleans, nothing else."""
    result = {"pdf_type": None, "title_found": False, "sections": {}, "fields": {}}
    try:
        parsed = parse(pdf_bytes)
    except Unreadable as exc:
        result["pdf_type"] = "image" if exc.reason == "image_only" else ("text" if exc.reason == "unrecognised" else None)
        result["reason"] = exc.reason
        return result
    result["pdf_type"] = "text"
    result["title_found"] = True
    found = set(parsed.pop("_sections"))
    result["sections"] = {name: name in found for name in ("report", "subject", "overview", "open", "closed", "suits",
                                                          "dishonours", "inquiries")}
    fields = {}
    for name in FIELDS:
        v = parsed[name]
        fields[name] = bool(v) if not isinstance(v, int) else name in ("suits", "dishonours", "inquiries") and v >= 0
    for key in OVERVIEW.values():
        fields[f"overview.{key}"] = parsed["overview"].get(key) is not None
    accounts = parsed["open_accounts"]
    for key in ("product", "sanctioned", "outstanding", "instalment", "classification"):
        fields[f"open_accounts.{key}"] = bool(accounts) and all(a[key] is not None for a in accounts)
    fields["open_accounts.days_past_due"] = bool(accounts) and all(len(a["days_past_due"]) == 24 for a in accounts)
    result["fields"] = fields
    return result


def public(parsed):
    """The parse result as sent to the web app: the whitelist only."""
    return {k: v for k, v in parsed.items() if not k.startswith("_")}

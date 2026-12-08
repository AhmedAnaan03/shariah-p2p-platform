"""Generate a clearly-marked SAMPLE consumer credit report (dummy data) that follows
the section layout of a Maldivian self-inquiry consumer credit report.
Not an MMA document: no emblem, sample watermark on every page, fictional data.

PB-69: the sample script (web/scripts/credit-report/make_sample.py) turned into a generator. The
layout, the header placeholder, the "SAMPLE ·" title, the watermark and the sample footer are
exactly the script's; what changes is the data, which now comes from a `Report` built from
options or a variant, so the overview counts and both facility tables always agree with the
accounts listed. Never add an MMA emblem or name.

    python -m credit_report.generate --out report.pdf --name "AMINATH SHIFANA IBRAHIM" \
        --dob 14-Mar-1988 --nid A999123 --report-date 05-Dec-2026 --variant clean

`php artisan demo:make-credit-report` runs this with the same options. Every person,
institution and account here is fictional; IDs are in the A99xxxx range.
"""
import argparse
import copy
import io
import json
import sys
import zlib
from dataclasses import asdict, dataclass, field
from datetime import date, datetime, timedelta

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt  # noqa: E402
from reportlab.lib import colors  # noqa: E402
from reportlab.lib.pagesizes import A4  # noqa: E402
from reportlab.lib.styles import ParagraphStyle  # noqa: E402
from reportlab.lib.units import mm  # noqa: E402
from reportlab.pdfgen import canvas as pdfcanvas  # noqa: E402
from reportlab.platypus import (BaseDocTemplate, Frame, Image, KeepTogether, PageTemplate,  # noqa: E402
                                Paragraph, Spacer, Table, TableStyle)

NAVY = colors.HexColor("#1F3F73")
LAV = colors.HexColor("#E3E3F6")
GRID = colors.HexColor("#A9A9B8")
GREEN = colors.HexColor("#0A8A0A")
# The legend's bands for a days-past-due cell (the report's own colours).
BAND_60 = colors.HexColor("#F2D21B")
BAND_90 = colors.HexColor("#F08C1E")
BAND_180 = colors.HexColor("#D9341C")
BAND_360 = colors.HexColor("#7A0F0F")
W, H = A4
CW = W - 24 * mm  # content width

s_small = ParagraphStyle("s", fontName="Helvetica", fontSize=6.6, leading=8)
s_lab = ParagraphStyle("l", parent=s_small, fontName="Helvetica-Bold", textColor=colors.HexColor("#333344"))
s_cell = ParagraphStyle("c", parent=s_small)
s_cellc = ParagraphStyle("cc", parent=s_small, alignment=1)
s_cellr = ParagraphStyle("cr", parent=s_small, alignment=2)
s_sec = ParagraphStyle("sec", fontName="Helvetica-Bold", fontSize=9, textColor=colors.white, leading=11)
s_title = ParagraphStyle("t", fontName="Helvetica-Bold", fontSize=12, textColor=colors.white, alignment=1, leading=15)

DATE_FORMAT = "%d-%b-%Y"
NON_PERFORMING = ("Substandard", "Doubtful", "Loss")
VARIANTS = ("clean", "name-mismatch", "id-mismatch", "dob-mismatch", "stale", "overdue", "non-performing",
            "suit-or-dishonour", "undeclared-debt", "scanned")


# ---------------- the data ----------------

@dataclass
class OpenAccount:
    institution: str
    product: str
    sanctioned: int
    outstanding: int
    instalment: int
    instalments: int
    approved: str
    first_disbursement: str
    expiring: str
    last_payment: str
    account_no: str
    institution_type: str = "Banks"
    secured: bool = False
    classification: str = "Pass"
    overdue: int | None = None
    restructured_on: str | None = None
    # Newest month first, 24 values: "OK", a number of days, or "ND" (no data for the month).
    dpd: list = field(default_factory=lambda: ["OK"] * 24)


@dataclass
class ClosedAccount:
    institution: str
    product: str
    sanctioned: int
    closed_on: str
    classification: str = "Pass"
    status: str = "Closed"
    written_off: int | None = None


@dataclass
class Report:
    report_number: str
    generated: str
    name: str
    dob: str
    nid: str
    gender: str = "Female"
    nationality: str = "Maldives"
    address: str = "SAMPLE HOUSE   HULHUMALE   KAAFU   MALDIVES"
    previous_address: str = "SAMPLE HOUSE   MAAFANNU   MALE'   MALDIVES"
    employer: str = "EXAMPLE TRADING PVT LTD"
    designation: str = "Accountant"
    open_accounts: list = field(default_factory=list)
    closed_accounts: list = field(default_factory=list)
    suits: list = field(default_factory=list)          # {"institution", "filed_on", "amount"}
    dishonours: list = field(default_factory=list)     # {"institution", "date", "amount"}
    inquiries: list = field(default_factory=list)      # {"institution", "date", "purpose"}
    image_only: bool = False

    @property
    def generated_date(self):
        return datetime.strptime(self.generated, DATE_FORMAT).date()

    def months(self):
        """The 24 month labels ("Nov 26"), newest first: the months before the report's."""
        first = self.generated_date.replace(day=1)
        labels = []
        for i in range(1, 25):
            y, m = first.year, first.month - i
            while m <= 0:
                m += 12
                y -= 1
            labels.append(date(y, m, 1).strftime("%b %y"))
        return labels


def sample_report():
    """The committed sample's data, exactly (docs/uat/sample-documents/SAMPLE-credit-report-clean.pdf)."""
    return Report(
        report_number="W-0000999001/2026", generated="05-Dec-2026", name="AMINATH SHIFANA IBRAHIM",
        dob="14-Mar-1988", nid="A999123",
        open_accounts=[OpenAccount(
            institution="SAMPLE BANK PLC - MAIN BRANCH", product="Personal Loan", sanctioned=120000,
            outstanding=58400, instalment=3050, instalments=48, approved="12-Mar-2024",
            first_disbursement="15-Mar-2024", expiring="15-Feb-2028", last_payment="15-Nov-2026",
            account_no="SMPL-0000-0001")],
        closed_accounts=[ClosedAccount(institution="EXAMPLE FINANCE LTD", product="Vehicle Loan", sanctioned=85000,
                                       closed_on="14-Mar-2024")],
    )


# Fictional lenders only.
INSTITUTIONS = [("SAMPLE BANK PLC - MAIN BRANCH", "Banks"), ("EXAMPLE FINANCE LTD", "Finance Companies"),
                ("DEMO ISLAND BANK - HULHUMALE", "Banks"), ("TEST ATOLL CREDIT CO", "Finance Companies")]
PRODUCTS = ["Personal Loan", "Vehicle Loan", "Education Loan", "Personal Loan"]


def build_report(name, dob, nid, report_date, accounts=1, monthly_repayments=None, report_number=None, gender="Female"):
    """A clean report for this person: `accounts` open loans whose instalments add up to
    `monthly_repayments` (MVR a month), one closed loan, nothing overdue."""
    generated = _date(report_date)
    # A checksum, not a sum of character codes: two people's codes can add up to the same total,
    # and the same number on two accounts' reports fails the Unique check.
    serial = zlib.crc32(f"{nid}|{name}".encode()) % 900000 + 100000
    report = Report(
        report_number=report_number or f"W-0000{serial:06d}/{generated.year}",
        generated=_fmt(generated), name=name.upper(), dob=_fmt(_date(dob)), nid=nid, gender=gender,
    )
    total = monthly_repayments if monthly_repayments is not None else 3050 * accounts
    for i in range(accounts):
        share = int(round(total / accounts)) if i < accounts - 1 else total - int(round(total / accounts)) * (accounts - 1)
        report.open_accounts.append(_open_account(i, share, generated))
    report.closed_accounts.append(ClosedAccount(institution="EXAMPLE FINANCE LTD", product="Vehicle Loan",
                                                sanctioned=85000, closed_on=_fmt(generated - timedelta(days=630))))
    return report


def _open_account(i, instalment, generated):
    institution, kind = INSTITUTIONS[i % len(INSTITUTIONS)]
    instalments = 48
    sanctioned = max(1000, int(round(instalment * instalments * 0.82 / 1000.0)) * 1000)
    approved = generated - timedelta(days=330 + 90 * i)
    paid = (generated - approved).days // 30
    outstanding = max(0, int(round(sanctioned * (1 - paid / instalments) / 100.0)) * 100)
    return OpenAccount(
        institution=institution, institution_type=kind, product=PRODUCTS[i % len(PRODUCTS)], sanctioned=sanctioned,
        outstanding=outstanding, instalment=instalment, instalments=instalments, approved=_fmt(approved),
        first_disbursement=_fmt(approved + timedelta(days=3)), expiring=_fmt(approved + timedelta(days=instalments * 30)),
        last_payment=_fmt(generated.replace(day=1) - timedelta(days=16)), account_no=f"SMPL-{4000 + i:04d}-{1000 + i:04d}",
        secured=PRODUCTS[i % len(PRODUCTS)] == "Vehicle Loan",
    )


def apply_variant(report, variant):
    """A copy of `report` with one problem added (or none, for clean)."""
    if variant not in VARIANTS:
        raise ValueError(f"Unknown variant {variant!r}. Choose one of: {', '.join(VARIANTS)}")
    r = copy.deepcopy(report)
    if variant in ("overdue", "non-performing") and not r.open_accounts:
        # Only these change a facility, so only they need one. (Added to someone who declared no
        # repayments, it also fails Declared commitments: the demo gives them to borrowers who do.)
        r.open_accounts.append(_open_account(0, 3050, r.generated_date))
    first = r.open_accounts[0] if r.open_accounts else None
    if variant == "name-mismatch":
        parts = r.name.split()
        # A missing name part: as strict as the check, so it must be caught.
        r.name = " ".join(parts[:1] + parts[2:]) if len(parts) > 2 else r.name + " HASSAN"
    elif variant == "id-mismatch":
        digits = int(r.nid[3:]) if r.nid[3:].isdigit() else 0
        r.nid = f"A99{(digits + 4321) % 10000:04d}"
    elif variant == "dob-mismatch":
        r.dob = _fmt(_date(r.dob) + timedelta(days=9))
    elif variant == "stale":
        r.generated = _fmt(r.generated_date - timedelta(days=45))
    elif variant == "overdue":
        # 75 days past due three months ago, now partly caught up: an amount still overdue.
        first.dpd = ["OK", "OK", "45", "75"] + ["OK"] * 20
        first.overdue = first.instalment * 2
        first.classification = "Special Mention"
    elif variant == "non-performing":
        first.dpd = ["150", "120", "95", "65"] + ["OK"] * 20
        first.overdue = first.instalment * 5
        first.classification = "Substandard"
    elif variant == "suit-or-dishonour":
        r.suits.append({"institution": "DEMO ISLAND BANK - HULHUMALE", "filed_on": _fmt(r.generated_date - timedelta(days=200)),
                        "amount": 42000})
        r.dishonours.append({"institution": "SAMPLE BANK PLC - MAIN BRANCH", "date": _fmt(r.generated_date - timedelta(days=120)),
                             "amount": 6500})
    elif variant == "undeclared-debt":
        extra = _open_account(len(r.open_accounts) + 1, 2400, r.generated_date)
        extra.institution, extra.institution_type, extra.product = "TEST ATOLL CREDIT CO", "Finance Companies", "Personal Loan"
        r.open_accounts.append(extra)
    elif variant == "scanned":
        r.image_only = True
    return r


# ---------------- the counts the report shows, from the accounts ----------------

def overview(report):
    accounts = report.open_accounts
    last12 = [_days(v) for a in accounts for v in a.dpd[:12]]
    six_months_ago = report.generated_date - timedelta(days=183)
    return [
        ("Total Number of Performing Credit Facilities", sum(a.classification not in NON_PERFORMING for a in accounts)),
        ("Total Number of Non Performing Credit Facilities", sum(a.classification in NON_PERFORMING for a in accounts)),
        ("Maximum number of days overdue in the last 12 months", max(last12, default=0)),
        ("Maximum Number of Facilities Overdue in last 12 months", sum(any(_days(v) > 0 for v in a.dpd[:12]) for a in accounts)),
        ("Number of Secured Open Accounts", sum(a.secured for a in accounts)),
        ("Number of Unsecured Open Accounts", sum(not a.secured for a in accounts)),
        ("Number of Suits Filed", len(report.suits)),
        ("Number of Cheque Dishonors", len(report.dishonours)),
        ("Number of Guaranteed Loans", 0),
        ("Number of Inquiries in last 6 months", sum(_date(q["date"]) >= six_months_ago for q in report.inquiries)),
    ]


def facility_rows(report, key):
    """One row per institution type or product: counts and sums of the open accounts in it."""
    groups = {}
    for a in report.open_accounts:
        groups.setdefault(getattr(a, key), []).append(a)
    rows = []
    for name, accounts in groups.items():
        overdue = sum(a.overdue or 0 for a in accounts)
        rows.append([name, "MVR", str(len(accounts)), str(sum(a.classification not in NON_PERFORMING for a in accounts)),
                     str(sum(a.classification in NON_PERFORMING for a in accounts)), _money(sum(a.sanctioned for a in accounts)),
                     _money(sum(a.outstanding for a in accounts)), _money(overdue) if overdue else "ND"])
    return rows


# ---------------- layout (the sample script's, unchanged) ----------------

def P(t, st=s_cell):
    return Paragraph(t, st)


def section(title):
    t = Table([[P(title, s_sec)]], colWidths=[CW * 0.52], rowHeights=[6.5 * mm], hAlign="LEFT")
    t.setStyle(TableStyle([("BACKGROUND", (0, 0), (-1, -1), NAVY), ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
                           ("LEFTPADDING", (0, 0), (-1, -1), 5)]))
    return [Spacer(1, 2.5 * mm), t, Spacer(1, 1.2 * mm)]


def boxed(rows, widths, lab_cells=(), header_row=False, align=None):
    t = Table(rows, colWidths=widths)
    st = [("GRID", (0, 0), (-1, -1), 0.4, GRID), ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
          ("TOPPADDING", (0, 0), (-1, -1), 2.2), ("BOTTOMPADDING", (0, 0), (-1, -1), 2.2)]
    for (c, r) in lab_cells:
        st.append(("BACKGROUND", (c, r), (c, r), LAV))
    if header_row:
        st.append(("BACKGROUND", (0, 0), (-1, 0), LAV))
    t.setStyle(TableStyle(st))
    return t


def nodata():
    return boxed([[P("No Data found", s_lab)]], [CW])


def kv_grid(pairs):
    rows, labs = [], []
    for i, (a, b, c, d) in enumerate(pairs):
        rows.append([P(a, s_lab), P(b), P(c, s_lab), P(d)])
        labs += [(0, i), (2, i)]
    return boxed(rows, [CW * .25] * 4, labs)


CLASS_COLOURS = {"Pass": "#0A8A0A", "Special Mention": "#F2D21B", "Substandard": "#F08C1E", "Doubtful": "#D9341C",
                 "Loss": "#7A0F0F"}


def chart_bars(report):
    """Asset classification by month: the share of open accounts in each classification. A
    clean report is all Pass; an account in trouble shows its classification in the months
    it was overdue."""
    months = report.months()
    fig, ax = plt.subplots(figsize=(7.2, 2.4), dpi=200)
    xs = [m.replace(" ", "-") for m in months]
    accounts = report.open_accounts or [None]
    shares = {}
    for i in range(24):
        for a in accounts:
            cls = "Pass" if a is None or _days(a.dpd[i]) == 0 else a.classification
            shares.setdefault(cls, [0.0] * 24)[i] += 100.0 / len(accounts)
    bottom = [0.0] * 24
    for cls in [c for c in CLASS_COLOURS if c in shares]:
        ax.bar(xs, shares[cls], bottom=bottom, color=CLASS_COLOURS[cls], width=0.8, label=cls)
        bottom = [b + s for b, s in zip(bottom, shares[cls])]
    ax.set_ylim(0, 100); ax.set_ylabel("Percentage", fontsize=7)
    ax.tick_params(axis="x", rotation=50, labelsize=6); ax.tick_params(axis="y", labelsize=6)
    ax.legend(loc="upper center", bbox_to_anchor=(0.5, -0.32), fontsize=7, frameon=False, ncol=len(shares))
    for s in ("top", "right"): ax.spines[s].set_visible(False)
    fig.tight_layout(); b = io.BytesIO(); fig.savefig(b, format="png"); plt.close(fig); b.seek(0)
    return b


def chart_line(report):
    """Amount overdue by month: an account's overdue amount in the months it was past due."""
    months = report.months()
    fig, ax = plt.subplots(figsize=(7.2, 2.2), dpi=200)
    xs = [m.replace(" ", "-") for m in months]
    amounts = [sum((a.overdue or a.instalment) if _days(a.dpd[i]) > 0 else 0 for a in report.open_accounts) for i in range(24)]
    ax.plot(xs, amounts, linestyle="--", color="#333333", linewidth=0.8)
    ax.set_title("MVR Amount Overdue(Last 24 months)", fontsize=8)
    ax.set_yticks([]); ax.tick_params(axis="x", rotation=50, labelsize=6)
    for s in ("top", "right"): ax.spines[s].set_visible(False)
    ax.plot([], [], color="#0A8A0A", linewidth=6, label="Amount Overdue")
    ax.legend(loc="upper center", bbox_to_anchor=(0.5, -0.38), fontsize=7, frameon=False)
    fig.tight_layout(); b = io.BytesIO(); fig.savefig(b, format="png"); plt.close(fig); b.seek(0)
    return b


def chart_box(buf, h):
    t = Table([[Image(buf, width=CW * 0.86, height=h)]], colWidths=[CW])
    t.setStyle(TableStyle([("BOX", (0, 0), (-1, -1), 0.4, GRID), ("ALIGN", (0, 0), (-1, -1), "CENTER"),
                           ("TOPPADDING", (0, 0), (-1, -1), 6), ("BOTTOMPADDING", (0, 0), (-1, -1), 6)]))
    return t


DISCLAIMER = ("SAMPLE DOCUMENT: This is a generated test document for the Amanah P2P academic prototype. "
              "It was not issued by the Maldives Monetary Authority or any credit bureau. All names, numbers, "
              "institutions and accounts are fictional. It follows the section layout of a self-inquiry consumer "
              "credit report only so that document checks can be demonstrated and tested.")


def on_page(c, doc):
    c.saveState()
    c.setStrokeColor(colors.black); c.setLineWidth(0.8)
    c.rect(8 * mm, 22 * mm, W - 16 * mm, H - 30 * mm)
    # watermark
    c.setFillColor(colors.Color(0.75, 0.1, 0.1, alpha=0.10)); c.setFont("Helvetica-Bold", 22)
    c.translate(W / 2, H / 2); c.rotate(52)
    c.drawCentredString(0, 14, "SAMPLE — NOT ISSUED BY THE MALDIVES MONETARY AUTHORITY")
    c.drawCentredString(0, -18, "FOR TESTING ONLY")
    c.restoreState()
    c.saveState()
    st = ParagraphStyle("f", fontName="Helvetica", fontSize=6, leading=7.3)
    p = Paragraph(DISCLAIMER, st); w, h = p.wrap(W - 16 * mm, 20 * mm); p.drawOn(c, 8 * mm, 20 * mm - h - 1)
    c.restoreState()


class NumberedCanvas(pdfcanvas.Canvas):
    """Draws "Page n of N" once the page count is known (the sample script wrote "of 3"; a
    report with more accounts runs longer)."""

    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self._pages = []

    def showPage(self):
        self._pages.append(dict(self.__dict__))
        self._startPage()

    def save(self):
        total = len(self._pages)
        for state in self._pages:
            self.__dict__.update(state)
            self.saveState()
            self.setFont("Helvetica", 6.5)
            self.drawRightString(W - 9 * mm, 5 * mm, f"Page {self._pageNumber} of {total}")
            self.restoreState()
            super().showPage()
        super().save()


def _account_block(a, months):
    acc = Table([
        [P("{n}"), P(a.institution), P("MVR"), P(a.product), P(f"Reported on {_month_end(months[0])}", s_cellr)],
        [P(f"{a.account_no} | Active | Approved on {a.approved} | First Disbursement on {a.first_disbursement} | "
           f"Expiring on {a.expiring} | Last payment on {a.last_payment}"), "", "", "", ""],
    ], colWidths=[CW * .14, CW * .3, CW * .14, CW * .2, CW * .22])
    acc.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, GRID), ("SPAN", (0, 1), (-1, 1)), ("VALIGN", (0, 0), (-1, -1), "MIDDLE")]))
    g1h = ["Ownership Indicator", "Sanctioned Amount", "Repayment Type", "Number of Installment", "Installment Amount", "Security Coverage", "Guarantee Coverage"]
    g1v = ["Own", _money(a.sanctioned), "Monthly (due every month)", str(a.instalments), _money(a.instalment),
           "Full" if a.secured else "ND", "ND"]
    g2h = ["Asset Classification", "Total Outstanding Amount", "Amount Overdue", "Interest Outstanding", "Last Paid Amount", "Restructuring Date", "Reason for Restructuring"]
    g2v = [a.classification, _money(a.outstanding), _money(a.overdue) if a.overdue else "ND", "ND", _money(a.instalment),
           a.restructured_on or "ND", "Hardship" if a.restructured_on else "ND"]
    grid = boxed([[P(x, s_lab) for x in g1h], [P(x) for x in g1v], [P(x, s_lab) for x in g2h], [P(x) for x in g2v]],
                 [CW / 7] * 7, [(c, r) for c in range(7) for r in (0, 2)])
    ok = ParagraphStyle("ok", parent=s_cellc, textColor=colors.white, fontSize=5.5)
    dpd_rows = [[P("Days Past Due Last 24 Months", s_lab)] + [P(m, s_cellc) for m in months[:12]],
                [""] + [P(v, ok) for v in a.dpd[:12]],
                [""] + [P(m, s_cellc) for m in months[12:]],
                [""] + [P(v, ok) for v in a.dpd[12:]]]
    dpd = Table(dpd_rows, colWidths=[CW * .1] + [CW * .9 / 12] * 12)
    style = [("GRID", (1, 0), (-1, -1), 0.4, GRID), ("BOX", (0, 0), (-1, -1), 0.4, GRID),
             ("SPAN", (0, 0), (0, 3)), ("VALIGN", (0, 0), (0, 0), "TOP"), ("BACKGROUND", (0, 0), (0, 3), LAV),
             ("BACKGROUND", (1, 0), (-1, 0), LAV), ("BACKGROUND", (1, 2), (-1, 2), LAV),
             ("BACKGROUND", (1, 1), (-1, 1), GREEN), ("BACKGROUND", (1, 3), (-1, 3), GREEN)]
    for i, v in enumerate(a.dpd):
        band = _band(v)
        if band is not None:
            style.append(("BACKGROUND", (1 + i % 12, 1 if i < 12 else 3), (1 + i % 12, 1 if i < 12 else 3), band))
        elif v == "ND":
            style.append(("BACKGROUND", (1 + i % 12, 1 if i < 12 else 3), (1 + i % 12, 1 if i < 12 else 3), colors.HexColor("#9A9AAA")))
    dpd.setStyle(TableStyle(style))
    return acc, grid, dpd


def _list_or_nodata(title, header, rows):
    if not rows:
        return [KeepTogether(section(title) + [nodata()])]
    return [KeepTogether(section(title) + [boxed([[P(x, s_lab) for x in header]] + [[P(x) for x in r] for r in rows],
                                                 [CW / len(header)] * len(header), header_row=True)])]


def build(path, report=None):
    report = report or sample_report()
    months = report.months()
    target = io.BytesIO() if report.image_only else path
    doc = BaseDocTemplate(target, pagesize=A4, leftMargin=12 * mm, rightMargin=12 * mm, topMargin=12 * mm,
                          bottomMargin=24 * mm, title="SAMPLE Self Inquiry Consumer Credit Report",
                          author="Amanah P2P prototype (generated sample)")
    fr = Frame(doc.leftMargin, doc.bottomMargin, CW, H - doc.topMargin - doc.bottomMargin, id="f")
    doc.addPageTemplates([PageTemplate(id="p", frames=[fr], onPage=on_page)])
    E = []
    # header placeholder (no emblem)
    hb = Table([[P("<b>SAMPLE CREDIT REPORT</b><br/>Generated test document · not an official report",
                   ParagraphStyle("hb", fontName="Helvetica", fontSize=9, leading=12, textColor=colors.HexColor("#555566")))]],
               colWidths=[CW * 0.5], rowHeights=[16 * mm], hAlign="LEFT")
    hb.setStyle(TableStyle([("BOX", (0, 0), (-1, -1), 0.8, colors.HexColor("#9999AA")), ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
                            ("LEFTPADDING", (0, 0), (-1, -1), 8), ("BACKGROUND", (0, 0), (-1, -1), colors.HexColor("#F4F4F8"))]))
    E += [hb, Spacer(1, 4 * mm)]
    tt = Table([[P("SAMPLE · Self Inquiry Consumer Credit Report", s_title)]], colWidths=[CW], rowHeights=[8 * mm])
    tt.setStyle(TableStyle([("BACKGROUND", (0, 0), (-1, -1), NAVY), ("VALIGN", (0, 0), (-1, -1), "MIDDLE")]))
    E.append(tt)

    E += section("Report Details")
    E.append(kv_grid([("Report Number", report.report_number, "Report Generated On", report.generated)]))
    E += section("Subject Details")
    E.append(kv_grid([("Name", report.name, "Gender", report.gender),
                      ("Date of Birth", report.dob, "Nationality", report.nationality),
                      ("Marital Status", "ND", "Phone Number", "ND")]))
    E.append(boxed([[P("Address", s_lab), P(report.address)]], [CW * .25, CW * .75], [(0, 0)]))
    E.append(boxed([[P("ID Issuing Authority", ParagraphStyle("x", parent=s_lab, alignment=1)),
                     P("ID Value", ParagraphStyle("y", parent=s_lab, alignment=1))],
                    [P("Department of National Registration"), P(report.nid)]], [CW * .5] * 2, header_row=True))

    E += section("Credit Profile Overview")
    ov = overview(report)
    E.append(boxed([[P(a, s_lab), P(str(b), s_cellc)] for a, b in ov], [CW * .6, CW * .4], [(0, i) for i in range(len(ov))]))

    cols = ["Currency", "Number of Accounts", "Performing Facilities", "Non Performing Facilities", "Sanction Amount",
            "Outstanding Amount", "Amount Overdue"]
    for title, first, key in [("Credit Facilities Based on Institution Type", "Institution Type", "institution_type"),
                              ("Credit Facilities Based on Product Type", "Product Type", "product")]:
        E += section(title)
        rows = facility_rows(report, key)
        if rows:
            E.append(boxed([[P(c, s_lab) for c in [first] + cols]] +
                           [[P(r[0]), P(r[1]), P(r[2]), P(r[3]), P(r[4]), P(r[5], s_cellr), P(r[6], s_cellr), P(r[7], s_cellr)] for r in rows],
                           [CW / 8] * 8, header_row=True))
        else:
            E.append(nodata())

    E += section("Asset Classification (24 months)")
    E.append(chart_box(chart_bars(report), 58 * mm))
    E += section("Amount Overdue(Last 24 months)")
    E.append(chart_box(chart_line(report), 52 * mm))

    # ---- open accounts
    E += section("Credit Facility Details - Open Accounts")
    if not report.open_accounts:
        E.append(nodata())
    for n, a in enumerate(report.open_accounts, start=1):
        acc, grid, dpd = _account_block(a, months)
        acc._cellvalues[0][0] = P(str(n))
        E += [KeepTogether([acc, grid, Spacer(1, 1.5 * mm), dpd]), Spacer(1, 2 * mm)]

    for t in ["Joint Holder Details", "Guarantor Details", "Security Details"]:
        E += section(t); E.append(nodata())

    E += section("Credit Facility Details - Closed Accounts")
    hdr1 = ["S.No", "Institution Name", "Credit Facility Type", "Sanction Amount", "Max Value in Six months before Closure", "",
            "Asset Classification at Closure", "Date Closed", "Reason for Closure", "Status", "Written Off Amount / Reason"]
    hdr2 = ["", "", "", "", "Days Past Due", "Asset Classification", "", "", "", "", ""]
    if not report.closed_accounts:
        E.append(nodata())
    else:
        rows = [[str(n), c.institution, c.product, _money(c.sanctioned), "ND", "ND", c.classification, c.closed_on, "ND",
                 c.status, (_money(c.written_off) + " / Settlement") if c.written_off else "ND"]
                for n, c in enumerate(report.closed_accounts, start=1)]
        ct = Table([[P(x, ParagraphStyle("h", parent=s_lab, alignment=1)) for x in hdr1],
                    [P(x, ParagraphStyle("h2", parent=s_lab, alignment=1)) for x in hdr2]] +
                   [[P(x, s_cellc) for x in row] for row in rows],
                   colWidths=[CW * w for w in (.05, .12, .1, .08, .09, .1, .1, .1, .09, .07, .1)])
        ct.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, GRID), ("BACKGROUND", (0, 0), (-1, 1), LAV),
                                ("SPAN", (4, 0), (5, 0)), ("VALIGN", (0, 0), (-1, -1), "MIDDLE")] +
                               [("SPAN", (c, 0), (c, 1)) for c in (0, 1, 2, 3, 6, 7, 8, 9, 10)]))
        E.append(ct)

    for t in ["Credit Facilities Guaranteed by the Subject", "Alternate Data Source - Summary", "Telecom Account Details - Active",
              "Closed Telecom Accounts Summary (Last 24 Months)", "Insurance Account Details - Active",
              "Closed Insurance Accounts Summary (Last 24 Months)", "STO Accounts Details - Active",
              "Closed STO Accounts Summary (Last 24 Months)"]:
        E += [KeepTogether(section(t) + [nodata()])]
    E += _list_or_nodata("Suit Filed Details", ["S.No", "Institution Name", "Date Filed", "Suit Amount"],
                         [[str(n), s["institution"], s["filed_on"], _money(s["amount"])] for n, s in enumerate(report.suits, 1)])
    E += _list_or_nodata("Cheque Dishonor Details", ["S.No", "Institution Name", "Dishonor Date", "Cheque Amount"],
                         [[str(n), d["institution"], d["date"], _money(d["amount"])] for n, d in enumerate(report.dishonours, 1)])
    E += _list_or_nodata("Inquiry History(Last 12 months)", ["S.No", "Institution Name", "Inquiry Date", "Inquiry Purpose"],
                         [[str(n), q["institution"], q["date"], q.get("purpose", "Personal Loan")] for n, q in enumerate(report.inquiries, 1)])

    E += section("Employment History")
    eh = ["S.No", "Employment Type", "Designation", "Hiring Date", "Employer Name", "Own Business Name", "Own Business Registration No.", "Date Reported"]
    E.append(boxed([[P(x, s_lab) for x in eh],
                    [P(x) for x in ["1", "Employed", report.designation, "ND", report.employer, "ND", "ND", "31-Mar-2025"]]],
                   [CW / 8] * 8, header_row=True))
    E += section("Address History")
    E.append(boxed([[P(x, s_lab) for x in ["S.No.", "Address Type", "Address Details", "Date Reported"]],
                    [P(x) for x in ["1", "Permanent Address", report.address, "31-Dec-2022"]],
                    [P(x) for x in ["2", "Permanent Address", report.previous_address, "28-Feb-2019"]]],
                   [CW * .08, CW * .2, CW * .52, CW * .2], header_row=True))
    for t in ["Contacts History", "Dispute History"]:
        E += section(t); E.append(nodata())

    E += section("Legend")
    lg = Table([[P("CIR", s_lab), P("Credit Information Report"), P("S. No.", s_lab), P("Serial Number")],
                [P("DPD", s_lab), P("Days Past Due"), P("ND", s_lab), P("No Data")],
                [P("STO", s_lab), P("State Trading Organization"), P("", s_lab), P("No Overdue up to 59 days")],
                [P("", s_lab), P("Days Past Due between 60 to 89"), P("", s_lab), P("Days Past Due between 90 to 179")],
                [P("", s_lab), P("Days Past Due between 180 to 359"), P("", s_lab), P("Days Past Due more than 359")]],
               colWidths=[CW * .08, CW * .42, CW * .08, CW * .42])
    lg.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, GRID), ("BACKGROUND", (0, 0), (0, 1), LAV), ("BACKGROUND", (2, 0), (2, 1), LAV),
                            ("BACKGROUND", (2, 2), (2, 2), GREEN), ("BACKGROUND", (0, 3), (0, 3), BAND_60),
                            ("BACKGROUND", (2, 3), (2, 3), BAND_90), ("BACKGROUND", (0, 4), (0, 4), BAND_180),
                            ("BACKGROUND", (2, 4), (2, 4), BAND_360)]))
    E.append(lg)
    doc.build(E, canvasmaker=NumberedCanvas)
    if report.image_only:
        _rasterise(target.getvalue(), path)


def _rasterise(pdf_bytes, path):
    """The scanned variant: every page as a picture, so the PDF has no text layer at all."""
    import pypdfium2 as pdfium

    document = pdfium.PdfDocument(pdf_bytes)
    c = pdfcanvas.Canvas(path, pagesize=A4)
    for page in document:
        image = page.render(scale=1.5).to_pil()
        buffer = io.BytesIO()
        image.save(buffer, format="PNG")
        buffer.seek(0)
        from reportlab.lib.utils import ImageReader

        c.drawImage(ImageReader(buffer), 0, 0, width=W, height=H)
        c.showPage()
    c.save()


# ---------------- helpers ----------------

def _date(value):
    if isinstance(value, date):
        return value
    for fmt in (DATE_FORMAT, "%Y-%m-%d"):
        try:
            return datetime.strptime(value, fmt).date()
        except ValueError:
            continue
    raise ValueError(f"Not a date: {value!r} (use DD-Mon-YYYY or YYYY-MM-DD)")


def _fmt(d):
    return d.strftime(DATE_FORMAT)


def _money(n):
    return f"{n:,}"


def _days(v):
    return int(v) if isinstance(v, str) and v.isdigit() else (v if isinstance(v, int) else 0)


def _band(v):
    d = _days(v)
    if d >= 360:
        return BAND_360
    if d >= 180:
        return BAND_180
    if d >= 90:
        return BAND_90
    if d >= 60:
        return BAND_60
    return None


def _month_end(label):
    first = datetime.strptime(label, "%b %y").date()
    nxt = date(first.year + (first.month == 12), first.month % 12 + 1, 1)
    return _fmt(nxt - timedelta(days=1))


def report_from_json(data):
    """A Report from a JSON object with the dataclass field names (for tests and --spec)."""
    data = dict(data)
    data["open_accounts"] = [OpenAccount(**a) for a in data.get("open_accounts", [])]
    data["closed_accounts"] = [ClosedAccount(**a) for a in data.get("closed_accounts", [])]
    return Report(**data)


def main(argv=None):
    parser = argparse.ArgumentParser(description="Generate a SAMPLE credit report (dummy data only).")
    parser.add_argument("--out", required=True, help="Where to write the PDF, or - for stdout")
    parser.add_argument("--name", default="AMINATH SHIFANA IBRAHIM")
    parser.add_argument("--dob", default="14-Mar-1988", help="DD-Mon-YYYY or YYYY-MM-DD")
    parser.add_argument("--nid", default="A999123", help="A99xxxx")
    parser.add_argument("--report-date", default=None, help="DD-Mon-YYYY or YYYY-MM-DD (default today)")
    parser.add_argument("--report-number", default=None)
    parser.add_argument("--gender", default="Female")
    parser.add_argument("--accounts", type=int, default=1, help="Open loans (0 or more)")
    parser.add_argument("--monthly-repayments", type=int, default=None, help="The open loans' instalments in total, MVR a month")
    parser.add_argument("--variant", default="clean", choices=VARIANTS)
    parser.add_argument("--spec", default=None, help="A JSON file with the whole report (overrides the options above)")
    parser.add_argument("--sample", action="store_true", help="The committed sample's data exactly")
    args = parser.parse_args(argv)

    if not args.nid.startswith("A99"):
        parser.error("Use a fictional ID in the A99xxxx range.")
    if args.sample:
        report = sample_report()
    elif args.spec:
        with open(args.spec) as f:
            report = report_from_json(json.load(f))
    else:
        report = build_report(args.name, args.dob, args.nid, args.report_date or date.today(), args.accounts,
                              args.monthly_repayments, args.report_number, args.gender)
    report = apply_variant(report, args.variant)
    summary = json.dumps({"out": args.out, "variant": args.variant, "report_number": report.report_number,
                          "generated": report.generated, "open_accounts": len(report.open_accounts)})
    if args.out == "-":
        # The PDF on stdout and the summary on stderr, for the web app's demo tools.
        pdf = io.BytesIO()
        build(pdf, report)
        sys.stdout.buffer.write(pdf.getvalue())
        sys.stdout.flush()
        print(summary, file=sys.stderr)
    else:
        build(args.out, report)
        print(summary)
    return 0


if __name__ == "__main__":
    sys.exit(main())

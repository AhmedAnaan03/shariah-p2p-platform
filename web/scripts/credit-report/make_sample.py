"""Generate a clearly-marked SAMPLE consumer credit report (dummy data) that follows
the section layout of a Maldivian self-inquiry consumer credit report.
Not an MMA document: no emblem, sample watermark on every page, fictional data."""
import io
from datetime import date
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
from reportlab.lib.pagesizes import A4
from reportlab.lib import colors
from reportlab.lib.units import mm
from reportlab.lib.styles import ParagraphStyle
from reportlab.platypus import (BaseDocTemplate, Frame, PageTemplate, Paragraph, Table,
                                TableStyle, Spacer, Image, KeepTogether)

NAVY = colors.HexColor("#1F3F73")
LAV = colors.HexColor("#E3E3F6")
GRID = colors.HexColor("#A9A9B8")
GREEN = colors.HexColor("#0A8A0A")
W, H = A4
CW = W - 24 * mm  # content width

s_small = ParagraphStyle("s", fontName="Helvetica", fontSize=6.6, leading=8)
s_lab = ParagraphStyle("l", parent=s_small, fontName="Helvetica-Bold", textColor=colors.HexColor("#333344"))
s_cell = ParagraphStyle("c", parent=s_small)
s_cellc = ParagraphStyle("cc", parent=s_small, alignment=1)
s_cellr = ParagraphStyle("cr", parent=s_small, alignment=2)
s_sec = ParagraphStyle("sec", fontName="Helvetica-Bold", fontSize=9, textColor=colors.white, leading=11)
s_title = ParagraphStyle("t", fontName="Helvetica-Bold", fontSize=12, textColor=colors.white, alignment=1, leading=15)

# ---------------- dummy data ----------------
D = dict(
    report_number="W-0000999001/2026", generated="05-Dec-2026",
    name="AMINATH SHIFANA IBRAHIM", gender="Female", dob="14-Mar-1988",
    nationality="Maldives", marital="ND", phone="ND",
    address="SAMPLE HOUSE   HULHUMALE   KAAFU   MALDIVES", nid="A999123",
)
months = ["Nov 26", "Oct 26", "Sep 26", "Aug 26", "Jul 26", "Jun 26", "May 26", "Apr 26", "Mar 26", "Feb 26", "Jan 26", "Dec 25",
          "Nov 25", "Oct 25", "Sep 25", "Aug 25", "Jul 25", "Jun 25", "May 25", "Apr 25", "Mar 25", "Feb 25", "Jan 25", "Dec 24"]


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


def chart_bars():
    fig, ax = plt.subplots(figsize=(7.2, 2.4), dpi=200)
    xs = [m.replace(" ", "-") for m in months]
    ax.bar(xs, [100] * 24, color="#0A8A0A", width=0.8, label="Pass")
    ax.set_ylim(0, 100); ax.set_ylabel("Percentage", fontsize=7)
    ax.tick_params(axis="x", rotation=50, labelsize=6); ax.tick_params(axis="y", labelsize=6)
    ax.legend(loc="upper center", bbox_to_anchor=(0.5, -0.32), fontsize=7, frameon=False)
    for s in ("top", "right"): ax.spines[s].set_visible(False)
    fig.tight_layout(); b = io.BytesIO(); fig.savefig(b, format="png"); plt.close(fig); b.seek(0)
    return b


def chart_line():
    fig, ax = plt.subplots(figsize=(7.2, 2.2), dpi=200)
    xs = [m.replace(" ", "-") for m in months]
    ax.plot(xs, [0] * 24, linestyle="--", color="#333333", linewidth=0.8)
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
    c.setFont("Helvetica", 6.5); c.drawRightString(W - 9 * mm, 5 * mm, f"Page {doc.page} of 3")
    c.restoreState()


def build(path):
    doc = BaseDocTemplate(path, pagesize=A4, leftMargin=12 * mm, rightMargin=12 * mm, topMargin=12 * mm,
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
    E.append(kv_grid([("Report Number", D["report_number"], "Report Generated On", D["generated"])]))
    E += section("Subject Details")
    E.append(kv_grid([("Name", D["name"], "Gender", D["gender"]),
                      ("Date of Birth", D["dob"], "Nationality", D["nationality"]),
                      ("Marital Status", D["marital"], "Phone Number", D["phone"])]))
    E.append(boxed([[P("Address", s_lab), P(D["address"])]], [CW * .25, CW * .75], [(0, 0)]))
    E.append(boxed([[P("ID Issuing Authority", ParagraphStyle("x", parent=s_lab, alignment=1)),
                     P("ID Value", ParagraphStyle("y", parent=s_lab, alignment=1))],
                    [P("Department of National Registration"), P(D["nid"])]], [CW * .5] * 2, header_row=True))

    E += section("Credit Profile Overview")
    ov = [("Total Number of Performing Credit Facilities", 1), ("Total Number of Non Performing Credit Facilities", 0),
          ("Maximum number of days overdue in the last 12 months", 0), ("Maximum Number of Facilities Overdue in last 12 months", 0),
          ("Number of Secured Open Accounts", 0), ("Number of Unsecured Open Accounts", 1), ("Number of Suits Filed", 0),
          ("Number of Cheque Dishonors", 0), ("Number of Guaranteed Loans", 0), ("Number of Inquiries in last 6 months", 0)]
    E.append(boxed([[P(a, s_lab), P(str(b), s_cellc)] for a, b in ov], [CW * .6, CW * .4], [(0, i) for i in range(len(ov))]))

    cols = ["Currency", "Number of Accounts", "Performing Facilities", "Non Performing Facilities", "Sanction Amount",
            "Outstanding Amount", "Amount Overdue"]
    for title, first, val in [("Credit Facilities Based on Institution Type", "Institution Type", "Banks"),
                              ("Credit Facilities Based on Product Type", "Product Type", "Personal Loan")]:
        E += section(title)
        E.append(boxed([[P(c, s_lab) for c in [first] + cols],
                        [P(val), P("MVR"), P("1"), P("1"), P("0"), P("120,000", s_cellr), P("58,400", s_cellr), P("ND", s_cellr)]],
                       [CW / 8] * 8, header_row=True))

    E += section("Asset Classification (24 months)")
    E.append(chart_box(chart_bars(), 58 * mm))
    E += section("Amount Overdue(Last 24 months)")
    E.append(chart_box(chart_line(), 52 * mm))

    # ---- open accounts
    E += section("Credit Facility Details - Open Accounts")
    acc = Table([
        [P("1"), P("SAMPLE BANK PLC - MAIN BRANCH"), P("MVR"), P("Personal Loan"), P("Reported on 30-Nov-2026", s_cellr)],
        [P("SMPL-0000-0001 | Active | Approved on 12-Mar-2024 | First Disbursement on 15-Mar-2024 | Expiring on 15-Feb-2028 | Last payment on 15-Nov-2026"), "", "", "", ""],
    ], colWidths=[CW * .14, CW * .3, CW * .14, CW * .2, CW * .22])
    acc.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, GRID), ("SPAN", (0, 1), (-1, 1)), ("VALIGN", (0, 0), (-1, -1), "MIDDLE")]))
    g1h = ["Ownership Indicator", "Sanctioned Amount", "Repayment Type", "Number of Installment", "Installment Amount", "Security Coverage", "Guarantee Coverage"]
    g1v = ["Own", "120,000", "Monthly (due every month)", "48", "3,050", "ND", "ND"]
    g2h = ["Asset Classification", "Total Outstanding Amount", "Amount Overdue", "Interest Outstanding", "Last Paid Amount", "Restructuring Date", "Reason for Restructuring"]
    g2v = ["Pass", "58,400", "ND", "ND", "3,050", "ND", "ND"]
    grid = boxed([[P(x, s_lab) for x in g1h], [P(x) for x in g1v], [P(x, s_lab) for x in g2h], [P(x) for x in g2v]],
                 [CW / 7] * 7, [(c, r) for c in range(7) for r in (0, 2)])
    ok = ParagraphStyle("ok", parent=s_cellc, textColor=colors.white, fontSize=5.5)
    dpd_rows = [[P("Days Past Due Last 24 Months", s_lab)] + [P(m, s_cellc) for m in months[:12]],
                [""] + [P("OK", ok)] * 12,
                [""] + [P(m, s_cellc) for m in months[12:]],
                [""] + [P("OK", ok)] * 12]
    dpd = Table(dpd_rows, colWidths=[CW * .1] + [CW * .9 / 12] * 12)
    dpd.setStyle(TableStyle([("GRID", (1, 0), (-1, -1), 0.4, GRID), ("BOX", (0, 0), (-1, -1), 0.4, GRID),
                             ("SPAN", (0, 0), (0, 3)), ("VALIGN", (0, 0), (0, 0), "TOP"), ("BACKGROUND", (0, 0), (0, 3), LAV),
                             ("BACKGROUND", (1, 0), (-1, 0), LAV), ("BACKGROUND", (1, 2), (-1, 2), LAV),
                             ("BACKGROUND", (1, 1), (-1, 1), GREEN), ("BACKGROUND", (1, 3), (-1, 3), GREEN)]))
    E += [KeepTogether([acc, grid, Spacer(1, 1.5 * mm), dpd])]

    for t in ["Joint Holder Details", "Guarantor Details", "Security Details"]:
        E += section(t); E.append(nodata())

    E += section("Credit Facility Details - Closed Accounts")
    hdr1 = ["S.No", "Institution Name", "Credit Facility Type", "Sanction Amount", "Max Value in Six months before Closure", "",
            "Asset Classification at Closure", "Date Closed", "Reason for Closure", "Status", "Written Off Amount / Reason"]
    hdr2 = ["", "", "", "", "Days Past Due", "Asset Classification", "", "", "", "", ""]
    row = ["1", "EXAMPLE FINANCE LTD", "Vehicle Loan", "85,000", "ND", "ND", "Pass", "14-Mar-2024", "ND", "Closed", "ND"]
    ct = Table([[P(x, ParagraphStyle("h", parent=s_lab, alignment=1)) for x in hdr1],
                [P(x, ParagraphStyle("h2", parent=s_lab, alignment=1)) for x in hdr2],
                [P(x, s_cellc) for x in row]], colWidths=[CW * w for w in (.05, .12, .1, .08, .09, .1, .1, .1, .09, .07, .1)])
    ct.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, GRID), ("BACKGROUND", (0, 0), (-1, 1), LAV),
                            ("SPAN", (4, 0), (5, 0)), ("VALIGN", (0, 0), (-1, -1), "MIDDLE")] +
                           [("SPAN", (c, 0), (c, 1)) for c in (0, 1, 2, 3, 6, 7, 8, 9, 10)]))
    E.append(ct)

    for t in ["Credit Facilities Guaranteed by the Subject", "Alternate Data Source - Summary", "Telecom Account Details - Active",
              "Closed Telecom Accounts Summary (Last 24 Months)", "Insurance Account Details - Active",
              "Closed Insurance Accounts Summary (Last 24 Months)", "STO Accounts Details - Active",
              "Closed STO Accounts Summary (Last 24 Months)", "Suit Filed Details", "Cheque Dishonor Details",
              "Inquiry History(Last 12 months)"]:
        E += [KeepTogether(section(t) + [nodata()])]

    E += section("Employment History")
    eh = ["S.No", "Employment Type", "Designation", "Hiring Date", "Employer Name", "Own Business Name", "Own Business Registration No.", "Date Reported"]
    E.append(boxed([[P(x, s_lab) for x in eh],
                    [P(x) for x in ["1", "Employed", "Accountant", "ND", "EXAMPLE TRADING PVT LTD", "ND", "ND", "31-Mar-2025"]]],
                   [CW / 8] * 8, header_row=True))
    E += section("Address History")
    E.append(boxed([[P(x, s_lab) for x in ["S.No.", "Address Type", "Address Details", "Date Reported"]],
                    [P(x) for x in ["1", "Permanent Address", D["address"], "31-Dec-2022"]],
                    [P(x) for x in ["2", "Permanent Address", "SAMPLE HOUSE   MAAFANNU   MALE'   MALDIVES", "28-Feb-2019"]]],
                   [CW * .08, CW * .2, CW * .52, CW * .2], header_row=True))
    for t in ["Contacts History", "Dispute History"]:
        E += section(t); E.append(nodata())

    E += section("Legend")
    band = lambda col, txt: [P("", s_small), P(txt)]
    lg = Table([[P("CIR", s_lab), P("Credit Information Report"), P("S. No.", s_lab), P("Serial Number")],
                [P("DPD", s_lab), P("Days Past Due"), P("ND", s_lab), P("No Data")],
                [P("STO", s_lab), P("State Trading Organization"), P("", s_lab), P("No Overdue up to 59 days")],
                [P("", s_lab), P("Days Past Due between 60 to 89"), P("", s_lab), P("Days Past Due between 90 to 179")],
                [P("", s_lab), P("Days Past Due between 180 to 359"), P("", s_lab), P("Days Past Due more than 359")]],
               colWidths=[CW * .08, CW * .42, CW * .08, CW * .42])
    lg.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, GRID), ("BACKGROUND", (0, 0), (0, 1), LAV), ("BACKGROUND", (2, 0), (2, 1), LAV),
                            ("BACKGROUND", (2, 2), (2, 2), GREEN), ("BACKGROUND", (0, 3), (0, 3), colors.HexColor("#F2D21B")),
                            ("BACKGROUND", (2, 3), (2, 3), colors.HexColor("#F08C1E")), ("BACKGROUND", (0, 4), (0, 4), colors.HexColor("#D9341C")),
                            ("BACKGROUND", (2, 4), (2, 4), colors.HexColor("#7A0F0F"))]))
    E.append(lg)
    doc.build(E)


if __name__ == "__main__":
    build("/home/claude/sample/SAMPLE-credit-report-clean.pdf")
    print("ok")

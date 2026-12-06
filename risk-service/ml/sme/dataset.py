"""SBA dataset rules for the business-loan model (PB-66).

One place for every decision about the US Small Business Administration data, the way
`ml/dataset.py` is for LendingClub:

- which loans are in the modelling population, and what counts as a default;
- how raw columns become features, and the three feature sets the run compares:
  "existing" (what our SME form already collects), "deployable" (adds two new form fields:
  number of employees and franchise) and "full" (a benchmark adding what the platform can't
  or won't collect);
- the NAICS-to-sector table (`naics_sectors.csv`) that turns a US industry code into one of
  our 15 SME sectors;
- why every one of the 27 raw columns is used or not, including the finding that drives the
  whole design: **the `Term` column leaks the outcome** (`term_leak`).

The data is described in `risk-service/DATA-SBA.md`; the decisions are in docs/decisions.md.
"""

import re
from functools import lru_cache
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.metrics import roc_auc_score

from ml.dataset import SME_CATEGORICAL_FEATURES, Feature

ROOT = Path(__file__).resolve().parents[2]
CSV = ROOT / "data" / "sba" / "SBAnational.csv"
SECTOR_TABLE = Path(__file__).with_name("naics_sectors.csv")

RAW_COLUMNS = (
    "LoanNr_ChkDgt", "Name", "City", "State", "Zip", "Bank", "BankState", "NAICS", "ApprovalDate",
    "ApprovalFY", "Term", "NoEmp", "NewExist", "CreateJob", "RetainedJob", "FranchiseCode",
    "UrbanRural", "RevLineCr", "LowDoc", "ChgOffDate", "DisbursementDate", "DisbursementGross",
    "BalanceGross", "MIS_Status", "ChgOffPrinGr", "GrAppv", "SBA_Appv",
)


def read_raw(path=CSV, columns=None):
    """The CSV as text columns, blanks as missing. Every parse happens in the helpers below."""
    path = Path(path)
    if not path.exists():
        raise SystemExit(f"{path} is missing. Download the SBA dataset first (see risk-service/DATA-SBA.md).")
    return pd.read_csv(
        path, dtype=str, usecols=list(columns) if columns else None, keep_default_na=False, na_values=[""],
    )


# ---------------------------------------------------------------------------------------
# Parsing helpers (each returns NaN for blank or invalid input instead of failing)
# ---------------------------------------------------------------------------------------


def money(values):
    """'$60,000.00 ' -> 60000.0."""
    text = pd.Series(values, dtype="string").str.replace(r"[$,\s]", "", regex=True)
    return pd.to_numeric(text, errors="coerce").astype("float64")


def number(values):
    """'84' -> 84.0; blank or text -> NaN."""
    return pd.to_numeric(pd.Series(values, dtype="string"), errors="coerce").astype("float64")


def approval_year(values):
    """The SBA fiscal year of approval, '2004' -> 2004.0. One row reads '1976A'; it keeps 1976."""
    return number(pd.Series(values, dtype="string").str.extract(r"(\d{4})", expand=False))


# ---------------------------------------------------------------------------------------
# Label and population
# ---------------------------------------------------------------------------------------

# "P I F" is paid in full, "CHGOFF" charged off (the lender wrote the remaining balance off).
# 1,997 loans have no status; they have no outcome and are dropped.
OUTCOME_LABELS = {"P I F": 0, "CHGOFF": 1}


def default_label(status):
    """1 = charged off, 0 = paid in full, <NA> = no outcome."""
    return pd.Series(status, dtype="string").map(OUTCOME_LABELS).astype("Int8")


# Approval years in the modelling population. NAICS codes are missing for about half the
# loans before FY2001 and urban/rural is undefined for nearly all of them before FY2000, so in
# earlier years a missing value would simply encode the era. 84 months, the commonest term,
# had ended by August 2014 (the latest date in the file) for loans approved up to FY2007.
FIRST_YEAR, LAST_YEAR = 2001, 2007

# FY2001-2005 hold the development set and the primary holdout (a stratified random 20% of
# them). FY2006-2007 are an out-of-time stress test, scored once after the primary holdout.
DEVELOPMENT_YEARS = (2001, 2002, 2003, 2004, 2005)
STRESS_YEARS = (2006, 2007)

# Revolving lines of credit (RevLineCr = "Y") are a different product from the fixed
# financing the platform offers, and their default rate within each year matches other loans,
# so leaving them out shifts nothing. "N" and "0" both mean not revolving ("0" is used until
# FY2009, "N" after); every other code ("T" and stray characters) is undocumented and dropped.
NON_REVOLVING = frozenset({"N", "0"})


def modelling_population(raw):
    """Rows the model learns from, with `default` (0/1) and `approval_year` columns.

    Kept: loans with an outcome, approved FY2001-2007, that are not revolving lines of credit.
    There is deliberately **no filter on Term**: the term recorded for a charged-off loan is
    not its original term (see `term_leak`), so any cut on it would select on the outcome.
    """
    label = default_label(raw["MIS_Status"].to_numpy())
    label.index = raw.index
    year = approval_year(raw["ApprovalFY"].to_numpy())
    year.index = raw.index
    keep = (
        label.notna()
        & year.between(FIRST_YEAR, LAST_YEAR)
        & raw["RevLineCr"].isin(NON_REVOLVING)
    )
    out = raw.loc[keep].copy()
    out["default"] = label[keep].astype("int8")
    out["approval_year"] = year[keep].astype("int16")
    return out


# ---------------------------------------------------------------------------------------
# Features
# ---------------------------------------------------------------------------------------

# Our SME sectors (web/app/Models/BorrowerProfile.php, BorrowerProfile::SECTORS). A test reads
# the PHP file and checks the two lists agree.
PLATFORM_SECTORS = (
    "agriculture", "alcohol_tobacco", "construction", "conventional_finance", "education", "fisheries",
    "food_and_beverage", "gambling_adult_entertainment", "health", "manufacturing", "retail",
    "technology", "tourism", "transport", "other_services",
)

# Fixed conversion of a request's MVR amount into the US dollars the model was trained on.
# Source: the Maldives Monetary Authority's official mid-rate, MVR 15.42 per US dollar, in force
# since April 2011. A fixed rate keeps a request's score from moving with a currency it is
# not priced in. Two caveats (docs/decisions.md): the training amounts are nominal 2001-07
# dollars, and the platform's smallest requests (MVR 10,000 = USD 649) are below any loan in
# the training data, so the training-range check flags them.
MVR_PER_USD = 15.42

# The SBA counts a business as new when it has been operating for two years or less, so a
# platform SME with years_operating of 0, 1 or 2 is "new".
NEW_BUSINESS_MAX_YEARS = 2


@lru_cache(maxsize=1)
def sector_table():
    """`naics_sectors.csv` as {NAICS prefix: sector}. The longest matching prefix wins."""
    table = pd.read_csv(SECTOR_TABLE, dtype=str)
    unknown = set(table["sector"]) - set(PLATFORM_SECTORS)
    if unknown:
        raise ValueError(f"naics_sectors.csv names sectors the platform does not have: {sorted(unknown)}")
    return dict(zip(table["naics_prefix"], table["sector"]))


def sector_for(code):
    """One NAICS code -> our sector, or None when the code is missing ('0') or unmatched."""
    if code is None or code is pd.NA or not re.fullmatch(r"\d{2,6}", str(code)) or str(code) == "0":
        return None
    table = sector_table()
    for length in range(len(str(code)), 1, -1):
        sector = table.get(str(code)[:length])
        if sector:
            return sector
    return None


def naics_to_sector(codes):
    """NAICS codes -> our 15 sectors (pandas strings, <NA> when missing or unmatched)."""
    codes = pd.Series(codes, dtype="string")
    mapping = {code: sector_for(code) for code in codes.dropna().unique()}
    return codes.map(mapping).astype("string")


# The 2-digit NAICS sectors, with the ranges the classification itself treats as one sector.
NAICS_GROUPS = {"32": "31-33", "33": "31-33", "31": "31-33", "45": "44-45", "44": "44-45", "48": "48-49", "49": "48-49"}


def naics_group(codes):
    """NAICS code -> its 2-digit sector, e.g. '451120' -> '44-45'. Missing ('0') -> <NA>."""
    two = pd.Series(codes, dtype="string").str.extract(r"^([1-9]\d)", expand=False)
    return two.map(lambda v: NAICS_GROUPS.get(v, v) if isinstance(v, str) else pd.NA).astype("string")


def new_business(values):
    """NewExist: 2 (new) -> 1.0, 1 (existing) -> 0.0; 0 or blank (undefined) -> NaN."""
    return pd.Series(values, dtype="string").map({"1": 0.0, "2": 1.0}).astype("float64")


def franchise(values):
    """FranchiseCode: 0 or 1 means no franchise -> 0.0; any other code -> 1.0; blank -> NaN."""
    code = number(values)
    return code.where(code.isna(), (~code.isin([0, 1])).astype("float64"))


def urban(values):
    """UrbanRural: 1 (urban) -> 1.0, 2 (rural) -> 0.0, 0 (undefined) or blank -> NaN."""
    return pd.Series(values, dtype="string").map({"1": 1.0, "2": 0.0}).astype("float64")


EXISTING = "existing"  # the platform already collects it
NEW_FIELD = "deployable"  # needs one new field on the SME form
BENCHMARK = "benchmark"  # the platform can't or won't collect it: the full set only

FEATURES = (
    Feature(
        "sector", "business", EXISTING, ("NAICS",),
        "One of our 15 SME sectors, mapped from the NAICS industry code by naics_sectors.csv.",
        "Yes: the SME profile's sector. Fisheries has only 257 loans in FY2001-2005 and US "
        "accommodation is hotels and motels, not resorts, so the two sectors that matter most in the "
        "Maldives are the ones the data knows least about (docs/model-transfer.md).",
        "yes",
    ),
    Feature(
        "new_business", "business", EXISTING, ("NewExist",),
        "1 when the business has been operating for two years or less (the SBA's definition), else 0.",
        "Yes: derived from the SME profile's years_operating (0, 1 or 2 is new).",
        "yes",
    ),
    Feature(
        "amount_usd", "application", EXISTING, ("GrAppv",),
        "Amount approved, in US dollars. The platform converts its MVR amount at MVR 15.42 per USD.",
        "Yes: the request's amount / 15.42. Nominal 2001-07 dollars, and requests under about "
        "MVR 62,000 are below every training loan.",
        "yes",
    ),
    Feature(
        "employees", "business", NEW_FIELD, ("NoEmp",),
        "Number of people employed by the business.",
        "New field on the SME form: number of employees.",
        "new field",
    ),
    Feature(
        "franchise", "business", NEW_FIELD, ("FranchiseCode",),
        "1 when the business is a franchise, else 0.",
        "New field on the SME form: is the business a franchise (yes/no)?",
        "new field",
    ),
    Feature(
        "urban", "location", BENCHMARK, ("UrbanRural",),
        "1 for an urban business, 0 for rural; undefined is missing.",
        "Could be derived from the SME's island (Malé or a city council against an atoll island), "
        "but left out of the deployable set: it is weak, the US direction may not transfer, and it "
        "brings back the location proxy PB-12 removed. Benchmark only.",
        "not used",
    ),
    Feature(
        "naics_sector", "business", BENCHMARK, ("NAICS",),
        "The 2-digit NAICS sector (20 groups), finer than our 15.",
        "No: our form has the 15 platform sectors. Measures what the coarser mapping costs.",
        "no",
    ),
    Feature(
        "jobs_created", "application", BENCHMARK, ("CreateJob",),
        "Jobs the business expects the loan to create (an SBA application field).",
        "No: not on our form.",
        "no",
    ),
    Feature(
        "jobs_retained", "application", BENCHMARK, ("RetainedJob",),
        "Existing jobs the business expects the loan to keep (an SBA application field).",
        "No: not on our form.",
        "no",
    ),
)

FEATURE_SETS = {
    "existing": tuple(f.name for f in FEATURES if f.tier == EXISTING),
    "deployable": tuple(f.name for f in FEATURES if f.tier in {EXISTING, NEW_FIELD}),
    "full": tuple(f.name for f in FEATURES),
}
FEATURE_SET_ORDER = ("existing", "deployable", "full")
# `full` is a benchmark only: it needs fields the platform can't collect (or chose not to).
PRODUCTION_FEATURE_SETS = ("existing", "deployable")
CATEGORICAL_FEATURES = SME_CATEGORICAL_FEATURES
FULL_FEATURES = FEATURE_SETS["full"]


def build_features(df):
    """Raw SBA columns -> every candidate feature (the full set)."""
    out = pd.DataFrame(
        {
            "sector": naics_to_sector(df["NAICS"].to_numpy()),
            "new_business": new_business(df["NewExist"].to_numpy()),
            "amount_usd": money(df["GrAppv"].to_numpy()),
            "employees": number(df["NoEmp"].to_numpy()),
            "franchise": franchise(df["FranchiseCode"].to_numpy()),
            "urban": urban(df["UrbanRural"].to_numpy()),
            "naics_sector": naics_group(df["NAICS"].to_numpy()),
            "jobs_created": number(df["CreateJob"].to_numpy()),
            "jobs_retained": number(df["RetainedJob"].to_numpy()),
        }
    )
    out.index = df.index
    return out[list(FULL_FEATURES)]


# ---------------------------------------------------------------------------------------
# Our platform's SME requests -> the same features (used by PB-67)
# ---------------------------------------------------------------------------------------

# The fields an SME request must supply. `sector` and `years_operating` are the verified
# profile's (snapshotted on campaign_business_details), `amount_requested` is the request's,
# in MVR; `employees` and `is_franchise` are the two new form fields PB-67 adds.
PLATFORM_FIELDS = ("sector", "years_operating", "amount_requested", "employees", "is_franchise")


def platform_features(applications, feature_set="deployable"):
    """Model features for our SME requests (dicts with the fields in PLATFORM_FIELDS).

    An unknown sector becomes <NA>, which the model scores as "unknown", as it would a loan
    whose NAICS code was missing. The benchmark set can't be built: the platform has no
    values for its extra fields.
    """
    if feature_set not in PRODUCTION_FEATURE_SETS:
        raise ValueError(f"the {feature_set!r} set can't be built from a platform request")
    apps = pd.DataFrame(list(applications))
    years = pd.Series(apps["years_operating"], dtype="float64")
    sector = pd.Series(apps["sector"], dtype="string")
    out = pd.DataFrame(
        {
            "sector": sector.where(sector.isin(PLATFORM_SECTORS)).astype("string"),
            "new_business": (years <= NEW_BUSINESS_MAX_YEARS).astype("float64").where(years.notna()),
            "amount_usd": pd.Series(apps["amount_requested"], dtype="float64") / MVR_PER_USD,
        }
    )
    if feature_set == "deployable":
        out["employees"] = pd.Series(apps["employees"], dtype="float64")
        flag = apps["is_franchise"]
        out["franchise"] = flag.map(lambda v: np.nan if pd.isna(v) else float(bool(v))).astype("float64")
    return out[list(FEATURE_SETS[feature_set])]


# ---------------------------------------------------------------------------------------
# Every raw column, and why it is (or is not) used
# ---------------------------------------------------------------------------------------

ROLE_REASONS = {
    "feature": "Used to build a feature (see FEATURES).",
    "target": "The loan outcome; becomes the label.",
    "population_filter": "Only used to choose the modelling population or the split.",
    "identifier": "Identifies the loan or the borrower; no meaning for risk.",
    "outcome_leak": "Only exists, or only takes its value, once the loan has been charged off or repaid.",
    "after_scoring": "Only known after the loan was approved; our platform scores before funding.",
    "lender": "Describes the lender, not the borrower.",
    "lender_risk_output": "The SBA's own decision on the loan, made with information we don't see. Learning it would copy that decision.",
    "protected_or_proxy": "US location; can stand in for protected characteristics. Left out for fairness, as in PB-12.",
    "era_proxy": "Coded differently from one year to the next, so it tells the model the year rather than anything about the borrower.",
}

COLUMN_ROLES = {
    "NAICS": "feature", "NoEmp": "feature", "NewExist": "feature", "FranchiseCode": "feature",
    "UrbanRural": "feature", "GrAppv": "feature", "CreateJob": "feature", "RetainedJob": "feature",
    "MIS_Status": "target",
    "ApprovalFY": "population_filter", "ApprovalDate": "population_filter", "RevLineCr": "population_filter",
    "LoanNr_ChkDgt": "identifier", "Name": "identifier",
    "Term": "outcome_leak", "ChgOffDate": "outcome_leak", "ChgOffPrinGr": "outcome_leak", "BalanceGross": "outcome_leak",
    "DisbursementDate": "after_scoring", "DisbursementGross": "after_scoring",
    "Bank": "lender", "BankState": "lender",
    "SBA_Appv": "lender_risk_output",
    "City": "protected_or_proxy", "State": "protected_or_proxy", "Zip": "protected_or_proxy",
    "LowDoc": "era_proxy",
}

COLUMN_NOTES = {
    "Term": (
        "The recorded term of a charged-off loan is not its original term: a standard term "
        "(12, 36, 60, 84, 120, 240 months...) defaults 3.5% of the time and any other term 67%, a "
        "'non-standard term' flag alone scores AUC 0.87, and 240- and 300-month loans show almost "
        "no defaults even through 2008. Not a feature, and not a filter either (see term_leak)."
    ),
    "ChgOffDate": "The date the loan was charged off: filled in for 157,511 of the 157,558 charged-off loans.",
    "ChgOffPrinGr": "The amount written off; above zero almost exactly when the loan was charged off.",
    "BalanceGross": "Outstanding balance at the data snapshot; zero for all but 14 loans.",
    "DisbursementGross": "Paid out after approval, and different from GrAppv for 31% of loans.",
    "SBA_Appv": "The SBA guarantee, decided after the bank's own assessment.",
    "LowDoc": "The reduced-paperwork programme: 'Y' for half the FY1995 loans and none from FY2006.",
    "RevLineCr": "Revolving lines (Y) and undocumented codes (T, others) are left out; N and 0 kept. Not a feature: '0' disappears in FY2010, so as a feature it would encode the year.",
    "ApprovalFY": "Chooses FY2001-2007 and splits development from the stress test. As a feature it would encode the economy of that year.",
    "ApprovalDate": "Redundant with ApprovalFY for the population; never a feature.",
    "UrbanRural": "Full benchmark set only (docs/decisions.md, 6 Dec 2026).",
    "NAICS": "Mapped to our 15 sectors (deployable) and to its 2-digit sector (full benchmark).",
    "CreateJob": "Full benchmark set only: declared at application, but not on our form.",
    "RetainedJob": "Full benchmark set only: declared at application, but not on our form.",
    "City": "US city.",
    "State": "US state; PB-12 left out the LendingClub equivalent for the same reason.",
    "Zip": "US ZIP code: a known proxy for race and income area.",
}


def column_catalogue():
    """One row per raw column: role, reason, note. Used for the leakage audit table."""
    return pd.DataFrame(
        [
            {"column": c, "role": COLUMN_ROLES[c], "reason": ROLE_REASONS[COLUMN_ROLES[c]], "note": COLUMN_NOTES.get(c, "")}
            for c in RAW_COLUMNS
        ]
    )


def feature_table():
    """The features as a table, for the report."""
    return pd.DataFrame(
        [
            {
                "feature": f.name,
                "in sets": ", ".join(name for name, members in FEATURE_SETS.items() if f.name in members),
                "built from": ", ".join(f.sources),
                "meaning": f.meaning,
                "on our form?": f.available,
                "platform note": f.maldives,
            }
            for f in FEATURES
        ]
    )


# ---------------------------------------------------------------------------------------
# Audits for the report: the term leak and the missing loans in later years
# ---------------------------------------------------------------------------------------

# Terms a loan is normally written for. Any other value is "non-standard".
STANDARD_TERMS = (6, 12, 24, 36, 48, 60, 72, 84, 96, 120, 180, 240, 300)


def term_leak(raw):
    """The evidence that `Term` encodes the outcome, as numbers the report can quote.

    Measured on every labelled loan approved FY2001-2009 (revolving lines included, as the
    leak is in the column, not in a product), with the single-feature AUCs on FY2001-2005,
    the years the model is developed on.
    """
    label = default_label(raw["MIS_Status"].to_numpy())
    year = approval_year(raw["ApprovalFY"].to_numpy())
    term = number(raw["Term"].to_numpy())
    frame = pd.DataFrame({"y": label.to_numpy(), "year": year.to_numpy(), "term": term.to_numpy()}).dropna()
    frame["standard"] = frame["term"].isin(STANDARD_TERMS)
    window = frame[frame["year"].between(2001, 2009)]
    early = frame[frame["year"].between(2001, 2005)]
    y_early = early["y"].astype(int).to_numpy()

    def rate(rows):
        return {"loans": int(len(rows)), "defaults": int(rows["y"].sum()), "default rate": float(rows["y"].mean())}

    def separation(values):
        # Orientation-free: how well the value alone separates the two outcomes, whichever way.
        auc = float(roc_auc_score(y_early, values))
        return max(auc, 1.0 - auc)

    charged_off = window[window["y"] == 1]
    paid = window[window["y"] == 0]
    return {
        "standard term": rate(window[window["standard"]]),
        "non-standard term": rate(window[~window["standard"]]),
        "240-month term": rate(window[window["term"] == 240]),
        "300-month term": rate(window[window["term"] == 300]),
        "charged-off loans on a non-standard term": float((~charged_off["standard"]).mean()),
        "paid loans on a non-standard term": float((~paid["standard"]).mean()),
        "auc of the non-standard flag alone (FY2001-2005)": separation((~early["standard"]).astype(float).to_numpy()),
        "auc of the term alone (FY2001-2005)": separation(early["term"].to_numpy()),
        "loans FY2001-2009": int(len(window)),
        "loans FY2001-2005": int(len(early)),
    }


TERM_BANDS = ((0, 60, "60 or less"), (61, 84, "61-84"), (85, 120, "85-120"), (121, 239, "121-239"), (240, 10_000, "240+"))


def cohorts(raw, first=1998, last=2012):
    """Per approval year: loans with an outcome, their default rate, and paid loans by term.

    Shows the survivorship bias: the file holds only loans that had ended by August 2014, so
    in later years the loans still running - mostly long, healthy ones - are missing, and
    paid-in-full loans on long terms thin out year by year. For paid loans the term is
    trustworthy (the leak is in charged-off loans), so the bands can be counted.
    """
    label = default_label(raw["MIS_Status"].to_numpy())
    frame = pd.DataFrame(
        {
            "y": label.to_numpy(),
            "year": approval_year(raw["ApprovalFY"].to_numpy()).to_numpy(),
            "term": number(raw["Term"].to_numpy()).to_numpy(),
        }
    ).dropna()
    frame = frame[frame["year"].between(first, last)]
    rows = []
    for year, group in frame.groupby("year"):
        paid = group[group["y"] == 0]
        row = {
            "approval year": int(year),
            "loans with an outcome": int(len(group)),
            "default rate": float(group["y"].mean()),
            "role": (
                "development and primary holdout" if year in DEVELOPMENT_YEARS
                else "stress test" if year in STRESS_YEARS else "not used"
            ),
        }
        for low, high, name in TERM_BANDS:
            row[f"paid, term {name}"] = int(paid["term"].between(low, high).sum())
        rows.append(row)
    return pd.DataFrame(rows)

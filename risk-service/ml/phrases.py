"""Plain-language wording for every feature (PB-23).

A SHAP value is a number like `+0.42` against a column called `repayment_burden`. A borrower
being told why their request was graded D needs a sentence, so every feature carries three
pieces of wording:

- `label` - the feature in two or three plain words, for a table heading or a chip.
- `phrase` - a neutral sentence saying what the feature is. Always safe to show.
- `raises` / `lowers` - a sentence about where this application stands on that feature.

The direction-specific wording is only used when the training run has **measured** that the
feature's value and its SHAP contribution really do move together (see
`ml.explain.direction_consistency`). That check exists because "raises the risk" comes from
the model while "the amount asked for is high" is a claim about the application, and the two
only agree when the model treats the feature monotonically. Where they do not, the neutral
`phrase` is shown instead, so the platform never tells a borrower their income is low when
the model concluded no such thing. The two categorical features have no high or low at all,
so they only ever use the neutral phrase.

`higher_is_riskier` records what economics says the direction *should* be. PB-23's
acceptance criterion is a global SHAP summary "checked for economic sense", and this is what
it is checked against: the training run compares the measured direction with this column and
writes both into `reports/shap-global.csv`.

The whole map is saved inside the model artifact, so a score made by version 1.0.0 can always
be re-explained in the words that shipped with it, even after the wording is improved later.

Shariah mode: this wording appears in borrower- and investor-facing pages, so none of it says
"interest" or "guaranteed" (the rule in CLAUDE.md and the design system). A test enforces it.
"""

from dataclasses import dataclass

from ml.dataset import CATEGORICAL_FEATURES, FULL_FEATURES

# Wording the platform must never show, in any phrase (CLAUDE.md: Shariah mode never stores
# or shows an interest rate, and nothing is ever described as guaranteed).
FORBIDDEN_WORDS = ("interest", "guarantee")

# Where a feature's measured direction is known not to be readable as economics, the reason.
# It goes under the global SHAP figure, so a reader who sees a feature greyed out there is
# told why in the same place rather than having to find it in the report.
DIRECTION_CAVEATS = {
    "repayment_burden": (
        "Collinear with amount against income (exact identity); direction not interpretable, "
        "so excluded from direction wording."
    ),
}


@dataclass(frozen=True)
class Phrase:
    """Wording for one feature. `higher_is_riskier` is None for a category with no order."""

    label: str
    phrase: str
    raises: str
    lowers: str
    higher_is_riskier: bool | None

    def as_dict(self):
        return {
            "label": self.label,
            "phrase": self.phrase,
            "raises": self.raises,
            "lowers": self.lowers,
            "higher_is_riskier": self.higher_is_riskier,
        }


PHRASES = {
    "term_months": Phrase(
        label="Repayment period",
        phrase="How long the borrower has to repay.",
        raises="The repayment period is long, which leaves more time for things to go wrong.",
        lowers="The repayment period is short, so there is less time for the borrower's position to change.",
        higher_is_riskier=True,
    ),
    "purpose_group": Phrase(
        label="Purpose of financing",
        phrase="What the financing is for: business, education or personal use.",
        raises="Financing for this purpose was repaid less often in the training data.",
        lowers="Financing for this purpose was repaid more often in the training data.",
        higher_is_riskier=None,
    ),
    "loan_to_income": Phrase(
        label="Amount against yearly income",
        phrase="The amount requested compared with the borrower's yearly income.",
        raises="The amount requested is large next to the borrower's yearly income.",
        lowers="The amount requested is small next to the borrower's yearly income.",
        higher_is_riskier=True,
    ),
    "repayment_burden": Phrase(
        label="Repayment against monthly income",
        phrase="The monthly repayment compared with the borrower's monthly income.",
        raises="The monthly repayment takes a large share of the borrower's monthly income.",
        lowers="The monthly repayment takes a small share of the borrower's monthly income.",
        higher_is_riskier=True,
    ),
    "dti": Phrase(
        label="Existing repayments",
        phrase="What the borrower already pays each month on other financing, as a share of income.",
        raises="The borrower already spends a large share of their income on existing repayments.",
        lowers="The borrower spends little of their income on existing repayments.",
        higher_is_riskier=True,
    ),
    "emp_length_years": Phrase(
        label="Years in the job or business",
        phrase="How long the borrower has been in their current job or running their business.",
        raises="The borrower has been in their current job or business for a short time, or did not say how long.",
        lowers="The borrower has been in their current job or business for a long time.",
        higher_is_riskier=False,
    ),
    "home_ownership": Phrase(
        label="Housing",
        phrase="Whether the borrower rents, owns, owns with a home loan, or lives in family housing.",
        raises="Borrowers in this housing situation repaid less often in the training data.",
        lowers="Borrowers in this housing situation repaid more often in the training data.",
        higher_is_riskier=None,
    ),
    "open_acc": Phrase(
        label="Open credit facilities",
        phrase="How many loans, financing facilities and cards the borrower has open.",
        raises="The borrower has many facilities open at once.",
        lowers="The borrower has few facilities open at once.",
        higher_is_riskier=True,
    ),
    "delinq_2yrs": Phrase(
        label="Late payments, past 2 years",
        phrase="How many times the borrower was 30 or more days late in the past two years.",
        raises="The borrower has been 30 or more days late on a repayment in the past two years.",
        lowers="The borrower has no repayment 30 or more days late in the past two years.",
        higher_is_riskier=True,
    ),
    "pub_rec": Phrase(
        label="Judgments and written-off debts",
        phrase="Court judgments, bankruptcies or debts written off against the borrower.",
        raises="The borrower has a court judgment, bankruptcy or written-off debt on record.",
        lowers="The borrower has no court judgment, bankruptcy or written-off debt on record.",
        higher_is_riskier=True,
    ),
    "fico_score": Phrase(
        label="Credit score",
        phrase="The borrower's credit-bureau score when they applied.",
        raises="The borrower's credit score is low.",
        lowers="The borrower's credit score is high.",
        higher_is_riskier=False,
    ),
    "credit_history_months": Phrase(
        label="Length of credit history",
        phrase="How long the borrower has been using credit, in months.",
        raises="The borrower has only a short history of using credit.",
        lowers="The borrower has a long history of using credit.",
        higher_is_riskier=False,
    ),
    "inq_last_6mths": Phrase(
        label="Recent credit checks",
        phrase="How many lenders checked the borrower's credit record in the past six months.",
        raises="Several lenders have checked the borrower's record recently, which suggests they have been seeking more credit.",
        lowers="Few lenders have checked the borrower's record recently.",
        higher_is_riskier=True,
    ),
    "total_acc": Phrase(
        label="Facilities ever opened",
        phrase="How many credit facilities the borrower has opened in their lifetime.",
        raises="The borrower has opened few facilities over their lifetime, so there is little track record to go on.",
        lowers="The borrower has opened many facilities over their lifetime, which is a longer track record.",
        higher_is_riskier=False,
    ),
    "revol_util": Phrase(
        label="Card balances against limits",
        phrase="How much of the borrower's card limits is already used up.",
        raises="The borrower is using most of the credit available to them.",
        lowers="The borrower is using little of the credit available to them.",
        higher_is_riskier=True,
    ),
}


def phrase_map(features=FULL_FEATURES):
    """The wording for `features` as plain dictionaries, ready to be saved as JSON."""
    missing = [f for f in features if f not in PHRASES]
    if missing:
        raise KeyError(f"no plain-language phrase for {missing}")
    return {name: PHRASES[name].as_dict() for name in features}


def describe(feature, direction, phrases=None, consistent=True):
    """The sentence to show for one factor.

    `direction` is "raises" or "lowers", taken from the sign of the feature's SHAP value.
    `consistent` is the training run's measurement of whether this feature's value and its
    SHAP contribution move together; when it is False - or when the feature is a category
    with no high or low - the neutral sentence is used instead of a claim about the
    application that the model may not support.
    """
    entry = (phrases or phrase_map())[feature]
    if direction not in ("raises", "lowers"):
        raise ValueError(f"direction must be 'raises' or 'lowers', not {direction!r}")
    if not consistent or entry.get("higher_is_riskier") is None:
        return entry["phrase"]
    return entry[direction]


def expected_direction(feature):
    """What economics says: "higher raises risk", "higher lowers risk", or "no order"."""
    higher_is_riskier = PHRASES[feature].higher_is_riskier
    if higher_is_riskier is None:
        return "no order (category)"
    return "higher raises risk" if higher_is_riskier else "higher lowers risk"


def ordered_features():
    """The features that have a high and a low, so a direction can be checked for them."""
    return tuple(f for f in FULL_FEATURES if f not in CATEGORICAL_FEATURES)

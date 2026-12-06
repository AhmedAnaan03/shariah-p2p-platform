"""The models PB-21 compares, and how their input is prepared.

Three models (logistic regression, random forest, XGBoost) are trained on each of the three
feature sets in `ml.dataset.FEATURE_SETS`, each with one of two ways of handling the
5.6 : 1 class imbalance:

- **class_weight** - tell the model that missing a default costs more than a false alarm, so
  it stops predicting "pays back" for everyone.
- **smote** - manufacture synthetic defaults until the two classes are even (SMOTENC, the
  variant that also handles the two categorical features).

Everything is wrapped in an **imbalanced-learn** `Pipeline`. That matters: a sampler in such
a pipeline runs during `fit` only, so synthetic rows are created inside each training fold
and never reach the fold being scored or the holdout. Imputation and scaling sit inside the
pipeline for the same reason - a scaler fitted on the whole development set before splitting
would carry the other folds' averages into every fit.

Every feature set gets the same preparation, so the comparison between models is fair:

| Step | Numeric features | Categorical features |
|---|---|---|
| impute | median, plus a 0/1 "was missing" column | the constant "unknown" |
| resample | SMOTENC, when the strategy is smote | (same step) |
| encode | StandardScaler for logistic regression, untouched for the trees | one-hot |

`term_months` is numeric and stays numeric (the PB-13 note on issue #21): the trees can only
split it between 36 and 60, but a 12-month request still arrives as the number 12 rather
than as an unknown category.
"""

import numpy as np
from imblearn.over_sampling import SMOTENC
from imblearn.pipeline import Pipeline as ImbalancedPipeline
from sklearn.compose import ColumnTransformer, make_column_selector
from sklearn.ensemble import RandomForestClassifier
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import Pipeline as SklearnPipeline
from sklearn.preprocessing import FunctionTransformer, OneHotEncoder, StandardScaler
from xgboost import XGBClassifier

# Both models' categories (LendingClub and, from PB-66, the business-loan model): the names never
# overlap, so the LendingClub model is prepared and explained exactly as before.
from ml.dataset import ALL_CATEGORICAL_FEATURES as CATEGORICAL_FEATURES

# One seed for the whole run, so two runs of `python -m ml.train` on the same data give the
# same answer: the holdout split, the fold boundaries, the sampled hyperparameters, SMOTE's
# synthetic rows and the trees' random choices all come from it.
SEED = 42

MODEL_NAMES = ("logistic_regression", "random_forest", "xgboost")
MODEL_LABELS = {
    "logistic_regression": "Logistic regression",
    "random_forest": "Random forest",
    "xgboost": "XGBoost",
}
BALANCE_STRATEGIES = ("class_weight", "smote")
BALANCE_LABELS = {"class_weight": "Class weights", "smote": "SMOTE (SMOTENC)"}

# Only logistic regression needs its inputs on a common scale; a tree splits one feature at a
# time, so scaling changes nothing for the other two.
NEEDS_SCALING = {"logistic_regression"}


def split_feature_names(features):
    """`features` -> (numeric names, categorical names), keeping the model's column order."""
    numeric = [f for f in features if f not in CATEGORICAL_FEATURES]
    categorical = [f for f in features if f in CATEGORICAL_FEATURES]
    return numeric, categorical


def plain_strings(frame):
    """Hand the categorical columns over as plain objects, with NaN for a gap.

    `ml.dataset` builds the two categorical features as pandas string columns whose missing
    value is `pd.NA`, and an application whose purpose or housing answer is not in the map
    gets exactly that. scikit-learn looks for gaps by comparing each value with itself, and
    `pd.NA` raises on that comparison instead of answering it, so without this step an
    unmapped answer would crash the scoring service rather than being scored as "unknown".

    It has to be NaN specifically, not None: the self-comparison that finds gaps is false for
    NaN but true for None, so a None would survive imputation and reach the encoder as a gap.

    A module-level function rather than a lambda, because the fitted pipeline is pickled.
    """
    return frame.astype(object).where(frame.notna(), np.nan)


def categorical_imputer():
    """Normalise the string columns, then fill their gaps with "unknown"."""
    return SklearnPipeline(
        [
            ("plain", FunctionTransformer(plain_strings, feature_names_out="one-to-one")),
            ("fill", SimpleImputer(strategy="constant", fill_value="unknown")),
        ]
    )


def imputer(features):
    """Fill the gaps, and record where they were.

    Numeric gaps take the training fold's median *and* gain a `missingindicator_<name>`
    column, because a gap is itself a signal here: the PB-12 notebook found that borrowers
    who left employment length blank default more often than average. Keeping that signal in
    a column of its own is also why XGBoost's built-in missing-value handling is not needed,
    which in turn lets all three models share one preparation step.

    Categorical gaps become the string "unknown", so "did not say" stays a category of its own
    instead of being rounded up to the most common answer.
    """
    numeric, categorical = split_feature_names(features)
    steps = [("numeric", SimpleImputer(strategy="median", add_indicator=True), numeric)]
    if categorical:
        steps.append(("categorical", categorical_imputer(), categorical))
    # verbose_feature_names_out=False keeps the original column names (no "numeric__" prefix),
    # and pandas output keeps those names attached to the data, which PB-23's SHAP step needs.
    return ColumnTransformer(steps, verbose_feature_names_out=False).set_output(transform="pandas")


def encoder(scale):
    """One-hot the categorical columns; scale the numeric ones only when asked.

    Columns are picked by dtype rather than by name, because the imputer adds a
    `missingindicator_*` column for every feature that had a gap in that training fold, and
    which features those are is only known once the fold has been fitted.

    `handle_unknown="ignore"` means a category the training fold never saw becomes all zeros
    rather than an error, so scoring a live application cannot fail on an unexpected value.
    """
    categorical = make_column_selector(dtype_include=["string", "object", "category"])
    numeric = make_column_selector(dtype_include=np.number)
    return ColumnTransformer(
        [
            ("categorical", OneHotEncoder(handle_unknown="ignore", sparse_output=False), categorical),
            ("numeric", StandardScaler() if scale else "passthrough", numeric),
        ],
        verbose_feature_names_out=False,
    ).set_output(transform="pandas")


class NamedMonotonicForest(RandomForestClassifier):
    """A random forest whose `monotonic_cst` may name its columns: {"amount_usd": -1}.

    scikit-learn only takes the constraints as a list in column order, and the encoded
    columns are only known once the fold's encoder has been fitted (the one-hot columns and
    any missing-value indicators come first). So the names are turned into positions at fit
    time, and the parameter is put back afterwards, so cloning and `get_params` still see the
    names. A name the columns don't have is an error rather than a silently dropped rule.
    """

    def fit(self, X, y, sample_weight=None):
        named = self.monotonic_cst
        if not isinstance(named, dict):
            return super().fit(X, y, sample_weight)
        columns = list(X.columns)
        missing = set(named) - set(columns)
        if missing:
            raise ValueError(f"monotonic constraint on unknown columns {sorted(missing)}")
        self.monotonic_cst = [named.get(column, 0) for column in columns]
        try:
            return super().fit(X, y, sample_weight)
        finally:
            self.monotonic_cst = named


def estimator(model_name, balance, pos_weight, params=None, seed=SEED, monotone=None):
    """One unfitted model, told how to handle the imbalance.

    `pos_weight` is how many non-defaults there are per default. Under `class_weight` the
    model is told to treat one default as worth that many non-defaults; under `smote` the
    classes arrive already even, so no weighting is applied on top. Doing both would
    over-correct and push the predicted probabilities well above the real default rate.

    `monotone` ({"amount_usd": -1}: never riskier as it grows; +1 the other way) constrains
    the tree models by column name (PB-66). Logistic regression needs none: it gives each
    numeric feature one coefficient, so it is monotone in every one already. The default,
    None, builds exactly what it always has.
    """
    weighted = balance == "class_weight"
    params = dict(params or {})
    if model_name == "logistic_regression":
        return LogisticRegression(
            max_iter=2000,
            class_weight="balanced" if weighted else None,
            random_state=seed,
            **params,
        )
    if model_name == "random_forest":
        if monotone:
            return NamedMonotonicForest(
                class_weight="balanced_subsample" if weighted else None,
                random_state=seed,
                n_jobs=-1,
                monotonic_cst=dict(monotone),
                **params,
            )
        return RandomForestClassifier(
            class_weight="balanced_subsample" if weighted else None,
            random_state=seed,
            n_jobs=-1,
            **params,
        )
    if model_name == "xgboost":
        if monotone:
            params["monotone_constraints"] = dict(monotone)
        return XGBClassifier(
            # Stratified folds keep the development set's default rate, so one ratio worked
            # out once is the right weight in every fold.
            scale_pos_weight=pos_weight if weighted else 1.0,
            tree_method="hist",
            device="cpu",  # the training PC has an AMD GPU; XGBoost only accelerates on NVIDIA
            eval_metric="auc",
            random_state=seed,
            n_jobs=-1,
            **params,
        )
    raise ValueError(f"unknown model {model_name!r}; expected one of {MODEL_NAMES}")


def build(model_name, features, balance, pos_weight, params=None, seed=SEED, monotone=None):
    """The whole thing: impute -> (resample) -> encode -> model, ready to `fit`."""
    if balance not in BALANCE_STRATEGIES:
        raise ValueError(f"unknown balance {balance!r}; expected one of {BALANCE_STRATEGIES}")
    _, categorical = split_feature_names(features)
    steps = [("impute", imputer(features))]
    if balance == "smote":
        # SMOTENC, not plain SMOTE: purpose_group and home_ownership are real categories, and
        # plain SMOTE would average two one-hot rows into a loan that is 0.4 business and 0.6
        # personal. SMOTENC gives a synthetic loan the commonest category among its
        # neighbours instead. It comes after imputation because it cannot handle gaps.
        steps.append(("smote", SMOTENC(categorical_features=categorical, random_state=seed)))
    steps.append(("encode", encoder(scale=model_name in NEEDS_SCALING)))
    steps.append(("model", estimator(model_name, balance, pos_weight, params, seed, monotone)))
    return ImbalancedPipeline(steps)


def positive_weight(y):
    """Non-defaults per default (about 5.6 in this population). 1.0 if there are no defaults."""
    y = np.asarray(y)
    defaults = int((y == 1).sum())
    return float((y == 0).sum() / defaults) if defaults else 1.0


def preprocessor(fitted_pipeline):
    """The fitted preparation steps of a pipeline, without the model and without the sampler.

    PB-23 needs the numbers the model actually saw (imputed, one-hot, maybe scaled) together
    with their column names. A sampler has no `transform` - it only acts during `fit` - so
    dropping the steps that cannot transform leaves exactly the preparation chain.
    """
    from sklearn.pipeline import Pipeline

    steps = [(name, step) for name, step in fitted_pipeline.steps[:-1] if hasattr(step, "transform")]
    return Pipeline(steps)


# ---------------------------------------------------------------------------------------
# Search spaces
# ---------------------------------------------------------------------------------------

# Hyperparameters are sampled from these lists with sklearn's ParameterSampler (fixed seed, so
# the same candidates every run) and scored on cross-validated AUC. The lists are
# deliberately short: PB-21 is a fair comparison of three model families, not an attempt to
# squeeze the last 0.001 of AUC out of one of them, and a wider search would push the full run
# past a few hours. The random forest is kept shallow and leafy on purpose - a forest of fully
# grown trees over 600,000 loans would be hundreds of megabytes, and PB-22 has to commit the
# chosen model to git under 20 MB.
SEARCH_SPACES = {
    "logistic_regression": {"C": [0.003, 0.01, 0.03, 0.1, 0.3, 1.0, 3.0]},
    # The forest is capped at 300 trees of depth 16 with at least 25 loans in a leaf. Deeper
    # or leafier settings were dropped for two reasons that point the same way: a fit on
    # 500,000 loans goes from about 20 seconds to over a minute, and the saved forest grows
    # past the 20 MB a committed model is allowed. Depth 16 over 22 columns is already far
    # more expressive than this signal supports.
    "random_forest": {
        "n_estimators": [200, 300],
        "max_depth": [6, 8, 12, 16],
        "min_samples_leaf": [25, 50, 100],
        "max_features": ["sqrt", 0.5],
    },
    "xgboost": {
        "n_estimators": [300, 500],
        "max_depth": [3, 4, 5, 6],
        "learning_rate": [0.02, 0.05, 0.1],
        "subsample": [0.7, 0.85, 1.0],
        "colsample_bytree": [0.7, 0.85, 1.0],
        "min_child_weight": [1, 5, 20, 50],
        "reg_lambda": [1.0, 5.0, 20.0],
    },
}

# How many candidates each model gets. Logistic regression has one knob worth turning, so it
# gets the whole list; XGBoost has the largest space and the cheapest fit, so it gets the most.
SEARCH_SIZES = {"logistic_regression": 7, "random_forest": 12, "xgboost": 20}

# A SMOTENC fold takes about 100 seconds at full size against 4 for a plain XGBoost fit -
# roughly twenty-five times as long - because the synthetic rows have to be built from a
# nearest-neighbour search over 400,000 minority loans. An unbounded search under SMOTE would
# turn a three-hour run into a ten-hour one, so it gets fewer candidates. Stage 1 has already
# chosen between the two strategies with the hyperparameters held equal, so the comparison
# that decides the strategy is unaffected; what a SMOTE winner gets is a shorter tuning run,
# which is recorded in reports/tuning-results.md.
SMOTE_SEARCH_CAP = 6

# Stage 1 (class weights vs SMOTE) holds the hyperparameters still at these middle-of-the-road
# settings, so the only thing that differs between the two runs is the imbalance strategy.
BASELINE_PARAMS = {
    "logistic_regression": {"C": 1.0},
    "random_forest": {"n_estimators": 300, "max_depth": 12, "min_samples_leaf": 50, "max_features": "sqrt"},
    "xgboost": {"n_estimators": 400, "max_depth": 6, "learning_rate": 0.05},
}

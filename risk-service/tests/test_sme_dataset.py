"""Tests for the SBA dataset rules of the business-loan model (PB-66, ml/sme/dataset.py)."""

import re
from pathlib import Path

import numpy as np
import pandas as pd
import pytest

from ml import dataset as d
from ml import phrases
from ml.sme import dataset as sd

import sba_synthetic

PHP_PROFILE = Path(__file__).resolve().parents[2] / "web" / "app" / "Models" / "BorrowerProfile.php"


@pytest.fixture(scope="module")
def raw(tmp_path_factory):
    path = sba_synthetic.write(tmp_path_factory.mktemp("sba") / "sba.csv", rows=2000, seed=1)
    return sd.read_raw(path)


# --- parsing ------------------------------------------------------------------------------


def test_money_parses_the_sba_format_and_rejects_text():
    assert sd.money(["$60,000.00 ", "$0.00 ", "", "n/a"]).tolist()[:2] == [60000.0, 0.0]
    assert sd.money(["", "n/a"]).isna().all()


def test_approval_year_reads_the_odd_1976a_value():
    assert sd.approval_year(["2004", "1976A", "", "FY"]).tolist()[:2] == [2004.0, 1976.0]
    assert sd.approval_year(["", "FY"]).isna().all()


def test_default_label_maps_both_outcomes_and_nothing_else():
    assert sd.default_label(["P I F", "CHGOFF", None, "EXEMPT"]).tolist() == [0, 1, pd.NA, pd.NA]


# --- population ---------------------------------------------------------------------------


def test_population_keeps_fy2001_to_2007_non_revolving_loans_with_an_outcome(raw):
    population = sd.modelling_population(raw)
    assert population["approval_year"].between(2001, 2007).all()
    assert set(population["RevLineCr"]) <= {"N", "0"}
    assert population["default"].isin([0, 1]).all()
    expected = (
        sd.approval_year(raw["ApprovalFY"]).between(2001, 2007).to_numpy()
        & raw["RevLineCr"].isin(["N", "0"]).to_numpy()
        & raw["MIS_Status"].isin(["P I F", "CHGOFF"]).to_numpy()
        & ~raw["Bank"].isin(["BBCN BANK", "INNOVATIVE BANK"]).to_numpy()
    )
    assert len(population) == expected.sum()


def test_the_two_lenders_programmes_are_left_out_and_can_be_kept_for_the_audit(raw):
    population = sd.modelling_population(raw)
    every_lender = sd.modelling_population(raw, exclude_lenders=False)
    assert not population["Bank"].isin(sd.EXCLUDED_LENDERS).any()
    assert set(every_lender["Bank"]) == {"FIRST BANK", "BBCN BANK", "INNOVATIVE BANK"}
    assert len(every_lender) - len(population) == every_lender["Bank"].isin(sd.EXCLUDED_LENDERS).sum() > 0


@pytest.mark.parametrize(
    "bank, expected",
    [("BBCN BANK", True), (" INNOVATIVE BANK ", True), ("FIRST BANK", False), ("BBCN", False), (None, False), ("", False)],
)
def test_excluded_lender_matches_whole_names_only(bank, expected):
    assert sd.excluded_lender([bank]).tolist() == [expected]


def test_amount_curve_covers_every_band_before_and_after_the_exclusion(raw):
    curve = sd.amount_curve(raw)
    assert len(curve) == len(sd.AMOUNT_BANDS) - 1
    assert curve["amount (USD)"].iloc[1] == "5,000 to 5,999" and curve["amount (USD)"].iloc[-1] == "130,000 and above"
    development = sd.modelling_population(raw, exclude_lenders=False)
    development = development[development["approval_year"].isin(sd.DEVELOPMENT_YEARS)]
    assert curve["loans, all lenders"].sum() == len(development)
    kept = (~development["Bank"].isin(sd.EXCLUDED_LENDERS)).sum()
    assert curve["loans, without the two lenders"].sum() == kept


def test_spike_breakdown_compares_the_band_with_its_neighbours_on_five_dimensions(raw):
    table = sd.spike_breakdown(raw)
    assert set(table["breakdown"]) == set(sd.SPIKE_DIMENSIONS)
    assert set(table["band"]) <= set(sd.SPIKE_BANDS)
    assert table["share of band"].between(0, 1).all() and table["default rate"].between(0, 1).all()


def test_excluded_portfolios_has_a_row_per_lender_and_one_for_everyone_else(raw):
    table = sd.excluded_portfolios(raw)
    assert table["lender"].tolist() == [*sd.EXCLUDED_LENDERS, "every other lender"]
    assert table["loans"].sum() == len(sd.modelling_population(raw, exclude_lenders=False))
    assert table["share of population"].sum() == pytest.approx(1.0)


def test_population_does_not_filter_on_the_term(raw):
    population = sd.modelling_population(raw)
    terms = sd.number(population["Term"])
    # Non-standard terms (all charged-off here) and 240-month terms both stay in.
    assert (~terms.isin(sd.STANDARD_TERMS)).any()
    assert (terms >= 240).any()


def test_development_and_stress_years_partition_the_population_years():
    assert set(sd.DEVELOPMENT_YEARS) | set(sd.STRESS_YEARS) == set(range(sd.FIRST_YEAR, sd.LAST_YEAR + 1))
    assert set(sd.DEVELOPMENT_YEARS).isdisjoint(sd.STRESS_YEARS)
    assert max(sd.DEVELOPMENT_YEARS) < min(sd.STRESS_YEARS)


# --- NAICS -> sector ----------------------------------------------------------------------


@pytest.mark.parametrize(
    "code, sector",
    [
        ("722511", "food_and_beverage"),  # restaurants
        ("722410", "alcohol_tobacco"),  # bars: the longer prefix wins over 72
        ("721110", "tourism"),  # hotels
        ("114111", "fisheries"),
        ("112511", "fisheries"),  # aquaculture
        ("111998", "agriculture"),
        ("312120", "alcohol_tobacco"),  # breweries, inside manufacturing
        ("311811", "manufacturing"),
        ("445310", "alcohol_tobacco"),  # liquor stores, inside retail
        ("451120", "retail"),
        ("541511", "technology"),
        ("541110", "other_services"),
        ("713210", "gambling_adult_entertainment"),
        ("624410", "other_services"),  # child day care is not health care
        ("621111", "health"),
        ("524210", "conventional_finance"),
        ("561510", "tourism"),  # travel agencies
    ],
)
def test_naics_codes_map_to_the_expected_sector(code, sector):
    assert sd.sector_for(code) == sector


@pytest.mark.parametrize("code", ["0", "", None, "abc", "99", "7"])
def test_missing_invalid_or_unknown_naics_codes_have_no_sector(code):
    assert sd.sector_for(code) is None


def test_the_mapping_table_uses_every_platform_sector_and_no_other():
    assert set(sd.sector_table().values()) == set(sd.PLATFORM_SECTORS)


def test_platform_sectors_match_the_web_apps_list():
    source = PHP_PROFILE.read_text(encoding="utf-8")
    block = re.search(r"public const SECTORS = \[(.*?)\];", source, re.S).group(1)
    assert set(re.findall(r"'([a-z_]+)' =>", block)) == set(sd.PLATFORM_SECTORS)


def test_naics_to_sector_returns_strings_with_na_for_gaps():
    result = sd.naics_to_sector(["722511", "0", None])
    assert str(result.dtype) == "string"
    assert result.iloc[0] == "food_and_beverage" and result.iloc[1:].isna().all()


def test_naics_group_joins_the_ranged_sectors():
    assert sd.naics_group(["332721", "451120", "484110", "722511", "0"]).tolist()[:4] == ["31-33", "44-45", "48-49", "72"]
    assert sd.naics_group(["0"]).isna().all()


# --- other features -----------------------------------------------------------------------


def test_new_business_franchise_and_urban_codes():
    assert sd.new_business(["1", "2", "0", None]).tolist()[:2] == [0.0, 1.0]
    assert sd.new_business(["0", None]).isna().all()
    assert sd.franchise(["0", "1", "45210", ""]).tolist()[:3] == [0.0, 0.0, 1.0]
    assert np.isnan(sd.franchise([""]).iloc[0])
    assert sd.urban(["1", "2", "0"]).tolist()[:2] == [1.0, 0.0]
    assert np.isnan(sd.urban(["0"]).iloc[0])


def test_build_features_gives_every_candidate_feature(raw):
    features = sd.build_features(sd.modelling_population(raw))
    assert tuple(features.columns) == sd.FULL_FEATURES
    assert str(features["sector"].dtype) == "string" and str(features["naics_sector"].dtype) == "string"
    numeric = [f for f in sd.FULL_FEATURES if f not in sd.CATEGORICAL_FEATURES]
    assert all(features[f].dtype == "float64" for f in numeric)
    assert (features["amount_usd"] >= 1000).all()


def test_feature_sets_nest_and_keep_urban_out_of_the_platform_sets():
    existing, deployable, full = (set(sd.FEATURE_SETS[n]) for n in sd.FEATURE_SET_ORDER)
    assert existing == {"sector", "new_business", "amount_usd"}
    assert deployable == existing | {"employees", "franchise"}
    assert existing < deployable < full
    assert "urban" in full and "urban" not in deployable
    assert "full" not in sd.PRODUCTION_FEATURE_SETS


def test_categorical_features_are_known_to_the_shared_modules():
    assert set(sd.CATEGORICAL_FEATURES) <= set(d.ALL_CATEGORICAL_FEATURES)
    assert d.CATEGORICAL_FEATURES == ("purpose_group", "home_ownership")  # the Flask service's list is unchanged
    assert {f for f in sd.FULL_FEATURES if f in d.ALL_CATEGORICAL_FEATURES} == set(sd.CATEGORICAL_FEATURES)


def test_every_feature_has_wording_without_forbidden_words():
    for feature in sd.FULL_FEATURES:
        entry = phrases.PHRASES[feature]
        text = " ".join([entry.label, entry.phrase, entry.raises, entry.lowers]).lower()
        assert not any(word in text for word in phrases.FORBIDDEN_WORDS), feature


def test_benchmark_numbers_without_an_expectation_are_not_called_categories():
    assert phrases.expected_direction("jobs_created") == "no clear expectation"
    assert phrases.expected_direction("sector") == "no order (category)"
    assert phrases.expected_direction("purpose_group") == "no order (category)"
    assert phrases.expected_direction("amount_usd") == "higher lowers risk"


# --- platform requests --------------------------------------------------------------------


def _request(**changes):
    base = {"sector": "retail", "years_operating": 5, "amount_requested": 154_200, "employees": 4, "is_franchise": False}
    return {**base, **changes}


def test_platform_request_becomes_the_deployable_features():
    features = sd.platform_features([_request()])
    assert tuple(features.columns) == sd.FEATURE_SETS["deployable"]
    row = features.iloc[0]
    assert row["sector"] == "retail"
    assert row["new_business"] == 0.0
    assert row["amount_usd"] == pytest.approx(10_000.0)  # MVR 154,200 at 15.42
    assert row["employees"] == 4.0 and row["franchise"] == 0.0


@pytest.mark.parametrize("years, expected", [(0, 1.0), (2, 1.0), (3, 0.0), (25, 0.0)])
def test_two_years_or_less_is_a_new_business(years, expected):
    assert sd.platform_features([_request(years_operating=years)]).iloc[0]["new_business"] == expected


def test_blank_and_unknown_answers_become_gaps():
    features = sd.platform_features(
        [_request(sector="space_mining", years_operating=None, is_franchise=None), _request(is_franchise=True)]
    )
    assert features.iloc[0]["sector"] == sd.POOLED_SECTOR  # unknown sectors join the pooled group
    assert np.isnan(features.iloc[0]["new_business"]) and np.isnan(features.iloc[0]["franchise"])
    assert features.iloc[1]["franchise"] == 1.0


def test_existing_set_needs_no_new_fields():
    request = {k: v for k, v in _request().items() if k not in {"employees", "is_franchise"}}
    assert tuple(sd.platform_features([request], "existing").columns) == sd.FEATURE_SETS["existing"]


def test_the_benchmark_set_cannot_be_built_from_a_request():
    with pytest.raises(ValueError, match="can't be built"):
        sd.platform_features([_request()], "full")


# --- the column audit ---------------------------------------------------------------------


def test_every_raw_column_has_a_role_and_a_reason():
    catalogue = sd.column_catalogue()
    assert tuple(catalogue["column"]) == sd.RAW_COLUMNS
    assert set(sd.COLUMN_ROLES) == set(sd.RAW_COLUMNS)
    assert catalogue["reason"].str.len().gt(0).all()


@pytest.mark.parametrize(
    "column, role",
    [("Term", "outcome_leak"), ("ChgOffPrinGr", "outcome_leak"), ("ChgOffDate", "outcome_leak"),
     ("BalanceGross", "outcome_leak"), ("SBA_Appv", "lender_risk_output"), ("LowDoc", "era_proxy"),
     ("Bank", "lender"), ("State", "protected_or_proxy"), ("Zip", "protected_or_proxy"), ("Name", "identifier"),
     ("DisbursementGross", "after_scoring"), ("RevLineCr", "population_filter")],
)
def test_the_columns_the_backlog_names_are_dropped_for_the_right_reason(column, role):
    assert sd.COLUMN_ROLES[column] == role


def test_only_feature_columns_feed_the_features():
    sources = {source for feature in sd.FEATURES for source in feature.sources}
    assert sources == {c for c, role in sd.COLUMN_ROLES.items() if role == "feature"}


# --- the audits ---------------------------------------------------------------------------


def test_term_leak_measures_the_leak(raw):
    leak = sd.term_leak(raw)
    # The synthetic file gives every charged-off loan a non-standard term.
    assert leak["non-standard term"]["default rate"] == 1.0
    assert leak["standard term"]["default rate"] == 0.0
    assert leak["auc of the non-standard flag alone (FY2001-2005)"] == 1.0
    assert leak["charged-off loans on a non-standard term"] == 1.0


def test_cohorts_count_paid_loans_by_term_and_label_each_year(raw):
    table = sd.cohorts(raw, first=1999, last=2009)
    assert table["approval year"].tolist() == [1999, 2001, 2002, 2003, 2004, 2005, 2006, 2007, 2009]
    assert set(table.loc[table["approval year"].isin([2006, 2007]), "role"]) == {"stress test"}
    assert set(table.loc[table["approval year"].isin([1999, 2009]), "role"]) == {"not used"}
    bands = [c for c in table.columns if c.startswith("paid, term")]
    paid = sd.default_label(raw["MIS_Status"]).eq(0).to_numpy()
    assert table[bands].to_numpy().sum() == paid.sum()


def test_a_missing_file_says_how_to_get_it(tmp_path):
    with pytest.raises(SystemExit, match="DATA-SBA.md"):
        sd.read_raw(tmp_path / "nope.csv")


def test_amount_curve_by_size_has_every_size_and_band_without_the_two_lenders(raw):
    table = sd.amount_curve_by_size(raw)
    assert len(table) == len(sd.SIZE_BANDS) * (len(sd.SIZE_AMOUNT_BANDS) - 1)
    assert table["firm size"].unique().tolist() == [label for _, _, label in sd.SIZE_BANDS]
    development = sd.modelling_population(raw)
    development = development[development["approval_year"].isin(sd.DEVELOPMENT_YEARS)]
    assert table["loans"].sum() == sd.number(development["NoEmp"]).notna().sum()


# --- rare sectors pooled (PB-66) ----------------------------------------------------------


@pytest.mark.parametrize(
    "sector, expected",
    [("fisheries", "less_common"), ("agriculture", "less_common"), ("gambling_adult_entertainment", "less_common"),
     ("education", "education"), ("retail", "retail"), ("tourism", "tourism"),
     (None, "less_common"), ("", "less_common"), ("space_mining", "less_common")],
)
def test_rare_unknown_and_missing_sectors_are_pooled(sector, expected):
    assert sd.pool_sector([sector]).tolist() == [expected]


def test_the_pooling_rule_takes_sectors_under_one_percent_of_loans():
    sectors = ["retail"] * 980 + ["fisheries"] * 9 + ["education"] * 10 + [None]
    assert sd.sectors_to_pool(sectors) == sorted(set(sd.PLATFORM_SECTORS) - {"retail", "education"})
    assert "fisheries" in sd.sectors_to_pool(sectors) and "education" not in sd.sectors_to_pool(sectors)


def test_training_and_platform_requests_pool_the_same_way(raw):
    features = sd.build_features(sd.modelling_population(raw))
    assert sd.POOLED_SECTOR in set(features["sector"]) and not set(sd.POOLED_SECTORS) & set(features["sector"])
    assert features["sector"].notna().all()
    requests = [_request(sector=s) for s in ("fisheries", "agriculture", "tourism", "education")]
    assert sd.platform_features(requests)["sector"].tolist() == ["less_common", "less_common", "tourism", "education"]


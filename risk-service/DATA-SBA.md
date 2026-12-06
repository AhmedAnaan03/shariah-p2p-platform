# Training data for the business-loan model (PB-66)

The second risk model, for SME financing requests, is trained on US Small Business
Administration (SBA) loans. This file records where the data comes from, how to get it and what
was found in it. The LendingClub model's data is described in `DATA.md`.

## Source

| | |
|---|---|
| Dataset | "Should This Loan be Approved or Denied?", file `SBAnational.csv` |
| Original data | US Small Business Administration 7(a) loan records, released under the Freedom of Information Act |
| Compiled by | Min Li, Amy Mickel and Stanley Taylor (2018), "Should This Loan be Approved or Denied?": A Large Dataset with Class Assignment Guidelines, *Journal of Statistics Education* 26(1), doi:[10.1080/10691898.2018.1434342](https://doi.org/10.1080/10691898.2018.1434342) |
| Kaggle mirror | https://www.kaggle.com/datasets/mirbektoktogaraev/should-this-loan-be-approved-or-denied (uploaded by `mirbektoktogaraev`, 17 Mar 2020) |
| Licence | **CC BY-SA 4.0**, as stated in the Kaggle dataset metadata. Attribution is given here and in the report. The data is not redistributed: it stays in the git-ignored `data/sba/` |
| Size | 46.4 MB zipped, 179 MB as CSV; 899,164 loans × 27 columns |
| Time period | Approved FY1962 to FY2014 (almost all FY1989 onwards); outcomes up to Aug 2014 |
| Outcome | `MIS_Status`: `P I F` (paid in full, 739,609), `CHGOFF` (charged off, 157,558), blank (1,997) |
| Downloaded | 6 Dec 2026, with the Kaggle client 2.2.5 |

The download also contains the paper's class-assignment guide as a PDF. It is not used.

## How to download it

You need a Kaggle account and an API token in `~/.kaggle/access_token` (see `DATA.md`). From
`risk-service/`:

```sh
source .venv/bin/activate                 # Windows: .venv\Scripts\activate
pip install -U kaggle                     # 2.2.5 imports `six` without declaring it:
pip install six                           #   install it too if `kaggle` fails on import
kaggle datasets download mirbektoktogaraev/should-this-loan-be-approved-or-denied \
    -p data/sba --unzip                   # about 10 seconds
```

`data/sba/` is git-ignored, like `data/raw/`.

## What was found, and the rules that follow

The rules are code in `ml/sme/dataset.py`; the numbers are written by the training run into
`reports/sme/` (`term-leak.md`, `population-by-year.md`, `leakage-audit.md`, `features.md`).

### The loan term leaks the outcome

The recorded `Term` of a charged-off loan is not the term it was written for. On every loan
with an outcome approved FY2001–2009:

| | Loans | Default rate |
|---|---:|---:|
| Standard term (6, 12, 24, 36, 48, 60, 72, 84, 96, 120, 180, 240 or 300 months) | 318,960 | **3.5%** |
| Any other term | 171,783 | **67.5%** |
| 240 months | 31,934 | 0.08% |
| 300 months | 13,690 | 0.08% |

91% of charged-off loans have a non-standard term against 15% of paid ones, and a single
"non-standard term" flag scores **AUC 0.87** on FY2001–2005. Commercial real estate defaulted
heavily in 2008, so a 0.08% default rate on 20- and 25-year loans is not believable: their
defaults have been given other terms. The mechanism is not documented in the data dictionary;
the pattern is what is measured.

So the term is **neither a feature nor a filter**. Excluding real-estate-length loans (240
months and up) would drop the paid real-estate loans and keep the defaulted ones; capping at
the platform's 60 months would select rewritten defaults from every loan length (that
population defaults 38% of the time). The cost is that the model learns from loans of every
length (median 84 months) while the platform finances 3–60 months.

### Modelling population

Loans with an outcome, approved **FY2001–2007**, that are **not revolving lines of credit**
(`RevLineCr` N or 0) and were **not made by two lenders whose portfolios are standardised
small-loan programmes** (below): 247,744 loans, 20.4% charged off.

- **Why from FY2001.** NAICS is missing for about half the loans before FY2001 and urban/rural
  is undefined for nearly all before FY2000, so in earlier years a missing value would encode
  the era. Before FY1989 the file holds almost only defaults (old paid loans were purged).
- **Why to FY2007.** The latest date in the file is August 2014 (one disbursement date reads
  2020 and is an error), and 84 months - the commonest term - had ended by then for loans
  approved up to FY2007.
- **Survivorship.** The file holds only loans that had ended by 2014. Later years are missing
  their loans still running, mostly long, healthy ones, so their default rates are inflated:
  FY2001 12.1%, FY2005 22.8%, FY2007 37.4% in the population. This is why FY2006–2007 are a
  stress test judged on ranking only.

### Two lenders' programmes are left out

The first model showed a spike at USD 5,000 to 5,999: 7,101 development loans defaulting 44%
of the time, between 4% below and 25% above. It was two lenders, not the amount
(`reports/sme/amount-spike-breakdown.md`, `excluded-lenders.md`):

| FY2001–2005, USD 5,000–5,999 | Loans | Share of the band | Default rate |
|---|---:|---:|---:|
| BBCN Bank | 5,385 | 75.8% | 56.4% |
| Innovative Bank | 1,252 | 17.6% | 0.2% |
| Every other lender | 464 | 6.5% | 16.4% |

7,061 of the band's loans are for exactly USD 5,000. No year, LowDoc or RevLineCr code or
sector explains the band: it is spread over FY2003–2005 (43% to 46% default in each), 99.9%
LowDoc N, and its five largest sectors all default between 39% and 48% inside it. Both lenders' whole portfolios have the same shape:
BBCN's 17,497 loans (FY2001–2007) are 78% under USD 25,000 and default 54% (51% at amounts
other than USD 5,000), Innovative's 2,566 are 91% under USD 25,000 and default 1%. Both are
left out, in every year (20,063 loans, 7.5% of the population): leaving out only BBCN would
have left Innovative's near-zero-default USD 5,000 loans to bend the curve the other way.

The rule is `EXCLUDED_LENDERS` in `ml/sme/dataset.py`. Other volume lenders remain, and the
small bands are still lender-heavy: Citizens Bank makes 53% of the 464 loans left at USD 5,000
to 5,999, and Bank of America 37% of those at USD 10,000 to 14,999 (where its loans default
40%). No band is any longer made of two lenders with opposite outcomes. (A monotone
constraint on the amount was tried and dropped: held at one firm size, risk rises with the
amount up to USD 50,000–75,000, so a constraint either way contradicts the data in the
platform's range; `reports/sme/amount-curve-by-size.md`.)

### Features

| Feature | From | Platform source | Sets |
|---|---|---|---|
| `sector` | NAICS, by `ml/sme/naics_sectors.csv`; rare sectors pooled as `less_common` | SME profile's sector, pooled the same way | existing, deployable, full |
| `new_business` | NewExist (2 = new) | `years_operating` ≤ 2 (the SBA's definition) | existing, deployable, full |
| `amount_usd` | GrAppv | amount requested ÷ 15.42 | existing, deployable, full |
| `employees` | NoEmp | new field: number of employees | deployable, full |
| `franchise` | FranchiseCode (0 or 1 = no) | new field: franchise yes/no | deployable, full |
| `urban` | UrbanRural | not used (benchmark only) | full |
| `naics_sector` | NAICS, 2-digit | none | full |
| `jobs_created`, `jobs_retained` | CreateJob, RetainedJob | none | full |

**The sector table.** `naics_sectors.csv` maps NAICS prefixes to our 15 sectors; the longest
matching prefix wins, so bars (722410) are alcohol and tobacco while other food service (72) is
food and beverage. It maps 99.97% of the development loans and uses all 15 sectors. Two
caveats matter for the Maldives: **fisheries** has only 256 loans in FY2001–2005 (0.14%), and
US **accommodation** (721, mapped to tourism) is small US hotels and motels (NAICS 721110 is
"hotels (except casino hotels) and motels"), not island resorts or guest houses.

**Rare sectors are pooled.** A sector with under 1% of the development loans is too thin to
estimate on its own: 202 US fishing loans defaulted 53%, which would grade every Maldivian
fishing business E. Agriculture (0.91%), fisheries (0.14%) and gambling and adult entertainment
(0.01%), with unknown or missing sectors, become one category, `less_common`, in training and in
the platform's requests alike (`POOLED_SECTORS` and `pool_sector` in `ml/sme/dataset.py`).
Education, at 1.03%, stays its own sector. Each sector's own figures stay in
`reports/sme/sectors-development.md`, and the training-range check flags a pooled request as a
rare sector. The pooled group (1,568 development loans, 15.6% default) is not evenly mixed:
under USD 130,000, the platform's range, it is 85–89% agriculture defaulting 11–12%, so the
model scores a fishing request there much like a small US farm. The platform therefore scores
pooled sectors **sector-neutral** (`ml/sme/score.py`): the probability is averaged over the 12
common sectors, weighted by their shares of the development loans, and the explanation says
the sector was not assessed. The model and its evaluation are unchanged by this rule.

**The amount.** Converted at a fixed **MVR 15.42 per US dollar**, the Maldives Monetary
Authority's official mid-rate since April 2011. The training amounts are nominal 2001–07
dollars, and the platform's range (MVR 10,000 to 2,000,000, USD 649 to 129,702) sits low in
the training data's: the smallest training loan is USD 4,000 and the median USD 139,000, so the
smallest requests are flagged as outside the training range.

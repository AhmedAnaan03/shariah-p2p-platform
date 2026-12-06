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

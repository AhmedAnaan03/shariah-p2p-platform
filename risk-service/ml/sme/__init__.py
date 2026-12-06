"""The business-loan risk model (PB-66): a second model, for SME financing requests only.

Trained on US Small Business Administration loans (`risk-service/DATA-SBA.md`) with the same
pipeline as the LendingClub model (`ml.pipelines`, `ml.evaluate`, `ml.explain`, `ml.model`):

- `dataset` holds every rule about the SBA data: the population, the label, the features,
  the three feature sets, the NAICS-to-sector table and why each raw column is used or not;
- `train` is the run, `python -m ml.sme.train --full`, writing `reports/sme/` and
  `models/sme/v<version>/`.

Individuals stay on the LendingClub model in `models/v1.0.0/`, which nothing here changes.
"""

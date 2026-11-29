"""The machine-learning side of the service: the data rules, the training run, and the model.

- `dataset` and `prepare` (PB-12) decide what a feature means and turn the raw download into
  a Parquet file.
- `train` (PB-21 to PB-23) is the run itself; `pipelines`, `evaluate`, `explain`, `phrases`,
  `charts`, `reporting`, `progress` and `checkpoints` are the parts it is built from. None of
  them is imported by the Flask app.
- `model` and `version` (PB-22) are the parts the app does use: loading the saved model and
  scoring an application with it.
"""

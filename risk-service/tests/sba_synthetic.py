"""A small synthetic SBA file, in the raw CSV format, for the PB-66 tests.

The real `SBAnational.csv` is 179 MB and git-ignored, so CI never has it. This writes a few
thousand loans with every raw column, text-formatted the way the SBA file is ('$60,000.00 ',
'P I F', two-digit-year dates), whose chance of default really depends on the features the
model uses: smaller amounts, fewer employees and new businesses default more. It also
reproduces the term leak: a charged-off loan gets a non-standard term. One loan in twenty is
made by each excluded lender, chosen by row number so the random draws are the same as ever.
"""

import csv

import numpy as np

from ml.sme import dataset as sd

NAICS_CODES = ["451120", "722511", "722410", "721110", "114111", "236115", "541511", "621111", "0", "811111", "524210"]
STANDARD = [60, 84, 120, 240]
ODD = [t for t in range(37, 59) if t not in sd.STANDARD_TERMS]  # never a standard term


def lender(i):
    """BBCN BANK for rows 0, 20, 40...; INNOVATIVE BANK for 1, 21, 41...; FIRST BANK otherwise."""
    return {0: "BBCN BANK", 1: "INNOVATIVE BANK"}.get(i % 20, "FIRST BANK")


def write(path, rows=2500, seed=0):
    """Write the file and return its path."""
    rng = np.random.default_rng(seed)
    years = rng.choice([1999, 2001, 2002, 2003, 2004, 2005, 2006, 2007, 2009], rows,
                       p=[0.03, 0.12, 0.12, 0.13, 0.14, 0.14, 0.14, 0.15, 0.03])
    amount = np.round(np.exp(rng.normal(11.2, 1.0, rows)), -3).clip(2_000, 2_000_000)
    employees = rng.poisson(6, rows)
    new = rng.random(rows) < 0.3
    risk = -1.1 - 0.45 * (np.log(amount) - 11.2) - 0.08 * employees + 0.6 * new + 0.12 * (years - 2004)
    charged_off = rng.random(rows) < 1 / (1 + np.exp(-risk))
    revolving = rng.choice(["N", "0", "Y", "T"], rows, p=[0.45, 0.35, 0.15, 0.05])

    def money(value):
        return f"${value:,.2f} "

    with open(path, "w", newline="", encoding="utf-8") as file:
        writer = csv.writer(file)
        writer.writerow(sd.RAW_COLUMNS)
        for i in range(rows):
            term = int(rng.choice(ODD)) if charged_off[i] else int(rng.choice(STANDARD))
            writer.writerow(
                [
                    1_000_000 + i, f"BUSINESS {i}", "SPRINGFIELD", "IL", "62701", lender(i), "IL",
                    rng.choice(NAICS_CODES), f"15-Mar-{str(years[i])[2:]}", str(years[i]), term,
                    employees[i], "2" if new[i] else "1", int(rng.poisson(1)), int(rng.poisson(3)),
                    rng.choice(["0", "1", "1", "1", "45210"]), rng.choice(["1", "1", "2", "0"]),
                    revolving[i], rng.choice(["N", "Y"]),
                    f"10-Jun-{str(years[i] + 2)[2:]}" if charged_off[i] else "",
                    f"15-Apr-{str(years[i])[2:]}", money(amount[i]), "$0.00 ",
                    "CHGOFF" if charged_off[i] else "P I F",
                    money(amount[i] * 0.6) if charged_off[i] else "$0.00 ",
                    money(amount[i]), money(amount[i] * 0.75),
                ]
            )
    return path

"""Writing the results folder: tables, documents and the run log.

Every table lands twice. The `.csv` keeps the raw numbers, so a figure can be redrawn or a
number re-checked without retraining; the `.md` is formatted for reading and for pasting into
the report. Markdown is built here rather than with `DataFrame.to_markdown`, which needs the
`tabulate` package - one less pinned dependency for the sake of a twenty-line function, and
it gives control over how percentages and large counts are printed.
"""

import time
from datetime import datetime, timezone
from pathlib import Path

import numpy as np
import pandas as pd

# Windows refuses to replace a file another process currently has open, and the progress page
# served by `python -m http.server` opens progress.json every ten seconds. A few quick retries
# step over that window; the delays are short enough not to slow a training run down.
REPLACE_ATTEMPTS = 6
REPLACE_DELAY_SECONDS = 0.05


def write_atomically(path, text):
    """Write `text` to `path` so a reader never sees half a file.

    The file is written next to its target and then moved into place, which is a single
    operation as far as a reader is concerned. On Windows that move fails while another
    process holds the target open, so it is retried a few times, and as a last resort the
    file is written in place: a reader that catches it mid-write gets invalid JSON and tries
    again on its next poll, which is far better than losing the thing being written.
    """
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    temporary = path.with_suffix(path.suffix + ".tmp")
    temporary.write_text(text, encoding="utf-8")
    for attempt in range(REPLACE_ATTEMPTS):
        try:
            temporary.replace(path)
            return path
        except OSError:
            if attempt == REPLACE_ATTEMPTS - 1:
                break
            time.sleep(REPLACE_DELAY_SECONDS)
    path.write_text(text, encoding="utf-8")
    temporary.unlink(missing_ok=True)
    return path


def human_duration(seconds):
    """4210 -> "1 h 10 min". Used in the run log and the progress page."""
    seconds = int(round(seconds))
    hours, remainder = divmod(seconds, 3600)
    minutes, secs = divmod(remainder, 60)
    if hours:
        return f"{hours} h {minutes} min"
    if minutes:
        return f"{minutes} min {secs} s"
    return f"{secs} s"


def _cell(value, decimals=4):
    if value is None or (isinstance(value, float) and np.isnan(value)):
        return "-"
    if isinstance(value, (bool, np.bool_)):
        return "yes" if value else "no"
    if isinstance(value, (int, np.integer)):
        return f"{int(value):,}"
    if isinstance(value, (float, np.floating)):
        return f"{float(value):,.{decimals}f}"
    return str(value)


def markdown_table(frame, decimals=4, percent=()):
    """A DataFrame as a GitHub-flavoured Markdown table, numbers aligned right."""
    frame = frame.copy()
    for column in percent:
        if column in frame.columns:
            frame[column] = [
                "-" if v is None or (isinstance(v, float) and np.isnan(v)) else f"{float(v) * 100:.2f}%"
                for v in frame[column]
            ]
    # Percentages are already strings by now but still read as numbers, so they line up with
    # the other figures; booleans print as yes/no and read better on the left.
    numeric = {
        c
        for c in frame.columns
        if c in percent
        or (pd.api.types.is_numeric_dtype(frame[c]) and not pd.api.types.is_bool_dtype(frame[c]))
    }
    headers = [str(c) for c in frame.columns]
    lines = ["| " + " | ".join(headers) + " |"]
    lines.append("|" + "|".join("---:" if c in numeric else "---" for c in frame.columns) + "|")
    for row in frame.itertuples(index=False):
        lines.append("| " + " | ".join(_cell(v, decimals) for v in row) + " |")
    return "\n".join(lines)


def write_table(frame, directory, name, title, note=None, decimals=4, percent=()):
    """Write `<name>.csv` (raw) and `<name>.md` (formatted) into `directory`."""
    directory = Path(directory)
    directory.mkdir(parents=True, exist_ok=True)
    csv_path = directory / f"{name}.csv"
    frame.to_csv(csv_path, index=False)
    body = [f"# {title}", ""]
    if note:
        body += [note, ""]
    body += [markdown_table(frame, decimals=decimals, percent=percent), ""]
    md_path = directory / f"{name}.md"
    md_path.write_text("\n".join(body), encoding="utf-8")
    return {"csv": csv_path, "md": md_path}


def write_document(path, title, blocks):
    """A Markdown document from a title and a list of paragraphs, tables and headings."""
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    text = "\n".join([f"# {title}", "", *[str(block).rstrip() + "\n" for block in blocks]])
    path.write_text(text, encoding="utf-8")
    return path


def run_log(
    path, *, mode, command, started, finished, stage_seconds, data, machine, libraries, settings, outputs,
    title="Training run log (PB-21 to PB-23)",
):
    """The run log PB-21 asks for: what ran, where, for how long, and with which libraries."""
    total = sum(stage_seconds.values())
    stage_rows = pd.DataFrame(
        [
            {"stage": stage, "time": human_duration(seconds), "share of run": seconds / total if total else 0.0}
            for stage, seconds in stage_seconds.items()
        ]
    )
    blocks = [
        f"Written by `{command}` on {finished.strftime('%d %b %Y')}. Mode: **{mode}**.",
        "## Machine",
        markdown_table(pd.DataFrame([machine])),
        "## Timing",
        f"Started {started.strftime('%d %b %Y %H:%M')}, finished {finished.strftime('%H:%M')} "
        f"(local time), **{human_duration(total)}** in total.",
        markdown_table(stage_rows, percent=["share of run"]),
        "## Data",
        markdown_table(pd.DataFrame([data])),
        "## Settings",
        markdown_table(pd.DataFrame(sorted(settings.items()), columns=["setting", "value"])),
        "## Library versions",
        markdown_table(pd.DataFrame(sorted(libraries.items()), columns=["library", "version"])),
        "## Files written",
        "\n".join(f"- `{name}`" for name in outputs),
    ]
    return write_document(path, title, blocks)


def utc_now():
    return datetime.now(timezone.utc)

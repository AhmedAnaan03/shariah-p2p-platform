# DescriptionList columns={1} was still two columns (9 Dec 2026, layout fixes)

**What happened.** Several pages asked the shared `DescriptionList` component for one column,
but on wide screens they still showed two, squeezing long values. The list always had
`grid-cols-2`, and `columns={1}` only added `grid-cols-1` next to it.

**Root cause.** Two Tailwind classes that set the same property on one element don't follow the
order they are written in the `class` attribute; the winner is whichever comes later in the
generated stylesheet. `grid-cols-2` won.

**How it was found.** A layout review of the pages at several widths after PB-40; measured with
the new `checkDescriptionLists` check in `web/scripts/screenshots.mjs`.

**Fix.** Each column count is one rule: the component emits exactly one `grid-cols-*` class for
the chosen count (TC-LF-01). An item can also be `wide` and take the whole row.

**Lesson.** With utility CSS, never put two classes for the same property on one element and
rely on their order. Choose one in code.

Source: `docs/report-notes/LAYOUT-FIXES.md`.

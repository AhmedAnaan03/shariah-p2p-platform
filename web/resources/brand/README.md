# Amanah P2P logo, "a."

A lowercase Geist Bold "a" in the text colour, then a round dot in the accent colour: blue in
conventional mode and sage in Shariah mode. Every file is outlines (the dot a circle sized from Geist's full stop), so none
depends on Geist being installed. Don't edit them by hand: change `web/scripts/brand/build-logo.py`
and rebuild.

| File | What it is |
|---|---|
| `logo-mark.svg` | The "a." alone, transparent background |
| `logo-mark-tile.svg` | The "a." centred on a rounded-square tile, for icons and avatars |
| `logo-wordmark.svg` | "a. Amanah P2P", for the poster and the README |
| `icon-favicon.svg`, `icon-square.svg` | Flat sources for the PNG and ICO fallbacks in `web/public/` |

Each logo file comes in four colour variants. The suffixes match the app's mode and theme:

| Suffix | Colours | Use on |
|---|---|---|
| (none) | conventional light: ink `#0F1218`, blue dot `#2E62D9` | light backgrounds |
| `-dark` | conventional dark: ink `#F2F4F7`, blue dot `#7FA6F5` | dark backgrounds |
| `-shariah` | Shariah light: ink `#0B1B18`, sage dot `#2A835F` | light backgrounds |
| `-shariah-dark` | Shariah dark: ink `#EEF5F1`, sage dot `#8BBB92` | dark backgrounds |

The tiles use the theme's surface colour (white, or the dark surface).

In the app the logo is the `<Logo />` component (`web/resources/js/components/Logo.jsx`), which
colours the same paths from the theme, so it changes with the mode toggle and the theme.

The favicon (`web/public/favicon.svg`) has a larger dot, so it stays visible at 16 px. It draws a
dark tile on a light tab bar and a white tile on a dark one, through `prefers-color-scheme` inside
the SVG. In Shariah mode the server links `favicon-shariah.svg`, which has a sage dot.

Rebuild everything (from `web/`):

```bash
python3 -m pip install fonttools brotli uharfbuzz   # once
python3 scripts/brand/build-logo.py                  # the SVGs and components/logo-paths.js
node scripts/brand/render-icons.mjs                  # favicon.ico, apple-touch-icon.png, icon-192/512.png
node scripts/brand/render-icons.mjs --wordmark=DIR   # also the wordmark SVGs and 2000 px PNGs, for the poster
```

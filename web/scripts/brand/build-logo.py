"""
Builds the Amanah P2P logo, "a.", from the Geist font the app already ships.

The "a" and the name are Geist glyphs (Bold for the mark, SemiBold for the name in the
wordmark), traced into SVG paths so no file depends on the font being installed. The dot is a circle
sized from Geist's (square) full stop. The colours
come from the theme (resources/css/theme.css): the "a" is --ink and the dot is --accent-strong,
blue in conventional mode and sage in Shariah mode, in the light and dark themes.

It writes:
  resources/brand/          the source files (mark, tile, wordmark; four colour variants each)
                            and the flat icon sources scripts/brand/render-icons.mjs turns into
                            PNG and ICO files
  public/favicon.svg        the tab icon: a tile that follows the browser's light or dark setting
  public/favicon-shariah.svg  the same with a sage dot (chosen on page load in Shariah mode)
  resources/js/components/logo-paths.js  the mark's paths for the <Logo /> component

Run from web/ (needs fonttools, brotli and uharfbuzz):
  python3 scripts/brand/build-logo.py
then `node scripts/brand/render-icons.mjs` for the PNG and ICO files.
"""

import re
from pathlib import Path

import uharfbuzz as hb
from fontTools.pens.boundsPen import BoundsPen
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont

WEB = Path(__file__).resolve().parents[2]
FONT = WEB / 'node_modules/@fontsource-variable/geist/files/geist-latin-wght-normal.woff2'
BRAND = WEB / 'resources/brand'
PUBLIC = WEB / 'public'

MARK_WEIGHT = 700  # the "a." (Geist Bold, as the rail's "a" was)
NAME_WEIGHT = 600  # "Amanah P2P" (Geist SemiBold, as the app's wordmark text)
MARK_GAP = 30  # font units (of 1000) between the "a" and the dot: a tight full stop
NAME_TRACKING = -20  # -0.02em, the theme's title tracking
FAVICON_DOT = 1.35  # the favicon's dot is larger so it survives at 16 px
DOT_ROUND = 1.08  # the round dot's diameter against Geist's square full stop: a circle looks smaller than a square of the same width


def theme_colours():
    """--ink, --accent-strong and --surface for each of the four mode and theme combinations."""
    css = (WEB / 'resources/css/theme.css').read_text()
    colours = {}
    for mode in ('conventional', 'shariah'):
        for theme in ('light', 'dark'):
            block = re.search(r'\[data-mode="%s"\]\[data-theme="%s"\] \{(.*?)\n\}' % (mode, theme), css, re.S).group(1)
            token = lambda name: re.search(r'--%s: (#[0-9A-Fa-f]{6});' % name, block).group(1).upper()
            colours[mode, theme] = {'ink': token('ink'), 'dot': token('accent-strong'), 'surface': token('surface')}
    return colours


def instance(weight):
    font = instantiateVariableFont(TTFont(FONT), {'wght': weight})
    return font, font.getGlyphSet(), font.getBestCmap()


def glyph_path(glyphs, name, dx=0.0, scale=1.0, origin=(0.0, 0.0)):
    """One glyph as SVG path data, y flipped (SVG grows down), moved by dx and scaled about origin."""
    pen = SVGPathPen(glyphs, ntos=lambda v: ('%.1f' % v).rstrip('0').rstrip('.'))
    ox, oy = origin
    glyphs[name].draw(TransformPen(pen, (scale, 0, 0, -scale, dx + ox - ox * scale, oy * scale - oy)))
    return pen.getCommands()


def bounds(glyphs, name):
    pen = BoundsPen(glyphs)
    glyphs[name].draw(pen)
    return pen.bounds


def circle_path(cx, cy, r):
    """A circle as SVG path data (two arcs), so it stays a path like the glyphs."""
    n = lambda v: ('%.1f' % v).rstrip('0').rstrip('.')
    return f'M{n(cx - r)} {n(cy)}A{n(r)} {n(r)} 0 1 0 {n(cx + r)} {n(cy)}A{n(r)} {n(r)} 0 1 0 {n(cx - r)} {n(cy)}Z'


def mark(dot_scale=1.0):
    """The "a." in font units: the paths and the ink's box (x0, y0, x1, y1), y down."""
    _, glyphs, cmap = instance(MARK_WEIGHT)
    a, dot = cmap[ord('a')], cmap[ord('.')]
    ax0, ay0, ax1, ay1 = bounds(glyphs, a)
    dx0, _, dx1, _ = bounds(glyphs, dot)
    # The dot is a circle sized from Geist's (square) full stop. It sits on the baseline as it
    # grows, so it stays a full stop, and keeps the same gap from the "a".
    d = (dx1 - dx0) * DOT_ROUND * dot_scale
    left = ax1 + MARK_GAP
    dot_path = circle_path(left + d / 2, -d / 2, d / 2)
    top = max(ay1, d)
    return glyph_path(glyphs, a), dot_path, (ax0, -top, left + d, -ay0)


def name_paths():
    """ "Amanah P2P" shaped with HarfBuzz (Geist's kerning) as one path, and its advance width."""
    font, glyphs, _ = instance(NAME_WEIGHT)
    from io import BytesIO

    data = BytesIO()
    font.flavor = None  # HarfBuzz reads TrueType, not WOFF2
    font.save(data)
    face = hb.Face(data.getvalue())
    buf = hb.Buffer()
    buf.add_str('Amanah P2P')
    buf.guess_segment_properties()
    hb.shape(hb.Font(face), buf, {'kern': True, 'liga': True})
    order = font.getGlyphOrder()
    x, parts = 0, []
    for info, pos in zip(buf.glyph_infos, buf.glyph_positions):
        name = order[info.codepoint]
        if glyphs[name].width and bounds(glyphs, name):
            parts.append(glyph_path(glyphs, name, dx=x + pos.x_offset))
        x += pos.x_advance + NAME_TRACKING
    return ' '.join(parts), x - NAME_TRACKING


def fmt(v):
    return ('%.1f' % v).rstrip('0').rstrip('.')


def svg(view, body, title='Amanah P2P', extra=''):
    x, y, w, h = view
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{fmt(x)} {fmt(y)} {fmt(w)} {fmt(h)}" role="img" aria-label="{title}">\n'
        f'{extra}{body}</svg>\n'
    )


def tiled(a, dot, box, size, scale_to, radius, tile, ink, dot_fill, classes=False):
    """The mark centred on a square tile of `size` units, its width `scale_to` of the tile."""
    x0, y0, x1, y1 = box
    s = size * scale_to / (x1 - x0)
    tx = (size - (x1 - x0) * s) / 2 - x0 * s
    ty = (size - (y1 - y0) * s) / 2 - y0 * s
    g = f'<g transform="translate({fmt(tx)} {fmt(ty)}) scale({s:.5f})">'
    if classes:
        return (
            f'<rect class="tile" width="{size}" height="{size}" rx="{radius}"/>\n'
            f'{g}<path class="a" d="{a}"/><path class="dot" d="{dot}"/></g>\n'
        )
    rect = f'<rect width="{size}" height="{size}" rx="{radius}" fill="{tile}"/>\n' if tile else ''
    return f'{rect}{g}<path fill="{ink}" d="{a}"/><path fill="{dot_fill}" d="{dot}"/></g>\n'


def main():
    colours = theme_colours()
    BRAND.mkdir(exist_ok=True)
    a, dot, box = mark()
    x0, y0, x1, y1 = box
    name, name_width = name_paths()

    variants = {
        '': ('conventional', 'light'),
        '-dark': ('conventional', 'dark'),
        '-shariah': ('shariah', 'light'),
        '-shariah-dark': ('shariah', 'dark'),
    }
    pad = 40  # a little room so no anti-aliased edge is cut off
    for suffix, key in variants.items():
        c = colours[key]
        # The mark alone, on a transparent background.
        (BRAND / f'logo-mark{suffix}.svg').write_text(
            svg((x0 - pad, y0 - pad, x1 - x0 + 2 * pad, y1 - y0 + 2 * pad), f'<path fill="{c["ink"]}" d="{a}"/>\n<path fill="{c["dot"]}" d="{dot}"/>\n')
        )
        # The mark on a rounded-square tile (the theme's surface), for icons and avatars.
        (BRAND / f'logo-mark-tile{suffix}.svg').write_text(svg((0, 0, 1000, 1000), tiled(a, dot, box, 1000, 0.62, 224, c['surface'], c['ink'], c['dot'])))
        # "a." then "Amanah P2P", for the poster and the README. The name starts one Geist space
        # (0.23 em) after the dot and sits on the same baseline; its cap height sets the top.
        start = x1 + 230
        top, bottom = -726 - pad, 12 + pad
        (BRAND / f'logo-wordmark{suffix}.svg').write_text(
            svg(
                (x0 - pad, top, start + name_width - x0 + 2 * pad, bottom - top),
                f'<path fill="{c["ink"]}" d="{a}"/>\n<path fill="{c["dot"]}" d="{dot}"/>\n'
                f'<path fill="{c["ink"]}" transform="translate({fmt(start)} 0)" d="{name}"/>\n',
            )
        )

    # The favicon: a bigger dot, and a tile that contrasts with the browser's tab bar: the dark
    # theme's tile on a light bar, the light theme's tile on a dark bar.
    fa, fdot, fbox = mark(FAVICON_DOT)
    for mode, file in (('conventional', 'favicon.svg'), ('shariah', 'favicon-shariah.svg')):
        light, dark = colours[mode, 'light'], colours[mode, 'dark']
        style = (
            '<style>\n'
            f'  .tile {{ fill: {dark["surface"]}; }} .a {{ fill: {dark["ink"]}; }} .dot {{ fill: {dark["dot"]}; }}\n'
            '  @media (prefers-color-scheme: dark) {\n'
            f'    .tile {{ fill: {light["surface"]}; }} .a {{ fill: {light["ink"]}; }} .dot {{ fill: {light["dot"]}; }}\n'
            '  }\n'
            '</style>\n'
        )
        (PUBLIC / file).write_text(svg((0, 0, 32, 32), tiled(fa, fdot, fbox, 32, 0.78, 7, None, None, None, classes=True), extra=style))

    # Flat sources for the PNG and ICO fallbacks (scripts/brand/render-icons.mjs): the favicon's
    # light-bar tile with rounded corners, and a full-bleed square for the touch and app icons
    # (iOS and Android round or mask the corners themselves; the mark stays inside the safe zone).
    d = colours['conventional', 'dark']
    (BRAND / 'icon-favicon.svg').write_text(svg((0, 0, 32, 32), tiled(fa, fdot, fbox, 32, 0.78, 7, d['surface'], d['ink'], d['dot'])))
    (BRAND / 'icon-square.svg').write_text(svg((0, 0, 1000, 1000), tiled(fa, fdot, fbox, 1000, 0.56, 0, d['surface'], d['ink'], d['dot'])))

    # The mark's paths for the <Logo /> component, which colours them from the theme.
    (WEB / 'resources/js/components/logo-paths.js').write_text(
        '// Generated by scripts/brand/build-logo.py from Geist Bold: do not edit by hand.\n'
        "// The Amanah P2P mark, \"a.\": the \"a\" and the dot as paths, and the ink's box in font units (1000 = 1 em).\n"
        f"export const MARK_VIEWBOX = '{fmt(x0)} {fmt(y0)} {fmt(x1 - x0)} {fmt(y1 - y0)}';\n"
        f'export const MARK_WIDTH = {fmt(x1 - x0)};\n'
        f'export const MARK_HEIGHT = {fmt(y1 - y0)};\n'
        f"export const A_PATH = '{a}';\n"
        f"export const DOT_PATH = '{dot}';\n"
    )
    print('mark box', [round(v, 1) for v in box], 'name width', round(name_width))


if __name__ == '__main__':
    main()

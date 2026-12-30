"""Builds the county's custom Font Awesome icons into web fonts.

Used by scripts/meck-fa-from-theme.py. The shapes are in
scripts/data/fa-custom-icons.txt, copied from the MeckNC.gov Kit's custom
icons on fontawesome.com: one line per icon and style,
"name-style#viewBox#paths", paths separated by "~", each "S:" (duotone
secondary), "P:" (duotone primary) or "M:" (single) then the SVG path.

Three fonts, added to Font Awesome's own Solid, Regular and Duotone styles (an
extra @font-face for the same family, limited by unicode-range to these
code points), so the icons are picked like any other icon. Built like
Font Awesome's: 512 units per em, baseline 448 down from the top
of the 512 box, width from the viewBox. In the duotone font the code point
draws the primary layer and the same code point in stylistic set 1 (ss01)
the secondary layer, as Font Awesome 7 Duotone does. WOFF (zlib),
since no Brotli encoder is available for WOFF2.
"""

import os

from fontTools.feaLib.builder import addOpenTypeFeaturesFromString
from fontTools.fontBuilder import FontBuilder
from fontTools.pens.cu2quPen import Cu2QuPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.svgLib.path import parse_path

# Font Awesome style key: (font name, file, shape set, duotone).
STYLES = {
    "solid": ("Custom Solid", "fa-custom-solid.woff", "solid", False),
    "duotone": ("Custom Duotone", "fa-custom-duotone.woff", "duotone", True),
}
# Private-use code points not used by Font Awesome, one per icon, by name.
FIRST_CODE = 0xE9C0


def read(path):
    icons = {}
    for line in open(path, encoding="utf-8").read().split("\n"):
        if not line.strip():
            continue
        full, box, paths = line.split("#", 2)
        name, style = full.rsplit("-", 1)
        width = int(float(box.split()[2]))
        layers = {}
        for part in paths.split("~"):
            layers[part[0]] = part[2:]
        icons.setdefault(name, {})[style] = (width, layers)
    return icons


def glyph(d, width):
    pen = TTGlyphPen(None)
    parse_path(d, TransformPen(Cu2QuPen(pen, max_err=0.5, reverse_direction=True), (1, 0, 0, -1, 0, 448)))
    return pen.glyph(), width


def build(icons, style_key, out_path):
    family, _, short, duotone = STYLES[style_key]
    names = sorted(icons)
    order = [".notdef"]
    glyphs = {".notdef": TTGlyphPen(None).glyph()}
    metrics = {".notdef": (512, 0)}
    cmap = {}
    ligatures = []
    for i, name in enumerate(names):
        code = FIRST_CODE + i
        width, layers = icons[name][short]
        gname = "u%04X" % code
        main = layers.get("P") or layers.get("M")
        glyphs[gname], adv = glyph(main, width)
        metrics[gname] = (adv, 0)
        order.append(gname)
        cmap[code] = gname
        if duotone and "S" in layers:
            sname = gname + ".secondary"
            glyphs[sname], adv = glyph(layers["S"], width)
            metrics[sname] = (adv, 0)
            order.append(sname)
            ligatures.append((gname, sname))
    fb = FontBuilder(512, isTTF=True)
    fb.setupGlyphOrder(order)
    fb.setupCharacterMap(cmap)
    fb.setupGlyf(glyphs)
    for gname, (adv, _) in metrics.items():
        bounds = getattr(glyphs[gname], "xMin", 0)
        metrics[gname] = (adv, bounds)
    fb.setupHorizontalMetrics(metrics)
    fb.setupHorizontalHeader(ascent=448, descent=-64)
    fb.setupNameTable({"familyName": "Meck FA " + family, "styleName": "Regular"})
    fb.setupOS2(sTypoAscender=448, sTypoDescender=-64, usWinAscent=448, usWinDescent=64)
    fb.setupPost()
    if ligatures:
        rules = "\n".join("  sub %s by %s;" % (g, s) for g, s in ligatures)
        addOpenTypeFeaturesFromString(fb.font, "feature ss01 {\n" + rules + "\n} ss01;\n")
    fb.font.flavor = "woff"
    fb.save(out_path)
    return {name: "%x" % (FIRST_CODE + i) for i, name in enumerate(names)}


def build_all(data_path, webfont_dir):
    """Writes the fonts; returns ({style: file}, icons, unicode-range)."""
    icons = read(data_path)
    codes = {}
    files = {}
    for key, (_, file, _, _) in STYLES.items():
        codes = build(icons, key, os.path.join(webfont_dir, file))
        files[key] = file
    last = FIRST_CODE + len(icons) - 1
    urange = "U+%X-%X" % (FIRST_CODE, last)
    rows = {}
    for name, code in codes.items():
        label = " ".join(part.capitalize() for part in name.split("-"))
        rows[name] = (label, code, list(STYLES))
    return files, rows, urange

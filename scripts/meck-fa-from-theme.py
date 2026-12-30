#!/usr/bin/env python3
"""Fills Meck Font Awesome's drop-in folder from the meck theme's Pro build.

  python3 scripts/meck-fa-from-theme.py

The meck theme already ships the county's licensed Font Awesome Pro (its
build copies it from the @fortawesome/fontawesome-pro package into
docroot/themes/custom/meck/dist/fontawesome). This copies its Solid, Regular,
Light, Thin, Duotone and Brands fonts into docroot/modules/custom/pid_ws/
meck_fontawesome/fontawesome/webfonts and writes index.json, catalog.json and
css/meck-fa-fonts.css, as the module's own build step (fa-build.php) does
from a Pro "for the web" zip. Nothing is downloaded.

Icon names and code points come from the theme's fontawesome.min.css and
brands.min.css. Labels and search words are kept from the existing catalog
where an icon was already there; new icons get a label from their name.
Duotone is marked "layer": "ss01": Font Awesome 7 draws the secondary layer
as the same code point in stylistic set 1 (Font Awesome 6 used a ligature).
Icons with no Duotone shape (letters, digits, simple arrows) are listed in
scripts/data/fa-no-duotone.txt and left out of that style.

The county's own icons (the MeckNC.gov Kit's custom icons, shapes in
scripts/data/fa-custom-icons.txt) are built into three more fonts by
scripts/meck_fa_custom.py and added to the Solid, Regular and Duotone styles: a
second @font-face for the same font name, limited to their code points.
"""

import json
import os
import re
import shutil
import sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
THEME = os.path.join(ROOT, "docroot/themes/custom/meck/dist/fontawesome")
MODULE = os.path.join(ROOT, "docroot/modules/custom/pid_ws/meck_fontawesome")
DROP = os.path.join(MODULE, "fontawesome")

# Style => (label, font file, weight). Classic styles hold every classic icon.
STYLES = {
    "solid": ("Solid", "fa-solid-900.woff2", 900),
    "light": ("Light", "fa-light-300.woff2", 300),
    "thin": ("Thin", "fa-thin-100.woff2", 100),
    "duotone": ("Duotone", "fa-duotone-900.woff2", 900),
    "brands": ("Brands", "fa-brands-400.woff2", 400),
}
CLASSIC = ["solid", "light", "thin", "duotone"]
# Regular is not shipped (Mike, Dec. 30, 2026): those icons are drawn in Solid.
ALIASES = {"solid": ["regular"]}
DUOTONE = {"duotone"}
# The small font of the County icon set, per style.
SET_FILES = {"solid": "fa-set-solid.woff2", "brands": "fa-set-brands.woff2"}


def county_set():
    """The County icon set (scripts/data/fa-county-set.txt), by style."""
    out = {"solid": [], "brands": []}
    style = "solid"
    for line in open(os.path.join(ROOT, "scripts/data/fa-county-set.txt"), encoding="utf-8"):
        name = line.strip()
        if name == "brands":
            style = name
        elif name and not name.startswith("#"):
            out[style].append(name)
    return out


def set_font(source, codes, target):
    """Writes a font with only these characters."""
    from fontTools import subset
    options = subset.Options()
    options.flavor = "woff2"
    options.layout_features = []
    font = subset.load_font(source, options)
    subsetter = subset.Subsetter(options)
    subsetter.populate(unicodes=codes)
    subsetter.subset(font)
    subset.save_font(font, target, options)


def parse(path):
    """Icon name => code point (hex) from a Font Awesome 7 stylesheet."""
    out = {}
    text = open(path, encoding="utf-8").read()
    for selectors, value in re.findall(r'([^{}]+)\{--fa:"([^"]*)"', text):
        if value.startswith("\\"):
            escaped = value[1:]
            hexpart = re.match(r"[0-9a-fA-F]{1,6}", escaped)
            if hexpart:
                code = hexpart.group(0).lower()
            elif len(escaped) == 1:
                code = "%x" % ord(escaped)
            else:
                continue
        elif len(value) == 1:
            code = "%x" % ord(value)
        else:
            continue
        for selector in selectors.split(","):
            match = re.fullmatch(r"\s*\.fa-([a-z0-9-]+)\s*", selector)
            if match:
                out[match.group(1)] = code
    return out


def version(path):
    match = re.search(r"Font Awesome Pro ([0-9.]+)", open(path, encoding="utf-8").read(2000))
    return match.group(1) if match else ""


def label(name):
    return " ".join(part.capitalize() for part in name.split("-"))


def main():
    core_css = os.path.join(THEME, "css/fontawesome.min.css")
    brands_css = os.path.join(THEME, "css/brands.min.css")
    for needed in [core_css, brands_css] + [os.path.join(THEME, "webfonts", s[1]) for s in STYLES.values()]:
        if not os.path.isfile(needed):
            print("Missing from the theme build: " + needed)
            return 1
    ver = version(core_css)
    if not ver:
        print("The theme's Font Awesome is not Pro; nothing changed.")
        return 1
    brands = parse(brands_css)
    classic = {n: c for n, c in parse(core_css).items() if n not in brands}

    old = {}
    old_file = os.path.join(DROP, "catalog.json")
    if os.path.isfile(old_file):
        old = json.load(open(old_file, encoding="utf-8")).get("icons", {})

    no_duotone = set()
    no_duo_file = os.path.join(ROOT, "scripts/data/fa-no-duotone.txt")
    if os.path.isfile(no_duo_file):
        for line in open(no_duo_file, encoding="utf-8"):
            if line.strip() and not line.startswith("#"):
                no_duotone.add(line.strip())

    icons = {}
    for name, code in sorted(classic.items()):
        icons[name] = (code, [s for s in CLASSIC if not (s in DUOTONE and name in no_duotone)])
    for name, code in sorted(brands.items()):
        icons[name] = (code, ["brands"])

    catalog_icons = {}
    index_icons = {}
    for name in sorted(icons):
        code, styles = icons[name]
        previous = old.get(name)
        text = previous[0] if previous else label(name)
        words = previous[3] if previous and len(previous) > 3 else text.lower()
        catalog_icons[name] = [text, code, styles, words]
        index_icons[name] = [text, code, styles]

    counts = {key: sum(1 for c, s in icons.values() if key in s) for key in STYLES}
    styles = {
        key: {"label": lab, "file": file, "weight": weight, "duotone": key in DUOTONE, "count": counts[key]}
        for key, (lab, file, weight) in STYLES.items()
    }
    for key in DUOTONE:
        styles[key]["layer"] = "ss01"

    # The county's custom icons.
    custom_files, custom_rows, custom_range = {}, {}, ""
    county = []
    custom_data = os.path.join(ROOT, "scripts/data/fa-custom-icons.txt")
    head = {"edition": "pro", "version": ver, "source": "meck theme dist/fontawesome (Font Awesome Pro, county license)"}

    os.makedirs(os.path.join(DROP, "webfonts"), exist_ok=True)
    for name in os.listdir(os.path.join(DROP, "webfonts")):
        os.remove(os.path.join(DROP, "webfonts", name))
    for _, file, _ in STYLES.values():
        shutil.copyfile(os.path.join(THEME, "webfonts", file), os.path.join(DROP, "webfonts", file))
    if os.path.isfile(custom_data):
        sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
        import meck_fa_custom
        custom_files, custom_rows, custom_range = meck_fa_custom.build_all(custom_data, os.path.join(DROP, "webfonts"))
        for name, (text, code, cstyles) in custom_rows.items():
            if name in index_icons:
                print("Custom icon name already in Font Awesome, skipped: " + name)
                continue
            index_icons[name] = [text, code, cstyles]
            county.append(name)
            catalog_icons[name] = [text, code, cstyles, text.lower() + " custom county"]
            for key in cstyles:
                styles[key]["count"] += 1
    # The County set: a small font per style, and its names for the pickers.
    names = county_set()
    set_ranges = {}
    for key, file in SET_FILES.items():
        unknown = [n for n in names[key] if n not in index_icons or key not in index_icons[n][2]]
        if unknown:
            print("Not in Font Awesome " + key + ": " + ", ".join(unknown))
            return 1
        codes = sorted({int(index_icons[n][1], 16) for n in names[key] if n not in custom_rows})
        set_font(os.path.join(DROP, "webfonts", STYLES[key][1]), codes, os.path.join(DROP, "webfonts", file))
        set_ranges[key] = ", ".join("U+%X" % c for c in codes)
    head["set"] = sorted(names["solid"])
    head["set_brands"] = sorted(names["brands"])
    with open(os.path.join(DROP, "index.json"), "w", encoding="utf-8") as handle:
        json.dump(dict(head, styles=styles, county=sorted(custom_rows), icons=index_icons), handle, separators=(",", ":"))
    with open(os.path.join(DROP, "catalog.json"), "w", encoding="utf-8") as handle:
        json.dump(dict(head, styles=styles, county=sorted(custom_rows), icons=catalog_icons), handle, separators=(",", ":"))
    with open(os.path.join(DROP, "LICENSE.txt"), "w", encoding="utf-8") as handle:
        handle.write(
            "Font Awesome Pro " + ver + " by Fonticons, Inc. (https://fontawesome.com)\n\n"
            "Commercial License (https://fontawesome.com/license), held by Mecklenburg County.\n"
            "These files are copied from the meck theme's build of the licensed\n"
            "@fortawesome/fontawesome-pro package (scripts/meck-fa-from-theme.py).\n"
            "Do not redistribute outside the county's sites.\n"
        )

    css = ["/* Generated by scripts/meck-fa-from-theme.py from Font Awesome Pro " + ver + " (meck theme build). Do not edit. */"]
    custom_css = []
    for key, file in custom_files.items():
        custom_css += [
            "/* County custom icons, drawn as part of the " + key + " style. */",
            "@font-face {",
            '  font-family: "Meck FA ' + key + '";',
            "  font-style: normal;",
            "  font-weight: " + str(STYLES[key][2]) + ";",
            "  font-display: swap;",
            '  src: url("../fontawesome/webfonts/' + file + '") format("woff");',
            "  unicode-range: " + custom_range + ";",
            "}",
        ]
    fonts = [(key, file, weight, "woff2") for key, (_, file, weight) in STYLES.items()]
    for key, file, weight, fmt in fonts:
        css += [
            "@font-face {",
            '  font-family: "Meck FA ' + key + '";',
            "  font-style: normal;",
            "  font-weight: " + str(weight) + ";",
            "  font-display: swap;",
            '  src: url("../fontawesome/webfonts/' + file + '") format("' + fmt + '");',
            "}",
            *[".meck-fa--" + old + ",\n#drupal-off-canvas-wrapper .meck-fa--" + old + "," for old in ALIASES.get(key, [])],
            ".meck-fa--" + key + ",",
            "#drupal-off-canvas-wrapper .meck-fa--" + key + " {",
            '  font-family: "Meck FA ' + key + '";',
            "  font-weight: " + str(weight) + ";",
            "}",
        ]
    # After the full fonts: a browser asks the last matching rule first, so a
    # page downloads a full font only for an icon outside these.
    css += custom_css
    for key, file in SET_FILES.items():
        css += [
            "/* The County icon set (scripts/data/fa-county-set.txt), " + key + ". */",
            "@font-face {",
            '  font-family: "Meck FA ' + key + '";',
            "  font-style: normal;",
            "  font-weight: " + str(STYLES[key][2]) + ";",
            "  font-display: swap;",
            '  src: url("../fontawesome/webfonts/' + file + '") format("woff2");',
            "  unicode-range: " + set_ranges[key] + ";",
            "}",
        ]
    with open(os.path.join(MODULE, "css/meck-fa-fonts.css"), "w", encoding="utf-8") as handle:
        handle.write("\n".join(css) + "\n")

    print("Font Awesome Pro %s: %d icons (%s)." % (ver, len(icons), ", ".join("%s %d" % (k, counts[k]) for k in STYLES)))
    if custom_rows:
        print("Custom: %d icons (%s) in %s, %s." % (len(custom_rows), ", ".join(sorted(custom_rows)), ", ".join(custom_files), custom_range))
    return 0


if __name__ == "__main__":
    sys.exit(main())

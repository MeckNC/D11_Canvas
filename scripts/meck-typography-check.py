#!/usr/bin/env python3
"""Lists text styles in the County's CSS that do not come from MeckNC Typography.

Rule (Mike, Jan. 1, 2027): all public text follows MeckNC Typography. Font,
size and line height come from its --meck-type-* values, never typed in.

  python3 scripts/meck-typography-check.py            count per file
  python3 scripts/meck-typography-check.py --list     every line
  python3 scripts/meck-typography-check.py NAME       only files with NAME in the path
"""
import collections
import glob
import os
import re
import sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'docroot')
SKIP = re.compile(r'uswds(\.full)?(\.min)?\.css|\.min\.css|/fontawesome/|/tests/|/libraries/|admin|oauth|miniorange|style-checker|meck_typography|meck_colors/|-editor|picker|reorder|canvas|settings|face-focus|dam-browser', re.I)
# Icons are not text.
ICON = re.compile(r'icon|chevron|svg|\bfa-|\.meck-fa|arrow|::(before|after)|glyph', re.I)
KEEP = {'inherit', '0', '1', '100%', '1em', 'normal'}


def main():
    words = [a for a in sys.argv[1:] if not a.startswith('--')]
    files = glob.glob(ROOT + '/themes/custom/meck_uswds/assets/css/*.css') + glob.glob(ROOT + '/modules/custom/**/*.css', recursive=True)
    count = collections.Counter()
    for path in sorted(files):
        name = os.path.relpath(path, ROOT)
        if SKIP.search(name) or (words and not any(w in name for w in words)):
            continue
        with open(path, encoding='utf-8', errors='ignore') as f:
            css = re.sub(r'/\*.*?\*/', lambda m: re.sub(r'[^\n]', ' ', m[0]), f.read(), flags=re.S)
        css = re.sub(r'@font-face\s*\{[^}]*\}', lambda m: re.sub(r'[^\n]', ' ', m[0]), css)
        rules = [(r.start(2), r.end(2)) for r in re.finditer(r'([^{}]+)\{([^{}]*)\}', css) if ICON.search(r[1].split(',')[-1].split()[-1])]
        for m in re.finditer(r'(?<![-\w])(line-height|font-size|font-family)\s*:\s*([^;}]+)', css):
            value = m[2].replace('!important', '').strip()
            if 'var(' in value or value in KEEP or 'FA solid' in value or any(a <= m.start() < b for a, b in rules):
                continue
            if m[1] == 'line-height' and re.fullmatch(r'(3[2-9]|[4-9]\d)px|([2-9](\.\d+)?)rem', value):
                # A tall fixed line height centers a control.
                continue
            count[name] += 1
            if '--list' in sys.argv:
                print(f'{name}:{css.count(chr(10), 0, m.start()) + 1}: {m[1]}: {value}')
    if '--list' not in sys.argv:
        for name, n in count.most_common():
            print(f'{n:4} {name}')
    print(f'{sum(count.values())} typed-in text styles in {len(count)} files.')


if __name__ == '__main__':
    main()

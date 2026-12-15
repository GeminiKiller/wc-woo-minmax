"""Extract gettext strings for the wc-minmax-qty text domain into a .pot file.

Usage: python3 bin/make-pot.py . languages/wc-minmax-qty.pot
"""
import re, sys, os, datetime
root, out = sys.argv[1], sys.argv[2]
FUN = r"(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)"
STR = r"'((?:[^'\\]|\\.)*)'"
pat = re.compile(FUN + r"\(\s*" + STR + r"\s*,\s*'wc-minmax-qty'\s*\)", re.S)
tc = re.compile(r"/\*\s*translators:(.*?)\*/", re.S)
entries = {}
order = []
files = []
for d, _, fs in os.walk(root):
    if any(x in d for x in ('/.git', '/tests', '/vendor', '/node_modules')):
        continue
    files += [os.path.join(d, f) for f in fs if f.endswith('.php') and f != 'uninstall.php']
for path in sorted(files):
    src = open(path, encoding='utf-8').read()
    rel = os.path.relpath(path, root)
    for m in pat.finditer(src):
        s = m.group(1).replace("\\'", "'").replace('\\\\', '\\')
        line = src.count('\n', 0, m.start()) + 1
        before = src[max(0, m.start() - 400):m.start()]
        cm = list(tc.finditer(before))
        comment = None
        if cm and before[cm[-1].end():].count('\n') <= 2:
            comment = ' '.join(cm[-1].group(1).split())
        if s not in entries:
            entries[s] = {'refs': [], 'comment': comment}
            order.append(s)
        entries[s]['refs'].append(f'{rel}:{line}')
        if comment and not entries[s]['comment']:
            entries[s]['comment'] = comment
# Plugin header.
head = open(os.path.join(root, 'wc-minmax-qty.php'), encoding='utf-8').read()
for key in ('Plugin Name', 'Description'):
    m = re.search(r'\*\s*' + key + r':\s*(.+)', head)
    s = m.group(1).strip()
    entries.setdefault(s, {'refs': ['wc-minmax-qty.php'], 'comment': key + ' of the plugin'})
    if s not in order: order.insert(0, s)
def q(s): return '"' + s.replace('\\', '\\\\').replace('"', '\\"') + '"'
with open(out, 'w', encoding='utf-8') as f:
    f.write('# Copyright (C) 2026 GeminiKiller\n# This file is distributed under the MIT license.\nmsgid ""\nmsgstr ""\n')
    f.write('"Project-Id-Version: Min/Max Quantities for WooCommerce\\n"\n"MIME-Version: 1.0\\n"\n"Content-Type: text/plain; charset=UTF-8\\n"\n"Content-Transfer-Encoding: 8bit\\n"\n')
    f.write('"POT-Creation-Date: ' + datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%S+00:00') + '\\n"\n"X-Domain: wc-minmax-qty\\n"\n')
    for s in order:
        e = entries[s]
        f.write('\n')
        if e['comment']: f.write('#. translators:' + e['comment'] + '\n' if not e['comment'].endswith('plugin') else '#. ' + e['comment'] + '\n')
        f.write('#: ' + ' '.join(e['refs']) + '\n')
        if '%' in s: f.write('#, php-format\n')
        f.write('msgid ' + q(s) + '\nmsgstr ""\n')
print(len(order), 'strings')

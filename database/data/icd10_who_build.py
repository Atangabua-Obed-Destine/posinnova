"""Builds database/data/icd10_who_2019.tsv, the full WHO ICD-10 used by every clinic (App\\Utils\\ClinicIcd10).

Sources (WHO, https://icdcdn.who.int/icd10/index.html):
  - icd102019enMeta.zip  -> icd102019syst_codes.txt   ICD-10 2019 (with the COVID-19 updates), English titles
  - icd102008fr.xml.zip  -> icd102008fr.xml           ICD-10 2008 in French (ClaML), the latest French WHO edition

Run:  python -I icd10_who_build.py <folder holding both unzipped files> <output .tsv>

Output, one line per code, tab separated: code, terminal (1 = no subdivisions, can be coded), English title, French title.
A code added after 2008 has no French title in the WHO file: it comes from icd10_who_fr_extra.tsv (written for PosInnova).
"""
import os
import sys
import xml.etree.ElementTree as ET

src, out = sys.argv[1], sys.argv[2]


def find(name):
    for root, _dirs, files in os.walk(src):
        if name in files:
            return os.path.join(root, name)
    raise SystemExit('missing ' + name)


def text(el):
    """A label's words, without the dagger / asterisk cross-reference codes (<Reference>) printed after a title."""
    parts = [el.text or '']
    for ch in el:
        if ch.tag != 'Reference':
            parts.append(text(ch))
        parts.append(ch.tail or '')
    return ' '.join(''.join(parts).split())


# French subdivision titles printed under their heading ("Choléra" / "A Vibrio cholerae 01..."): read with the heading
FRAGMENT_START = ('A ', 'À ', 'Au ', 'Aux ', 'Avec ', 'Sans ', 'Due ', 'Dû ', 'Dus ', 'Dues ', 'Par ', 'Chez ', 'Selon ')


def lower_first(s):
    return s[:1].lower() + s[1:] if s[1:2].islower() or s[1:2] == ' ' else s


# ---- French: explicit classes, plus the 4th-character subdivisions given once for a group (ModifierClass)
tree = ET.parse(find('icd102008fr.xml'))
root = tree.getroot()
fr = {}
mods = {}  # modifier code -> {'.0': label}
for mc in root.iter('ModifierClass'):
    code = mc.get('code') or ''
    for rb in mc.findall('Rubric'):
        if rb.get('kind') == 'preferred':
            mods.setdefault(mc.get('modifier'), {})[code] = text(rb.find('Label'))
modified = {}
generated = set()  # French titles already written as "heading : subdivision"
for c in root.iter('Class'):
    if c.get('kind') != 'category':
        continue
    code = c.get('code')
    for rb in c.findall('Rubric'):
        if rb.get('kind') == 'preferred':
            fr[code] = text(rb.find('Label'))
    for mb in c.findall('ModifiedBy'):
        modified.setdefault(code, []).append(mb.get('code'))
for code, mlist in modified.items():
    for m in mlist:
        for sub, label in mods.get(m, {}).items():
            if not sub.startswith('.') or len(sub) != 2:
                continue  # 5th characters are optional extensions: not used
            full = code + sub
            if full not in fr and code in fr:
                fr[full] = fr[code] + ' : ' + lower_first(label)
                generated.add(full)

# ---- codes added after 2008: French titles written for PosInnova (icd10_who_fr_extra.tsv, next to this script)
extra = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'icd10_who_fr_extra.tsv')
with open(extra, encoding='utf-8') as fh:
    for line in fh:
        if line.startswith('#') or '\t' not in line:
            continue
        code, title = line.rstrip('\n').split('\t', 1)
        if code not in fr:
            fr[code] = title.strip()
            generated.add(code)

# ---- English 2019: every code with its full title
rows = []
with open(find('icd102019syst_codes.txt'), encoding='utf-8') as fh:
    for line in fh:
        p = line.rstrip('\n').split(';')
        level, kind, code, title, sub = p[0], p[1], p[6], p[8], p[10]
        if level not in ('3', '4'):
            continue  # the 5th-character lines are optional national extensions
        terminal = '1' if kind == 'T' else '0'
        f = fr.get(code, '')
        parent = fr.get(code[:3], '')
        if f and parent and '.' in code and code not in generated:
            sub = ' '.join(sub.split())
            if sub and title != sub and title.endswith(sub):
                f = parent + ' : ' + lower_first(f)  # English prints "Heading: subdivision" here too
            elif f.startswith(FRAGMENT_START) or f[:1].islower():
                f = parent + ' ' + ('à ' + f[2:] if f.startswith('A ') else lower_first(f))
        rows.append((code, terminal, ' '.join(title.split()), f))

with open(out, 'w', encoding='utf-8', newline='\n') as fh:
    fh.write('# WHO ICD-10 2019 (English) + WHO ICD-10 2008 French titles. Built by icd10_who_build.py. code\tterminal\ten\tfr\n')
    for r in rows:
        fh.write('\t'.join(x.replace('\t', ' ') for x in r) + '\n')

missing = sum(1 for r in rows if not r[3])
print(len(rows), 'codes,', sum(1 for r in rows if r[1] == '1'), 'terminal,', missing, 'without a French title')

#!/usr/bin/env python3
"""Write a review table of a framework file, for the reviewer who signs it off.

Usage: dev/framework-review.py nistcsf2   (writes docs/frameworks/nistcsf2.md)
"""
import json
import os
import sys

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fid = sys.argv[1]
data = json.load(open(os.path.join(root, 'data', 'frameworks', fid + '.json')))
groups = {g['id']: g['name'] for g in data.get('groups', [])}
linked = [c for c in data['controls'] if c.get('checks')]
out = [
    '# ' + data['name'] + ' mapping for review',
    '',
    'Generated from `data/frameworks/' + fid + '.json` (revision ' + str(data['revision']) + ') by '
    '`dev/framework-review.py`. Do not edit by hand.',
    '',
    '**Scope line:** ' + data['scope'],
    '',
    '**Review:** ' + (data.get('review', {}).get('reviewer') or 'not signed off yet')
    + ((', ' + data['review']['date']) if data.get('review', {}).get('date') else ''),
    '',
    str(len(data['controls'])) + ' controls: ' + str(len(linked)) + ' checked in Moodle, '
    + str(len(data['controls']) - len(linked)) + ' outside Moodle.',
    '',
    '## Checked in Moodle',
    '',
    '| Control | Checks (rule) | What the checks cover |',
    '| --- | --- | --- |',
]
for c in linked:
    out.append('| **' + c['id'] + '** ' + c['title'] + ' | ' + ', '.join('`' + x + '`' for x in c['checks'])
               + ' (' + c.get('rule', 'all') + ') | ' + c.get('note', '') + ' |')
out += ['', '## Outside Moodle', '']
current = None
for c in data['controls']:
    if c.get('checks'):
        continue
    if c.get('group') != current:
        current = c.get('group')
        out += ['', '### ' + groups.get(current, current or ''), '', '| Control | Why outside Moodle |', '| --- | --- |']
    out.append('| **' + c['id'] + '** ' + c['title'] + ' | ' + c['outside'] + ' |')
os.makedirs(os.path.join(root, 'docs', 'frameworks'), exist_ok=True)
with open(os.path.join(root, 'docs', 'frameworks', fid + '.md'), 'w') as f:
    f.write('\n'.join(out) + '\n')

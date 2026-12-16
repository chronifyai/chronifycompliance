#!/usr/bin/env python3
# This file is part of Moodle - https://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

"""Design check: compare each designed report with its design board.

For each board in dev/design/boards, take a screenshot of the board's report area and of the same report drawn by the
plugin with the board's sample values (dev/design-preview.php, in the real Moodle page), at 1280 pixels wide. Writes
build/design/<board>.png (board, plugin, differences side by side) and prints the share of pixels that differ.

    python3 dev/design-check.py [--site=http://localhost:8000] [--only=RepAssignments,RepGrades] [--limit=3.0]

Needs Playwright with Chromium and a test site where /devlogin.php signs in as admin (dev/setup-testsite.sh).
Exits with 1 when a report differs more than --limit percent.
"""

import argparse
import os
import sys

from PIL import Image, ImageChops
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
FONTS = """<style>
@font-face{font-family:'Geist';src:url('file://%s/fonts/geist.woff2') format('woff2');font-weight:100 900}
@font-face{font-family:'Geist Mono';src:url('file://%s/fonts/geistmono.woff2') format('woff2');font-weight:100 900}
</style>""" % (ROOT, ROOT)


# Stage T boards drawn through dev/learner-preview.php with their fixtures.
STAGE_T = ('OfferPage', 'Features', 'FeaturesConfirm', 'FeatureOff', 'Plugins', 'UpgradeReady', 'RenewalResetV', 'RenewalWave', 'RecertConfirm', 'OverviewGrid', 'CRTrainingReset', 'LRTrainingHistory',
           'AskAnswer', 'AskNothing', 'AskWords', 'QuestionBuilder', 'DashGallery', 'DashView', 'Briefing', 'TeacherBlock', 'TeacherBlockV', 'ReachOut',
           'ExplainDismiss', 'CRLearnersV', 'AISettings', 'AILog', 'AIChat', 'AIChatFix', 'AIPlan', 'AIChatPermission',
           'AIChatSummary')


def board_html(path):
    """The board with the plugin's own Geist files instead of web fonts."""
    with open(path, encoding='utf-8') as f:
        html = f.read()
    html = html.replace('<link rel="preconnect" href="https://fonts.googleapis.com">', '')
    html = html.replace('<link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700;800'
                        '&family=Geist+Mono:wght@400;500;600&display=swap" rel="stylesheet">', '')
    html = html.replace('<script src="./support.js"></script>', '')
    return html.replace('</head>', FONTS + '</head>', 1)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--site', default='http://localhost:8000')
    parser.add_argument('--only', default='')
    parser.add_argument('--limit', type=float, default=4.0)
    args = parser.parse_args()
    boards = sorted(f[:-8] for f in os.listdir(os.path.join(HERE, 'design', 'boards')) if f.endswith('.dc.html'))
    if args.only:
        boards = [b for b in boards if b in args.only.split(',')]
    out = os.path.join(ROOT, 'build', 'design')
    os.makedirs(out, exist_ok=True)
    failed = []
    with sync_playwright() as p:
        browser = p.chromium.launch()
        page = browser.new_page(viewport={'width': 1280, 'height': 1000})
        page.route('**/fonts.googleapis.com/**', lambda r: r.abort())
        page.route('**/fonts.gstatic.com/**', lambda r: r.abort())
        page.goto(args.site + '/devlogin.php')
        for board in boards:
            tmp = os.path.join(out, board + '.board.html')
            with open(tmp, 'w', encoding='utf-8') as f:
                f.write(board_html(os.path.join(HERE, 'design', 'boards', board + '.dc.html')))
            page.goto('file://' + tmp)
            page.wait_for_timeout(300)
            a = os.path.join(out, board + '.a.png')
            # A board of the teacher block is its aside; a board drawn as a printed page has no main: its page is the
            # first box.
            box = page.evaluate("(() => { const p = document.querySelector('aside[aria-label=\"Chronify.Compliance\"]')"
                                " || (document.querySelector('main') ? null"
                                " : document.querySelector('x-dc > div, body > div'));"
                                " if (p) { const r = p.getBoundingClientRect(); return [r.left, r.top, r.width, r.height]; }"
                                " return null; })()") or None
            if box is None:
                box = page.evaluate("(() => { const m = document.querySelector('main').getBoundingClientRect();"
                                " const s = (document.querySelector('main > section') || document.querySelector('main').lastElementChild)"
                                ".getBoundingClientRect();"
                                " return [m.left, m.top, m.width, s.bottom - m.top]; })()")
            page.set_viewport_size({'width': 1280, 'height': int(box[1] + box[3]) + 10})
            page.screenshot(path=a, clip={'x': box[0], 'y': box[1], 'width': box[2], 'height': box[3]})
            page.set_viewport_size({'width': 1280, 'height': 1000})
            preview = 'learner-preview' if board.startswith(('LR', 'CR', 'Notif')) or board in STAGE_T else 'design-preview'
            page.goto(args.site + '/local/chronifycompliance/dev/%s.php?board=%s' % (preview, board))
            page.add_style_tag(content='nav.navbar.fixed-top, .btn-footer-popover, [data-region="footer-container-popover"]'
                                       '{display:none !important}')
            page.wait_for_timeout(500)
            b = os.path.join(out, board + '.b.png')
            if not page.locator('.lcc-designed').count():
                print('%-20s no preview (no fixture for this board)' % board)
                os.remove(a)
                os.remove(tmp)
                continue
            # Ask boards draw the Ask strip at the top of main: take it with the screen.
            # A chat beside a report has the side menu folded to a rail, which the board draws outside main.
            box = page.evaluate("(() => { const d = document.querySelector('.lcc-designed').getBoundingClientRect();"
                                " const t = document.querySelector('.lcc-ask-strip');"
                                " const r = document.querySelector('.lcc-chat-rail');"
                                " const left = r ? r.getBoundingClientRect().right : d.left;"
                                " const top = t ? t.getBoundingClientRect().top + window.scrollY : d.top + window.scrollY;"
                                " return [left, top, d.right - left, d.bottom + window.scrollY - top]; })()")
            page.set_viewport_size({'width': 1280, 'height': int(box[1] + box[3]) + 10})
            page.screenshot(path=b, clip={'x': box[0], 'y': box[1], 'width': box[2], 'height': box[3]})
            page.set_viewport_size({'width': 1280, 'height': 1000})
            ia, ib = Image.open(a).convert('RGB'), Image.open(b).convert('RGB')
            # Allow the frame to sit a pixel or two apart (the board's side menu is 220 to 222 pixels wide).
            w, h = min(ia.width, ib.width) - 4, min(ia.height, ib.height) - 4
            best = None
            for dx in range(-2, 3):
                for dy in range(-2, 3):
                    ca = ia.crop((2, 2, 2 + w, 2 + h))
                    cb = ib.crop((2 + dx, 2 + dy, 2 + dx + w, 2 + dy + h))
                    d = ImageChops.difference(ca, cb).convert('L').point(lambda v: 255 if v > 64 else 0)
                    n = sum(1 for v in d.tobytes() if v)
                    if best is None or n < best[0]:
                        best = (n, d)
            diff = best[1]
            share = 100.0 * best[0] / (w * h)
            sheet = Image.new('RGB', (w * 3 + 20, max(ia.height, ib.height)), 'white')
            sheet.paste(ia, (0, 0))
            sheet.paste(ib, (w + 10, 0))
            sheet.paste(Image.merge('RGB', (diff, Image.new('L', diff.size, 0), Image.new('L', diff.size, 0))), (2 * w + 20, 0))
            sheet.save(os.path.join(out, board + '.png'))
            os.remove(a)
            os.remove(b)
            os.remove(tmp)
            sizes = 'board %dx%d, plugin %dx%d' % (ia.width, ia.height, ib.width, ib.height)
            print('%-20s %5.2f%% of pixels differ (%s)' % (board, share, sizes))
            if share > args.limit or abs(ia.height - ib.height) > 24:
                failed.append(board)
        browser.close()
    if failed:
        print('Differs from its board: ' + ', '.join(failed))
        sys.exit(1)


if __name__ == '__main__':
    main()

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
"""Take the Help page screenshots from the demo data of the local test site.

Each image is the plugin's main area of one screen, 1060 pixels wide, saved as a 256 colour PNG in pix/help.
For each image the script prints the boxes of the elements the Help text points at, in image pixels, so the
markers in help/en/*.json can be placed on them.

Usage (test site running, an administrator can log in at /devlogin.php):
    python3 dev/help-screenshots.py [--base=http://localhost:8000] [--only=overview,course]

Needs Playwright (pip install playwright, playwright install chromium) and Pillow.
"""

import argparse
import io
import json
import os

from PIL import Image
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, '..', 'pix', 'help')
PLUGIN = '/local/chronifycompliance/'

# Image name: page, steps after loading, region to keep, elements to report.
SHOTS = {
    'overview': ('index.php', [], '.lcc-main', ['[data-region="score"]', '.lcc-ruler', '[data-region="top-actions"]',
                                                '[data-region="courses-week"]', '[data-group="learning"]', '[data-group="site"]',
                                                '[data-group="plugin"]']),
    'overviewpanels': ('index.php', [], '[data-group="learning"]', ['[data-panel="completion"]', '[data-panel="reports"]',
                                                                   '[data-panel="wave"]']),
    'completiondash': ('completion.php', [], '.lcc-main', ['[data-region="section-tabs"]', '[data-region="score"]',
                                                           '.lcc-criticals-actions', '.lcc-packs', '[data-region="top-actions"]',
                                                           '[data-region="stall"]', '[data-region="scorm-card"]']),
    'completion': ('completion.php?tab=courses', [], '.lcc-main', ['.lcc-head', '.lcc-stats', '.reportbuilder-wrapper',
                                                                   '[data-action="bulk"]']),
    'course': ('course.php?id=315&tab=problems', [], '.lcc-main', ['.lcc-head', '.lcc-tabs', '.lcc-stats', '.lcc-group', '[data-region="finding"]',
                                                    '.lcc-head-actions']),
    'scorm': ('scorm.php?cmid=1248', [], '.lcc-main', ['.lcc-head', '[data-region="package-card"]', '[data-region="evidence-card"]',
                                                       '[data-region="recommendation"]', '[data-region="delivery"]']),
    'fixhelp-choose': ('course.php?id=315&tab=problems', [('click', '[data-action="cc-fixforme"]'), ('wait', '.lcc-drawer [data-region="fix-help"]')],
                       '.lcc-drawer .modal-content', ['.lcc-fh-option-first', '.lcc-fh-option:not(.lcc-fh-option-first)']),
    'fixhelp-guided': ('course.php?id=315&tab=problems', [('click', '[data-action="cc-fixforme"]'), ('wait', '.lcc-drawer [data-region="fix-help"]'),
                                             ('click', '.lcc-drawer [data-fh-view="guided"]'), ('wait', '.lcc-drawer [data-region="fh-steps"]')],
                       '.lcc-drawer .modal-content', ['.lcc-fh-progress', '.lcc-fh-current', '.lcc-fh-values', '.lcc-fh-tick',
                                                      '.modal-footer [data-action="fh-check"]']),
    'fixhelp-expert': ('course.php?id=315&tab=problems', [('click', '[data-action="cc-fixforme"]'), ('wait', '.lcc-drawer [data-region="fix-help"]'),
                                             ('click', '.lcc-drawer [data-fh-view="expert"]'), ('wait', '.lcc-drawer [data-region="fh-email"]')],
                       '.lcc-drawer .modal-content', ['.lcc-fh-form fieldset', '.lcc-fh-row', '.lcc-fh-email',
                                                      '.modal-footer [data-action="fh-mail"]']),
    'securitydash': ('security.php', [], '.lcc-main', ['[data-region="section-tabs"]', '[data-region="score"]',
                                                       '.lcc-criticals-actions', '.lcc-packs', '[data-region="top-actions"]',
                                                       '.lcc-aside-cards']),
    'security': ('security.php?tab=checks', [], '.lcc-main', ['.lcc-head', '.lcc-stats', '.lcc-group', '[data-region="finding"]']),
    'frameworks': ('frameworks.php', [], '.lcc-main', ['[data-region="framework-tabs"]', '[data-region="framework-export"]',
                                                       '.lcc-summary-bar', '[data-region="framework-about"]',
                                                       '[data-region="framework-review"]', '[data-region="framework-controls"]']),
    'notifdash': ('notifications.php', [], '.lcc-main', ['.lcc-nt-tabs', '.lcc-nt-pause', '.lcc-nt-tiles5', '.lcc-nt-two .lcc-nt-panel',
                                                         '.lcc-nt-two .lcc-nt-panel + .lcc-nt-panel', '.lcc-nt-twowide .lcc-nt-panel',
                                                         '.lcc-nt-twowide .lcc-nt-panel + .lcc-nt-panel', '.lcc-nt-tiles4']),
    'notiflist': ('notifications.php?tab=list', [], '.lcc-main', ['.lcc-nt-filters', '.lcc-nt-switch', '.lcc-nt-default',
                                                                  '.lcc-nt-group:nth-of-type(3) .lcc-nt-learnernote', '.lcc-nt-edit']),
    'notifedit': ('notifications.php?tab=list&f=learner&edit=duesoon', [], '.lcc-nt-drawer', ['.lcc-nt-onrow', '.lcc-nt-pair',
                                                                                               '.lcc-nt-check', '.lcc-nt-preview',
                                                                                               '.lcc-nt-buttons', '.lcc-nt-dfoot']),
    'notiflog': ('notifications.php?tab=log', [], '.lcc-main', ['.lcc-nt-periods', '.lcc-nt-barend', '.lcc-nt-logtable thead',
                                                                '.lcc-nt-tablenote']),
    'notifcoverage': ('notifications.php?tab=coverage', [], '.lcc-main', ['.lcc-nt-covrow', '.lcc-nt-covrow:nth-of-type(3)',
                                                                          '.lcc-nt-covrow:nth-of-type(4)', '.lcc-nt-covrow:nth-of-type(7)',
                                                                          '.lcc-nt-cattable']),
    'catalog': ('reports.php', [], '.lcc-main', ['.lcc-catalog-recent', '.lcc-catalog-pinned', '[data-region="catalog-sort"]',
                                                 '[data-region="catalog-looks"]', '[data-region="catalog-grid"]']),
    'reports': ('reports.php?report=logins', [], '.lcc-main', ['.lcc-head', '.lcc-report-picker', '.lcc-seg', '[data-region="report-headlines"]',
                                                               'canvas', '[data-region="report-table"]']),
    'useraccess': ('reports.php?report=useraccess', [], '.lcc-main', ['.lcc-head', '[data-region="people-filters"]', '[data-region="templates"]',
                                                                      '[data-region="report-headlines"]', '[data-region="report-table"]']),
    'learnerreport': ('dev/learner-preview.php?board=LRSummaryV', [], '.lcc-main', ['.lcc-lr-chips', '[data-region="learner-export"]',
                                                                              '.lcc-lr-tabs', '[data-region="learner-verdict"]',
                                                                              '[data-region="learner-learning"]',
                                                                              '[data-region="learner-teaching"]']),
    'learnerexport': ('dev/learner-preview.php?board=LRExport', [], '.lcc-main', ['[data-region="learner-export-form"]',
                                                                              '.lcc-lr-a4wrap']),
    'coursereport': ('dev/learner-preview.php?board=CRSummaryV', [], '.lcc-main', ['.lcc-lr-chips', '[data-region="course-export"]',
                                                                             '.lcc-lr-tabs', '[data-region="course-numbers"]',
                                                                             '[data-region="course-steps"]', '.lcc-cr-two']),
    'coursemessage': ('dev/learner-preview.php?board=CRMessageV', [], '.lcc-main', ['.lcc-cr-msgbox', '.lcc-cr-msgtextwrap',
                                                                               '.lcc-cr-msgcheck', '.lcc-cr-msgfoot']),
    'courseprogress': ('reports.php?report=courseprogress', [], '.lcc-main', ['.lcc-pfilters-showby', '[data-region="report-headlines"]',
                                                                              '[data-region="report-table"]']),
    'designedreport': ('reports.php?report=assignments&x%5Bscope%5D=k5', [], '.lcc-main',
                       ['.lcc-dhead', '.lcc-dbar', '.lcc-dnums', '.lcc-dcard', '.lcc-dtable']),
    'renewals': ('dev/learner-preview.php?board=RenewalResetV', [], '.lcc-main',
                 ['.lcc-rn-search', '.lcc-rn-tools .lcc-rn-select', '.lcc-rn-months', '.lcc-rn-switch', '.lcc-rn-when',
                  '.lcc-rn-buttons .lcc-tp-btn-lime']),
    'recertconfirm': ('dev/learner-preview.php?board=RecertConfirm', [], '.lcc-main',
                      ['.lcc-rn-dialogtitle', '.lcc-rn-ptable', '.lcc-rn-pair', '.lcc-rn-buttons .lcc-tp-btn-lime']),
    'coursetrainingreset': ('dev/learner-preview.php?board=CRTrainingReset', [], '[data-region="course-ready"]',
                            ['.lcc-cr-resetstate', '.lcc-cr-check', '[data-action="ready-all"]', '[data-region="ready-button"]']),
    'plugins': ('dev/learner-preview.php?board=Plugins', [], '.lcc-main',
                ['.lcc-tp-tiles', '.lcc-tp-chips', '.lcc-tp-table', '.lcc-tp-cards']),
    'upgrade': ('dev/learner-preview.php?board=UpgradeReady', [], '.lcc-main',
                ['.lcc-tp-target', '.lcc-tp-plan', '.lcc-tp-table']),
    'required': ('required.php?search=refresher', [], '.local-chronifycompliance-renewals',
                 ['#lcc-required-search', '.generaltable th:nth-child(2)', '.generaltable th:nth-child(4)', '.local-chronifycompliance-renewals form[method="post"] .btn-primary']),
    'data': ('data.php', [], '.lcc-main', ['.lcc-head', '.lcc-head-actions', 'table', '.lcc-data-row']),
    'askanswer': ('dev/learner-preview.php?board=AskAnswer', [], '.lcc-main',
                  ['.lcc-ask-strip', '.lcc-ask-sentence', '.lcc-ask-lead', '.lcc-tp-tiles', '.lcc-tp-tablewrap',
                   '.lcc-ask-actions', '.lcc-ask-related']),
    'asknothing': ('dev/learner-preview.php?board=AskNothing', [], '.lcc-main',
                   ['.lcc-ask-understood', '.lcc-tp-tablewrap', '.lcc-ask-builder', '.lcc-tp-footnote']),
    'askwords': ('dev/learner-preview.php?board=AskWords', [], '.lcc-main',
                 ['.lcc-ask-addrow', '.lcc-tp-tablewrap', '.lcc-tp-secend']),
    'builder': ('dev/learner-preview.php?board=QuestionBuilder', [], '.lcc-main',
                ['.lcc-qb-sentence', '.lcc-qb-selects', '.lcc-qb-actions .lcc-tp-btn-lime', '.lcc-qb-preview', '.lcc-qb-table']),
    'dashgallery': ('dev/learner-preview.php?board=DashGallery', [], '.lcc-main',
                    ['.lcc-tp-headright', '.lcc-tp-seg', '.lcc-dg-card', '.lcc-dg-card:last-child']),
    'dashview': ('dev/learner-preview.php?board=DashView', [], '.lcc-main',
                 ['.lcc-tp-headright', '.lcc-dv-tiles', '.lcc-dv-why', '.lcc-dv-chart', '.lcc-dv-table']),
    'briefing': ('dev/learner-preview.php?board=Briefing', [], '.lcc-br',
                 ['.lcc-br-h1', '.lcc-br-tiles', '.lcc-br-list', '.lcc-br-ol', '.lcc-br-bars']),
    'courselearners': ('dev/learner-preview.php?board=CRLearnersV', [], '.lcc-main',
                       ['[data-region="learner-segments"]', 'td.lcc-cr-riskcell', '.lcc-cr-finish', '.lcc-cr-nextrow']),
    'riskwhy': ('dev/learner-preview.php?board=ExplainDismiss', [], '.lcc-cr-msg.lcc-why',
                ['.lcc-why-band', '.lcc-why-parts', 'textarea', '.lcc-why button[type="submit"]']),
    'coursecontent': ('dev/learner-preview.php?board=CRContent', [], '.lcc-main',
                      ['[data-region="content-numbers"]', '[data-region="content-segments"]', '.lcc-ct-row .lcc-ct-tag',
                       '.lcc-ct-row .lcc-ct-number', '.lcc-ct-row .lcc-ct-actions']),
    'renewalwave': ('dev/learner-preview.php?board=RenewalWave', [], '.lcc-wave',
                    ['.lcc-wave-busy', '.lcc-wave-bars', '.lcc-wave-table', '.lcc-wave-note']),
    'notifsequences': ('dev/learner-preview.php?board=NotifSequences', [], '.lcc-main',
                       ['.lcc-sq-site', '.lcc-nt-tiles4', '.lcc-sq-chips', '.lcc-sq-moved']),
    'reachout': ('dev/learner-preview.php?board=ReachOut', [], '.lcc-main',
                 ['.lcc-ro-chips', '.lcc-why-band', '.lcc-ro-actions .lcc-nt-btn-lime', '.lcc-ro-actions button']),
    'suggested': ('dev/learner-preview.php?board=CRTrainingV', [], '[data-region="course-suggested"]',
                  ['[data-region="course-suggested"] .lcc-ro-reason', '[data-region="course-suggested"] td.lcc-ro-right',
                   '[data-region="course-suggested"] .lcc-nt-btn']),
    'teacherblock': ('dev/learner-preview.php?board=TeacherBlockV', [], 'aside.lcc-tb',
                     ['.lcc-tb-ask', '.lcc-tb-tiles', '.lcc-tb-next', '.lcc-tb-button']),
}
HEIGHT = 760


def save(png: bytes, name: str) -> None:
    image = Image.open(io.BytesIO(png)).convert('RGB')
    image = image.quantize(colors=256, method=Image.Quantize.MEDIANCUT)
    image.save(os.path.join(OUT, name + '.png'), optimize=True)


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('--base', default='http://localhost:8000')
    parser.add_argument('--only', default='')
    args = parser.parse_args()
    only = [s for s in args.only.split(',') if s]
    os.makedirs(OUT, exist_ok=True)
    boxes = {}
    with sync_playwright() as p:
        browser = p.chromium.launch()
        page = browser.new_page(viewport={'width': 1280, 'height': 1000}, device_scale_factor=1)
        page.goto(args.base + '/devlogin.php')
        for name, (url, steps, region, marks) in SHOTS.items():
            if only and name not in only:
                continue
            page.goto(args.base + PLUGIN + url, wait_until='networkidle')
            page.wait_for_timeout(800)
            for action, selector in steps:
                if action == 'click':
                    page.locator(selector).first.click()
                else:
                    page.wait_for_selector(selector)
                page.wait_for_timeout(500)
            if steps:
                # Let panels finish sliding in.
                page.wait_for_timeout(1200)
            area = page.locator(region).first
            box = area.bounding_box()
            clip = {'x': box['x'], 'y': box['y'], 'width': box['width'], 'height': min(box['height'], HEIGHT)}
            save(page.screenshot(clip=clip, full_page=True), name)
            found = {}
            for selector in marks:
                element = page.locator(selector).first
                if element.count():
                    b = element.bounding_box()
                    if b:
                        found[selector] = [round(b['x'] - box['x']), round(b['y'] - box['y']), round(b['width']), round(b['height'])]
            boxes[name] = {'size': [round(clip['width']), round(clip['height'])], 'elements': found}
            print(name, json.dumps(boxes[name]))
        browser.close()


if __name__ == '__main__':
    main()

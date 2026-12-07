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
"""Takes the Marketplace screenshots in dev/marketplace/screenshots from a test site (the large site).

Usage:
    python3 dev/marketplace-screenshots.py [--base=http://localhost:8000] [--course=93] [--person=44938] [--scorm=1248]

Needs Playwright and a site where /devlogin.php signs in the administrator. Not part of the plugin release.
"""
import argparse
import os

from playwright.sync_api import sync_playwright

PLUGIN = '/local/chronifycompliance/'
OUT = os.path.join(os.path.dirname(__file__), 'marketplace', 'screenshots')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--base', default='http://localhost:8000')
    parser.add_argument('--course', default='93')
    parser.add_argument('--person', default='44938')
    parser.add_argument('--scorm', default='1248')
    args = parser.parse_args()
    shots = [
        ('01-overview', 'index.php'),
        ('02-completion', 'completion.php'),
        ('03-course-report', 'course.php?id=' + args.course),
        ('04-learner-report', 'person.php?id=' + args.person),
        ('05-scorm-panel', 'scorm.php?cmid=' + args.scorm),
        ('06-security', 'security.php'),
        ('07-frameworks', 'frameworks.php'),
        ('08-reports', 'reports.php'),
        ('09-overdue-training', 'reports.php?report=overduetraining'),
        ('10-ask', 'ask.php?q=how+many+people+are+overdue'),
        ('11-dashboard', 'dashboards.php?ready=firstweeks'),
        ('12-notifications', 'notifications.php'),
        ('13-notification-edit', 'notifications.php?tab=list&f=learner&edit=duesoon'),
    ]
    os.makedirs(OUT, exist_ok=True)
    for name in os.listdir(OUT):
        if name.endswith('.png'):
            os.remove(os.path.join(OUT, name))
    with sync_playwright() as p:
        browser = p.chromium.launch()
        page = browser.new_page(viewport={'width': 1280, 'height': 900})
        page.goto(args.base + '/devlogin.php')
        for name, url in shots:
            page.goto(args.base + PLUGIN + url, wait_until='networkidle')
            page.wait_for_timeout(800)
            page.screenshot(path=os.path.join(OUT, name + '.png'))
            print(name)
        phone = browser.new_page(viewport={'width': 390, 'height': 844}, device_scale_factor=2)
        phone.goto(args.base + '/devlogin.php')
        phone.goto(args.base + PLUGIN + 'index.php', wait_until='networkidle')
        phone.wait_for_timeout(800)
        phone.screenshot(path=os.path.join(OUT, '14-mobile-overview.png'))
        print('14-mobile-overview')
        browser.close()


if __name__ == '__main__':
    main()

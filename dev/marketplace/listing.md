# Moodle™ plugins directory listing (draft, not submitted)

Text and screenshots for the plugin's page at moodle.org/plugins. Nothing here ships in the ZIP.

## Plugin name

Chronify.Compliance

## Short description (one line)

One health score for your Moodle™ site: completion, SCORM, security and framework checks, with fixes you preview and can undo.

## Description

Chronify.Compliance checks the things that quietly go wrong on a Moodle™ site and helps you put them right.

**Courses learners can finish.** 17 completion checks find courses where learners can never complete, or complete
when they should not: missing conditions, pass grades nobody can reach, required activities learners cannot get to. The
learner diagnostic explains why one person has not completed a course. The course report shows one course in ten tabs,
with what to do next and a prepared message for the learners or teachers who need it.

**SCORM that reports what Moodle™ expects.** 12 checks read each package (version, SCOs, mastery score, authoring
tool) and what learners' attempts actually reported, then recommend the matching Moodle™ settings.

**A safer site.** 20 security checks cover administrator accounts, multi-factor authentication, password policy,
roles, exposed files, privacy settings, web services and known Moodle™ security issues. Guided fixes walk you
through each change and show it before anything is saved.

**Frameworks.** NIST CSF 2.0, GDPR and FERPA controls are mapped to the checks, so you can see which controls Moodle™
meets today and export the evidence as PDF or CSV. Controls that live outside Moodle™ are marked as such.

**Twelve reports** on active users, course progress, user access, course activity, completion rates, inactive
courses, enrolments, storage, plugin usage, SCORM, logins and site load. Course progress gives each learner a risk
score of stalling; both reports about people filter by any standard or custom profile field, and each administrator
can save filters as templates. They read the plugin's own summary tables, so they open in under a second even
on sites with millions of log rows.

**Built for large sites.** Installing starts no heavy work. Scans and data refreshes run in the background, in a
night window you choose, in small batches that can be paused at any time.

**Fixes you can trust.** Every fix is previewed, logged and can be undone. Nothing security related is applied
automatically.

Nothing is sent outside your site. Every screen meets WCAG 2.1 AA and works on a phone.

You are welcome to try it on a staging copy first: setup runs a quick first pass on 20 sample courses and the
site checks, so you see your score within a few minutes.

## Supported versions

Moodle™ 4.5, 5.0, 5.1, 5.2 and 5.3. PHP 8.1 or later. PostgreSQL, MySQL and MariaDB.

## Category and tags

- Category: Local plugins (local)
- Tags: compliance, completion, SCORM, security, GDPR, FERPA, NIST, reports, health check, site administration

## Links

- Source code: (repository URL)
- Bug tracker: (repository issues URL)
- Documentation: README.md and docs/ in the repository

## Screenshots and captions

| File | Caption |
| --- | --- |
| `screenshots/01-dashboard.png` | One health score for the site, with a score per pack and the weekly trend |
| `screenshots/02-completion.png` | Completion health of every course, with filters and bulk fixes |
| `screenshots/03-course-report.png` | A course's problems by severity, each with a fix you preview first |
| `screenshots/04-scorm-panel.png` | SCORM analysis: what the package reports and the settings that match |
| `screenshots/05-security.png` | Security findings by group, with guided setup for each fix |
| `screenshots/06-frameworks.png` | NIST CSF 2.0 controls, met or not, with the checks behind each |
| `screenshots/07-reports.png` | Course activity, one of twelve reports, with export to CSV, Excel and PDF |
| `screenshots/08-data-refresh.png` | When each dataset was refreshed, with Refresh now and Pause |
| `screenshots/09-mobile-dashboard.png` | Every screen works on a phone |

Screenshots were taken on a test site with 100,000 users and 312 courses of generated data.

## Before submitting

- Rebuild the vulnerability list: `php dev/build-vulnerability-list.php` (needs internet).
- Kanonik confirms the revision of `data/frameworks/nistcsf2.json`, `gdpr.json` and `ferpa.json`.
- Tune the score on 5 sites (step F6).
- Build the ZIP with `dev/build-zip.sh` and install it on a clean site.

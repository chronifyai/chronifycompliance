# Moodle™ plugins directory listing (draft, not submitted)

Text and screenshots for the plugin's page at moodle.org/plugins. Nothing here ships in the ZIP.

## Plugin name

Chronify.Compliance

## Short description (one line)

One health score for your Moodle™ site: completion, SCORM, security and framework checks, 34 reports, Ask, dashboards and notifications, with fixes you preview and can undo.

## Description

Chronify.Compliance checks the things that quietly go wrong on a Moodle™ site, helps you put them right, and tells
the right people when something needs them.

**Courses learners can finish.** 27 completion checks find courses where learners can never complete, or complete
when they should not: missing conditions, pass grades nobody can reach, required activities learners cannot get to,
and courses that start soon without teachers, learners or due dates. The learner diagnostic explains why one person
has not completed a course.

**One course, one person, everything about them.** The course report shows a course in eleven tabs (learners,
activities, content, assessment, engagement, time, training, teachers, health and timeline) with what to do next, a forecast
to the end date and prepared messages for the learners or teachers who need them. The learner report shows one person
across every course they learn in or teach, with a PDF for an audit file.

**Who needs help, why, and what to fix.** Every learner gets a risk tag with the reasons in plain words (not back for
two weeks, behind the usual pace, missed a deadline), a Finish by date at their own pace and the next step to take. A
teacher can dismiss a label that does not fit; it comes back when a new reason appears. The forecast compares a course
with the same weeks of its last run, and the Content tab lists what to fix in the content, worst first: dead ends,
activities where more learners leave than before, quiz questions most get wrong, content most skip and slow
activities. The renewal wave shows who comes due in the next 90 days and how many Reset when due covers.

**From knowing to doing.** Teachers get Reach out: up to five learners per course to contact this week, each with the
reason and the next step. Nudge sequences remind learners who have not started, are stuck or are close to a due date,
a few days apart and at each person's usual time, and stop the moment they move; a note goes to the teacher at the
end. Suggested resets let someone close to finishing take a changed activity again or open a lapsed renewal, always
previewed and undoable. What works shows the course patterns linked with more learners finishing. Everything that
reaches learners is off until you turn it on.

**SCORM that reports what Moodle™ expects.** 12 content and SCORM checks read each package (version, SCOs, mastery
score, authoring tool) and what learners' attempts actually reported, then recommend the matching Moodle™ settings.

**A safer, healthier site.** 24 security checks and 17 site checks cover administrator accounts, multi-factor
authentication, password policy, roles, exposed files, privacy settings, web services, add-on plugins with known
security problems or no recent release, cron, backups, disk space, opcache, the task queue and known Moodle™ security
issues. Guided fixes walk you through each change and show it before anything is saved.

**Ready for the next upgrade.** Choose a Moodle™ version and get the plan: the server changes it needs, each add-on
plugin with what to do first, your theme and the steps in order, as CSV or PDF. It reads the plugins installed on your
site and Moodle™'s own update check.

**Renewals that run themselves.** Give a course a renewal period and, if you choose, it opens again for each person
when their renewal is due. Only completion is reset; grades, attempts and certificates stay, and every past completion
is kept for audits.

**Frameworks.** NIST CSF 2.0, GDPR and FERPA controls are mapped to the checks, each linked to its official text, so
you can see which controls Moodle™ meets today, record your own review and export the evidence as PDF or CSV.
Mappings are prepared by Kanonik; controls that live outside Moodle™ are marked as such.

**35 reports** on completion, progress, overdue and required training, certifications and renewals, assessment,
grading, quizzes, engagement, forums, measured time, teachers, accessibility and the site itself, opened from a
catalog of tiles that shows which ones changed the worrying way this week. They read the plugin's own summary
tables, so they open in under a second even on sites with millions of log rows.

**Ask, in your own words.** One search box on every page answers questions such as who is overdue, are we ready to
upgrade or is cron running, from the plugin's own data, with no AI and nothing sent. A question builder covers what is
easier to pick than to type, and any answer can be kept on a dashboard of your own, sent to you every Monday or turned
into a one page briefing for a meeting.

**Ask Chronify, when you want AI.** Connect your own Claude or OpenAI key, or one of Moodle™'s AI providers, and
Chronify answers in a chat from the plugin's own data, within what each person may see: short answers with a report
that opens beside the chat, every figure checked against the data. Explain and fix turns a problem into a plan for your
site, My plan keeps the tasks and closes them when the problem is gone, and every Monday Chronify briefs each
administrator on what changed and what to do first. When the plugin's data is not enough, Chronify asks before it reads
Moodle™'s own records, once per question. AI is off until you connect it, and What was sent lists every request.

**Early warnings that explain themselves.** Ready made dashboards for leaders, program managers, advisors and teachers
show who has not started, who is falling behind and which courses lose learners in the first week, from the start of
each term. Each says what changed since last week, why (the course that stands out against the others) and what to do
next, with a list for advisors.

**The right view for each role.** Program managers see their categories, teachers their courses and advisors the
people they advise, in every report, answer and dashboard. Teachers also get This course this week on their course
page and Dashboard, through a small companion block or a panel you turn on.

**Notifications to the right person.** 36 notifications to administrators, teachers, learners, managers and a
compliance contact, through Moodle™ notifications so each person chooses web, email or the app. Everything is off
until you turn it on, except the two critical alerts to administrators and, once AI is connected, Your week with
Chronify. Each person is told once per problem, within
a limit, never on weekends except critical alerts. Messages are written in the site's rich text editor with
placeholders, and cleaned before they are saved and sent. A preview as a real person, Send me a test, a sent log,
coverage and Did it help? show what happens.

**Only what you need.** Turn off whole sections (Completion, Security and Compliance, Reports or Notifications) or
features inside them, and the menu, tasks and messages follow. Use only Reports, or only Completion. Nothing is deleted,
and turning it back on picks up where it stopped.

**Built for large sites.** Installing starts no heavy work. Scans and data refreshes run in the background, in a
night window you choose, in small batches that can be paused at any time.

**Fixes you can trust.** Every fix is previewed, logged and can be undone. Nothing security related is applied
automatically.

Nothing is sent outside your site unless you connect AI, and then only what Connect AI lists, to the provider you
chose. Every screen meets WCAG 2.1 AA and works on a phone.

You are welcome to try it on a staging copy first: setup runs a quick first pass on 20 sample courses and the
site checks, so you see your score within a few minutes.

## Supported versions

Moodle™ 4.5, 5.0, 5.1, 5.2 and 5.3. PHP 8.1 or later. PostgreSQL, MySQL and MariaDB.

## Category and tags

- Category: Local plugins (local)
- Tags: compliance, completion, SCORM, security, GDPR, FERPA, NIST, reports, notifications, health check, site administration, AI

## Links

- Source code: (repository URL)
- Bug tracker: (repository issues URL)
- Documentation: README.md and docs/ in the repository

## Screenshots and captions

| File | Caption |
| --- | --- |
| `screenshots/01-overview.png` | One health score for the site, with a panel per section, reports, notifications and data |
| `screenshots/02-completion.png` | The Completion dashboard: what stops learners finishing and the courses that need a look this week |
| `screenshots/03-course-report.png` | The course report: one course at a glance and what to do next |
| `screenshots/04-learner-report.png` | The learner report: one person across every course |
| `screenshots/05-scorm-panel.png` | SCORM analysis: what the package reports and the settings that match |
| `screenshots/06-security.png` | The Security and Compliance dashboard, with the problems that cost the most points first |
| `screenshots/07-frameworks.png` | NIST CSF 2.0 controls met inside Moodle™, with your own review and the evidence export |
| `screenshots/08-reports.png` | The reports catalog: pinned reports and the ones that changed this week |
| `screenshots/09-overdue-training.png` | Overdue training, one of 35 reports, with filters and export to CSV, Excel and PDF |
| `screenshots/10-ask.png` | Ask: a question in your own words, answered from the plugin's own data |
| `screenshots/11-dashboard.png` | A ready made dashboard: what changed, why and what to do next |
| `screenshots/12-notifications.png` | The Notifications dashboard: what is on, what was sent and what needs a look |
| `screenshots/13-notification-edit.png` | Changing a notification, with a preview as a real person and Send me a test |
| `screenshots/14-mobile-overview.png` | Every screen works on a phone |

Screenshots were taken on a test site with 100,000 users and 318 courses of generated data
(`dev/marketplace-screenshots.py`).

## Before submitting

- Rebuild the vulnerability list: `php dev/build-vulnerability-list.php` (needs internet). Last rebuilt for 1.32.0
  on 2026-12-05 up to MSA-26-0062; MSA-26-0046 to 0052 were not on the readable page and should be added on the next run.
- Kanonik confirms the revision of `data/frameworks/nistcsf2.json`, `gdpr.json` and `ferpa.json`.
- Tune the score on 5 sites (step F6).
- Build the ZIP with `dev/build-zip.sh` and install it on a clean site.
- The companion block `block_chronifycompliance` needs its own listing (Blocks); its ZIP comes from
  `dev/build-block-zip.sh` and its README is in `companion/block_chronifycompliance/`.

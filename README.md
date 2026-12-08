# Chronify.Compliance (local_chronifycompliance)

One free Moodle plugin that checks course completion, SCORM, content, security and framework controls,
shows one health score for the site, reports on learning across the whole site, and fixes what it finds.

- **80 checks in four packs:** Completion (27), Content and SCORM (12), Site and performance (17) and Security (24).
  Every check, what it means and how to fix it: [docs/checks.md](docs/checks.md).
- **One health score** from 0 to 100, with a score per pack and a weekly trend.
- **Fixes with preview and undo.** One click fixes for course settings, guided fixes with steps and Check again for
  the rest, and Ask an expert: an email the administrator reads and sends from their own mail app. Every fix is shown
  before it is applied, logged, and can be undone. Nothing security related is applied automatically.
- **Frameworks:** NIST CSF 2.0, GDPR and FERPA controls mapped to the checks, with an evidence export (PDF and CSV).
  Each mapping is prepared by Kanonik from the official text and reviewed by your organization for your site.
  See [docs/frameworks.md](docs/frameworks.md).
- **35 reports** on completion, progress, assessment, engagement, time, training and the site, opened from a
  catalog of tiles (Attendance, AI usage and Accessibility show once what they read is installed), plus a learner report that shows one person across every course and a course report that shows one course in eleven tabs. Reports read the plugin's own
  tables, so they open in under a second on large sites.
- **Ask:** one search box at the top of every page that answers questions from the plugin's own data, with no AI and
  nothing sent. A question builder (who, what, where, when, group by) for what is not typed, ready made dashboards for
  leaders, program managers, advisors, teachers and administrators, and dashboards of your own saved from any answer.
- **For teachers inside Moodle™:** This course this week on the course page (stuck learners, work to grade, not started,
  unanswered posts, the next thing to do and Ask about this course) and My courses this week on the Dashboard, through
  the companion block `block_chronifycompliance` (in `companion/`, its own ZIP from `dev/build-block-zip.sh`), or without the block
  as a panel the administrator turns on separately for course pages and for the Dashboard (both off by default).
- **Measured time:** active time on every page, paused after 60 seconds without activity, in 16 reports.
- **35 notifications** to administrators, teachers, learners, managers and a compliance contact, through Moodle's own
  notifications (each person chooses web, email or the app). Off until turned on, except the two critical alerts to
  administrators; once per problem, a limit per person, never on weekends except critical alerts, and a sent log.
- **Suggest and act:** Reach out for teachers (up to five learners per course to contact this week), nudge sequences
  (Not started, Stuck, Due soon, off until turned on for the site and each course), suggested resets that go through
  the fix history with undo, What works across courses and Your week for learners.

Version 1.37.4. Built on Completion Doctor 0.2.3. Nothing is sent outside your site.

## Requirements

- Moodle 4.5 LTS to 5.3 LTS (both the classic and the `/public` directory layout).
- PHP 8.1 or later, as required by your Moodle version.
- PostgreSQL, MySQL or MariaDB.

## Installation

1. Download `local_chronifycompliance-1.37.4.zip`.
2. Go to *Site administration > Plugins > Install plugins* and upload the ZIP,
   or unzip it into `local/chronifycompliance` (`public/local/chronifycompliance` on Moodle 5.1 and later).
3. Visit *Site administration > Notifications* to finish the installation.
4. Open **Compliance** in the top menu (or *Site administration > Reports > Chronify.Compliance*). Setup asks which packs and frameworks you
   want and runs a quick first pass (a sample of 20 courses and the site checks) within a few minutes.

Installing starts no heavy work. Full scans, data refreshes and link checks run in the background,
at night by default, and can be paused at any time.

## Screens

Site administrators reach the plugin from **Compliance** in Moodle's top menu; it is also listed under
*Site administration > Reports*. The plugin's pages are its own space: the theme's header, then the plugin's own menu,
without the Site administration tabs.

| Screen | What it shows |
| --- | --- |
| Setup | Your site, frameworks and the quick first pass |
| Overview | Health score, one panel per section, the problems to fix first by points gained, frameworks and trend |
| Completion | A dashboard, then every course's completion health with filters, bulk fixes and export, and the SCORM packages |
| Course report | One course at a glance: how complete, who is overdue or stuck, what to do next, the forecast and how it compares; then its findings by severity, with *Preview fix*, *Ignore* and *Undo fix*, and its links (also in the course's *More* menu as *Course report*) |
| Learner diagnostic | Why one learner has not completed one course, with their time |
| Learner report | One person across every course they learn in or teach, in tabs: Summary, Training, Time, Assessment, Engagement, Timeline, with a PDF for an audit file |
| Course report, tabs | Summary with what to do next, Learners, Activities, Assessment with question analysis, Engagement, Time, Training, Teachers, Health and Timeline; prepared messages to learners and teachers; a PDF or CSV export |
| SCORM panel | Package details, what learners reported, recommended settings, connection speed and display size |
| Security and Compliance | A dashboard, security findings by group with guided fixes, and the Frameworks view |
| Frameworks | Controls of the chosen frameworks, met or not, with the checks behind each, and the evidence export |
| Reports | A catalog of tiles (recently opened, pinned, needs a look), 35 reports with filters and CSV, Excel or PDF export, and Find a learner |
| Required training and Renewal periods | Which courses each group of people must take, and how often they renew |
| Notifications | A dashboard (needs a look, did it help, coming up, worth turning on), every notification by receiver with on and off, the edit panel with a preview as a real person and Send me a test, the sent log and coverage |
| Data processing | When each dataset was last refreshed, progress, Refresh now, Cancel, Pause |
| Help | How every screen works, with screenshots, and Download as PDF |

The plugin has its own look, the same on every theme: a side menu with counts of critical problems, a header that states
the finding, ink on light grey, lime only for what raises the score and red-orange only for what costs points. Its
typefaces (Geist and Geist Mono, SIL Open Font License) ship in `fonts/`, so no browser loads fonts from elsewhere.

The accent is Chronify lime by default. Under Site administration > Plugins > Local plugins > Chronify.Compliance >
General, Plugin colors can instead match the theme (its brand color setting, or the color of its main button when the
theme has no such setting) or use a custom color. Red, amber and green keep their meaning in every choice: a color
close to red or orange is replaced by ink, and any color is adjusted so its text stays readable (WCAG AA).

Every screen meets WCAG 2.1 AA and works on a 360 px phone: [docs/accessibility.md](docs/accessibility.md).

## Health score

Per pack: 100, minus 10 per critical, 3 per warning and 0.5 per info finding (open findings of enabled
checks; ignored findings count half), never below 0. Site wide, Completion and SCORM findings count per 100
audited courses. The overall score is the weighted average of the packs you use: Security 35, Completion 30,
Site 20, Content 15. Healthy from 80, needs attention from 50, at risk below.

## Data layer

Pages, reports and checks never read the large Moodle tables (logs, SCORM tracking, files) while a page loads.
37 datasets copy and summarise them into the plugin's own tables in the background. The main ones:

| Dataset | Source | Fills |
| --- | --- | --- |
| Activity, logins and completions | standard log | events per user, course and day; daily site totals; latest completion per user and course |
| Enrolments | enrolments and role assignments | enrolments per course, method and status |
| Withdrawals | standard log (unenrolments only) | unenrolments per course and week, by the week of the enrolment |
| Storage | file storage | file count and size per course and component |
| Plugins | plugin settings and activities | add-ons, where they are used and how often |
| SCORM | SCORM tracking | attempts and statuses per activity |
| Tasks | task log | runs, failures and time per task and day |
| Course progress | enrolments, activity completion, course completion and course access | one row per learner and course with progress, last access and the risk score |
| People and profile fields | accounts and profile fields | one row per account with access dates and courses, plus every standard and custom profile field value for filtering |
| Assessment | assignments, grades, quizzes, question bank | submissions, final grades, attempts and question use |
| Engagement | forums, H5P, feedback, badges, competencies, messages | posts, attempts, response counts, badges and ratings; messages and feedback as counts only |
| Training | completions, required courses, renewal periods | overdue training, certificates and renewals |
| Time | the plugin's own time tracking | active time per day, per session, per activity and per person |

- **Incremental and batched:** each refresh reads only new source rows, in batches. Each batch and the new read
  position are saved in one transaction, so an interrupted refresh goes on without duplicates.
- **Scheduled:** the refresh task runs every 15 minutes but works only inside the refresh window (default 1 to 5,
  server time). *Refresh now* on the Data processing page runs at any hour.
- **Read replica:** reads run outside transactions, so sites with a read only replica read from it.

Measured on a test site with 100,000 users, 312 courses and 10 million log rows: every report opens in 0.1 to 0.8
seconds, every tab of the learner report in 0.12 to 0.35 seconds, and every tab of the course report in 0.07 to 0.2
seconds of work.

**Risk score.** Course progress scores each enrolment from 0 to 100: days since the learner last opened the course
(40 points, in full at 30 days), how far behind the expected pace to the course end date (30, in full at 50% behind),
never started (20) and no activity for 14 days (10). Bands: Medium from 40, High from 70. User access marks people
at risk who never logged in or have not logged in for 30 days. Every number is a setting: *Site administration >
Plugins > Local plugins > Chronify.Compliance > Risk score*.

The data the plugin keeps and for how long: [docs/data-retention.md](docs/data-retention.md).

## Large sites

Chronify.Compliance is built to run on sites with many thousands of courses and tens of millions of log and
SCORM tracking rows.

- **Scans are paced.** *Scan all courses* queues batches of courses (default 20) that start 30 seconds apart, and
  at most one batch runs at a time. Raise the limit with
  `$CFG->task_concurrency_limit['local_chronifycompliance\task\audit_course']` for faster scans.
- **SCORM packages are analyzed a few at a time.** Packages up to 10 MB are analyzed during checks; bigger ones
  are queued and analyzed by a scheduled task, 10 per run by default, optionally only during set hours.
- **Checks run in the background.** *Check again now*, *Analyze now* and the first visit of a course report queue
  a task; the page updates itself when it is done.
- **Old data is cleaned up hourly.** Scans stuck for 6 hours are cancelled.
- **Pause all scans** (Load control settings) stops scans, package analysis and data refreshes immediately.
- **Link checks are per course and on request.** At most 500 outside addresses per check, one request per
  second to the same site, 8 seconds timeout, through Moodle's own HTTP client, so the site's blocked hosts
  and ports apply.

## Scheduled tasks

| Task | Default schedule |
| --- | --- |
| Scan all courses | daily at 3:00 |
| Analyze queued SCORM packages | every 5 minutes |
| Check links of new courses (does nothing until turned on in settings) | every 10 minutes |
| Refresh the data | every 15 minutes, inside the refresh window |
| Evaluate frameworks | daily at 4:00 |
| Fill the report tiles | daily at 5:00 |
| Rank the courses that need a look this week | daily at 5:00 |
| Store the health score for the trend | weekly, Monday at 6:00 |
| Send notifications (nothing until one is turned on, except the two critical alerts) | every 5 minutes |
| Add up measured time | every minute |
| Clean up | hourly |

## Capabilities

No role has these capabilities by default, so only site administrators can use the plugin. Give them to a
role if others should see or fix things.

| Capability | Context |
|---|---|
| `local/chronifycompliance:viewcoursereport` | Course (teachers: their courses) |
| `local/chronifycompliance:viewcategoryreport` | Category (program managers: their categories) |
| `local/chronifycompliance:viewadvisees` | User, or System with advisor cohorts (advisors: the people they advise) |
| `local/chronifycompliance:viewlearnerdiagnostic` | Course |
| `local/chronifycompliance:ignorefinding` | Course |
| `local/chronifycompliance:applyfix` | Course |
| `local/chronifycompliance:checklinks` | Course |
| `local/chronifycompliance:sendcoursemessage` | Course |
| `local/chronifycompliance:managenotifications` | System (notifications that reach learners also need site configuration) |
| `local/chronifycompliance:viewsitereport` | System (leaders: the whole site) |
| `local/chronifycompliance:runscan` | System |

### Views by role

Leaders with `viewsitereport` see the whole site. Everyone else sees a limited view, worked out from their roles
(see `classes/local/scope.php`):

- **Program managers** (`viewcategoryreport` on a category) see the courses in that category and the ones inside it.
- **Teachers** (`viewcoursereport` on a course) see their courses.
- **Advisors** (`viewadvisees`) see the people they advise: give the advisor role in each person's user context (as for
  the Moodle™ mentor role), or choose advisor cohorts in the settings, so that an advisor who is a member of one of those
  cohorts sees its other members.

A limited view opens Reports, Ask, the course report of its courses, the learner report of its people, and Help.
Reports about the whole site (logins, site load, plugins, storage, AI usage, badges, competencies, drop off points)
stay with leaders; the others are cut to the view's courses, and the reports about people (Course progress, User
access, Overdue training, Certifications) to an advisor's people. A learner report seen by a program manager or
teacher shows that person in their own courses only. Ask offers only the questions, courses, people and reports in the
view. The report tiles and side menu counts are the whole site's figures, so a limited view shows the tiles without
them.

## Configuration

*Site administration > Plugins > Local plugins > Chronify.Compliance*: scanning, re-checks after course
changes, SCORM analysis limits and speed targets, site check thresholds, link checks, data refresh window and
pace, load control, display and notifications, plugin colors, the risk score, and per check enable and severity
settings.

## CLI

```bash
php local/chronifycompliance/cli/scan.php --help        # audit courses (dry run unless --save)
php local/chronifycompliance/cli/scan.php --all --queue # queue background audits of all courses
php local/chronifycompliance/cli/fix.php --help         # preview, apply (--confirm) or undo a fix
php local/chronifycompliance/cli/analyze.php --file=package.zip   # analyze a SCORM package without a course
php local/chronifycompliance/cli/analyze.php --all --queue        # analyze every SCORM package in the background
```

On Moodle 5.1 and later the path is `public/local/chronifycompliance/cli/...`.

## Web services

The pre-built service **Chronify.Compliance API** (short name `local_chronifycompliance`) is off by default and
limited to authorised users. Turn it on under *Site administration > Server > Web services > External services*.
Every function checks the capability named below in the relevant context.

| Function | Parameters | Returns | Capability |
|---|---|---|---|
| `local_chronifycompliance_audit_course` | courseid, refresh | Counts by severity, last audit, open findings (refresh queues a new check) | viewcoursereport |
| `local_chronifycompliance_get_course_status` | courseid | Whether a check of the course is waiting or running | viewcoursereport |
| `local_chronifycompliance_get_findings` | categoryid, severity, checkid, status, page, perpage | Paged findings across the site | viewsitereport |
| `local_chronifycompliance_analyze_scorm` | cmid, refresh | Package analysis, what learners reported, recommended settings | viewcoursereport |
| `local_chronifycompliance_analyze_package` | draftitemid | The same, for an uploaded package without a course | viewsitereport |
| `local_chronifycompliance_preview_fix` | findingid, params | What would change, warnings, parameters | applyfix |
| `local_chronifycompliance_apply_fix` | findingid, params | Result and fix log id | applyfix |
| `local_chronifycompliance_undo_fix` | fixlogid | Result | applyfix |
| `local_chronifycompliance_preview_bulk_fix` | courseids | The one click fixes of many courses | viewsitereport, applyfix |
| `local_chronifycompliance_apply_bulk_fix` | courseids, findingids | Results per course | viewsitereport, applyfix |
| `local_chronifycompliance_ignore_finding` | findingid, reason, ignore | New status | ignorefinding |
| `local_chronifycompliance_explain_user_completion` | courseid, userid | Conditions, their state and what blocks completion | viewlearnerdiagnostic |
| `local_chronifycompliance_get_scan_status` | none | Progress of the latest site scan | viewsitereport |
| `local_chronifycompliance_request_refresh` | dataset | Queues a refresh of one dataset | runscan |

## Extending

Other plugins can add checks by listening to the `\local_chronifycompliance\hook\register_checks` hook in their
`db/hooks.php` and calling `$hook->add_check(new my_check())`, where `my_check` extends
`\local_chronifycompliance\check\base_check`. Override `get_pack()` to place the check in a pack
(`base_check::PACK_*`).

## Privacy

Checks are read only. The plugin stores the user id of people who ignore findings, apply fixes or start scans,
and activity and completion summaries per user for the reports. All of it is covered by Moodle's Privacy API
(export and delete); the summaries are removed when the user or course is deleted.

## Testing

```bash
vendor/bin/phpunit --testsuite local_chronifycompliance_testsuite
vendor/bin/behat --config <behat.yml> --tags=@local_chronifycompliance
```

The Behat context adds the step `the Chronify.Compliance demo course "<check>" exists` and named pages with the
prefix `local_chronifycompliance >`: Dashboard, Completion, Security, Frameworks, Reports, Data processing,
Setup, Course report, Learner diagnostic and SCORM panel.

## License

GNU GPL v3 or later. See `LICENSE`.

© 2026 Sebale

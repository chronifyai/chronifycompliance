# Chronify.Compliance (local_chronifycompliance)

One free Moodle plugin that checks completion, SCORM, content, security and framework
controls, shows one health score, and fixes what it finds. Built on Completion Doctor 0.2.3
(the first commit of this repo).

- Plan: https://claude.ai/artifact/LdDgB8hxY9ZB1v5feLZ3Q2 (Plan tab, UX and UI tab)
- Build guide, one step per session: https://claude.ai/artifact/E9tZ6VhFyXkwHPDxd5bPKY

## Decisions (settled 2026-11-26)

| Topic | Decision |
| --- | --- |
| Name | Display name Chronify.Compliance, component `local_chronifycompliance` |
| Moodle versions | 4.5 to 5.3, PHP 8.1+, PostgreSQL, MySQL, MariaDB |
| Outbound calls | None unless an administrator connects AI (Stage X): then only what Connect AI lists goes to the chosen provider. Nothing is ever sent to hub.chronifyai.com |
| Reports | Ten site reports plus Course progress and User access (1.1.0), all in the Report menu |
| Reports catalog (2026-12-02) | Reports opens on tiles: Recently opened, pinned reports large, then one grid sorted by Needs a look (10% week on week, the worrying way), Most used or A to Z. No groups, small tags instead. Tiles read `summary_store` (daily task), never a report. Pins and sort per administrator in a user preference. Since 1.37.1 (step W2): Overview and Dashboards are sub-items of Reports in the side menu (`app_shell::report_items()`), Find a learner or a course and Recently opened share a line, Search reports sits before Sort by (ReportsOverview board) |
| Reserved tables | `connect` and `fixplan` are created in step A7 but nothing writes to them yet |
| Fix it for me (2026-11-30) | Guided fix (steps per check, tool specific for SCORM, Check again) and Ask an expert: an email to ChronifyAI Experts <hello@chronifyai.com> that the administrator reads and sends from their own mail app. Reply within 24 hours. No prices anywhere in the plugin. The plugin sends nothing |
| Expert teams (2026-12-05, Stage T) | Ask an expert goes to ChronifyAI Experts <hello@chronifyai.com> for every check: completion, SCORM, content, security, site, upgrades, plugins. Kanonik Experts <hello@kanonik.ai> keep framework controls not met and Need another framework. Both reply within 24 hours. Fix all criticals is one button per section dashboard, both to ChronifyAI |
| Help (2026-12-01) | Help page in the plugin (help.php) with screenshots, a Help link on every screen and Download as PDF. Content in `help/<lang>/*.json`, images in `pix/help/` taken by `dev/help-screenshots.py` from the demo data |
| Trademark (2026-12-01) | Every "Moodle" in the plugin's own text (strings, Help, framework files, exports, email, Marketplace text) is written Moodle™. Code names and Moodle core text stay as they are |
| Launch frameworks | NIST CSF 2.0, GDPR, FERPA. Kanonik prepares each framework file; each site records its own review (Stage Q) |
| Health score weights | Config in code (Security 35, Completion 30, Site 20, Content 15), tuned later |
| Vulnerability list | Ships in the plugin, rebuilt by a repo script before each release |
| New reports (2026-12-03) | Stage K adds 13 reports built exactly from the design boards in `dev/design/boards` (check with `dev/design-check.py`): Assignments, Grades, Quizzes, Question bank, Drop off points, Time to complete, Certifications and renewals, Badges, Competencies, Forums, H5P content, Feedback and surveys, Messages. Renewal periods are set per course on the Renewal periods page. Feedback stores no user ids; Messages stores counts only |
| Section dashboards (2026-12-03) | Completion and Security and Compliance each open on their own dashboard (section tabs); the Overview shows one panel per section, reports and data |
| Overview layout (2026-12-07, step W1) | Your Learning Environment at a glance: score, then Do these first beside Courses that need a look, then three rows of three panels of one shape (`overview_panel`): Learning (Completion, Reports, Renewal wave), Site (Security and Compliance, Upgrade readiness, Plugins), This plugin (Notifications, Data processing with the scan, Health score with the chart). Quiet panels keep their place. No Ask box of its own (the one at the top of every page stays). Full width like every page. Built from the OverviewGrid board |
| Stage M reports (2026-12-03) | Nine more reports from the boards in `dev/design/boards`: Needs grading, Overdue training, Teacher activity, Time spent, Attendance, Course readiness, Grade distribution, AI usage, Accessibility. Required courses are set on the Required training page; a lapsed renewal counts as overdue. Course readiness items are also seven `ready*` checks in the Completion pack for courses starting within 30 days. Attendance, AI usage and Accessibility show only when what they read is installed (`base_report::is_available()`). AI usage never reads prompts or answers |
| Time tracking (2026-12-03, Stage N) | Measured active time on every page: off by default since 1.37.7 (an administrator turns it on; first visit message once on), pause after 60 seconds without activity, teachers measured, administrators off by default with their own setting. Beats go to `beat.php` (signed page token, no session) and the minute task `time_flush` adds them up into `timeday` and `timesess`. Reports read it through `timetrack::days_sql()` (estimate from clicks before the start day) and the datasets `timespent`, `usertime`, `cmtime` and `sitetime`. Time columns in 16 reports, pace tags (Fast under 0.25 of the usual time, Slow over 2) with a Pace filter on Course progress, and the `completedfast` check. The learner page has no time yet: it needs a board first |
| Learner report (2026-12-04, Stage P) | `person.php?id=`: one person across every course, in tabs (Summary, Training, Time, Assessment, Engagement, Timeline), built exactly from the boards LR* in `dev/design/boards` (`dev/design-check.py` renders their fixtures through `dev/learner-preview.php`). Courses they learn in and teach, with role tags and coloured statuses. Export: PDF for an audit file with chosen tabs and a signature block, CSV of courses and timeline; each view and export logged as an event. Ways in: Find a learner on the Reports page, person names in reports, the one course diagnostic. Reads the plugin's tables (indexed by pass and userid); a few small reads of the person's own Moodle rows fill in due dates, grades, allowed attempts and badge expiry. The one course diagnostic shows time (step N7) |
| Course report (2026-12-04, Stage R) | `course.php?id=` opens one course in eleven tabs (Summary, Learners, Activities, Content (Stage V), Assessment, Engagement, Time, Training, Teachers, Health, Timeline), built exactly from the boards CR* in `dev/design/boards` (`dev/design-check.py` renders their fixtures through `dev/learner-preview.php`). Summary: headline, numbers, What to do next (criticals, stuck, overdue, grading backlog, a question most get wrong), forecast to the end date against a target (95%), comparison with the category and site medians; Ready to launch replaces it for courses starting within 30 days. Stuck: 3 or more learners stopped at the same activity for 7 days. Overdue includes a lapsed renewal. Teachers are left out of learner counts. Health has the trend and open problems; the full problems view stays at `tab=problems`. New checks `readyenrolment` and `readyduedates`. Reads the plugin's tables (`course\summary`, `learners`, `activities`, `assessment`, `engagement`, `timing`, `training`, `teachers`, `timeline`, `launch`). Export: PDF with chosen tabs and a signature block, CSV of learners, activities and questions, logged. `course.php` without a course is Find a course; course names in reports open it (Completion, Courses too since 1.37.2). Always inside the plugin's frame with the side menu, also when opened from the course (`from=course`); since 1.37.5 course.php, learner.php and scorm.php set the page in the system context (capabilities still checked on the course) so themes never show them as course pages |
| Prepared messages (2026-12-04, Stage R) | Reminders to overdue, stuck or at risk learners and notes to teachers: the administrator edits, then sends through Moodle™ messaging from their own account (`message_post_message`; a popup notification when the person does not accept messages from them). Over 50 people go to the ad hoc task `send_course_message`. Optional copy to managers from the Manager profile field setting. Only kind, counts and date are stored (`msglog`) and shown on the timeline. Capability `sendcoursemessage`, no archetypes |
| Courses that need a look (2026-12-04, Stage R) | The nightly task `rank_courses` (5:00) ranks courses into `cweek`: not ready and starting within 14 days, stuck learners, required training due within 7 days and less than half done, 5 or more submissions waiting over a week, health down 10 points in 4 weeks. The first five on the Completion dashboard and the Overview, each row opening the right tab |
| Frameworks (2026-12-04, Stage Q) | Mappings are prepared by Kanonik from the official text (`prepared` in each file) and reviewed by the organization for its own site: Mark as reviewed on the Frameworks page stores name, role and note in `fwreview` and logs `framework_reviewed`; a later revision shows Updated since your review with the file's `changes`. The plugin never names a reviewer of its own. Each control has a `clause` link and How we check it; findings show Counts toward (`framework\counts_toward`). Info findings named in `get_gap_messages()` count as Not met for frameworks; `get_external_messages()` (SSO) give no evidence. Need another framework (ISO/IEC 27001, SOC 2, HIPAA, WCAG 2.2) opens Contact Kanonik, an email to Kanonik Experts the administrator sends from their own mail app. The nightly full scan ships on. Ignores of findings that count things cover only the items there when ignored (`finding::with_items()`) |
| Notifications (2026-12-04, Stage S) | 32 notifications in `classes/notify/notifications` (9 administrators since `aibriefing` in 1.39.1, 7 teachers, 9 learners, 4 managers, 3 compliance), each its own message provider `n<id>`, sent through Moodle™ notifications so each person chooses web, email or the app. Off by default except the two critical alerts (upgrade step notes them as on). Learner notifications need site configuration to turn on. The sender (`notify\sender`) tells once per problem unless the level rises, within the limit and a daily cap of 5 (critical alerts aside), never on weekends except critical alerts, nothing while Pause all is on (critical alerts too), and forgets a problem when its reason is gone. Change notifications only note on their first run. `send_notifications` every 5 minutes; due scheduled ones run as the ad hoc task `send_notification`. Tables `nrule`, `nsent` (user data), `nlog` (counts only, 12 months). Managers: Manager role by category or system. Compliance contact chosen on Coverage, else privacy officers, else administrators. Screens built exactly from the Notif* boards and CRDigest: Dashboard (first tab), Notifications, edit panel with preview as a real person and Send me a test, Sent log, Coverage, and the Overview panel. Prepared messages stay the manual option |
| Plugins and upgrades (2026-12-05, Stage T) | The plugin list comes from the plugins installed on the site (`core_plugin_manager`) and newer releases from Moodle™'s own update check (`\core\update\checker`), the same data as Plugins overview. The plugin downloads nothing. Advisories and replacements ship in `data/plugin-*.json`. Checks `pluginvulnerable`, `pluginabandoned` (3 years), `pluginunsupported`. Security and Compliance gains the tabs Upgrade readiness (target version, server needs, each plugin's verdict, theme, steps, CSV and PDF) and Plugins, built from the UpgradeReady and Plugins boards |
| Recertification (2026-12-06, Stage T) | Renewal periods gain Reset when due per course, off by default, 30 days before or on the day, confirmed the first time with who would be reset in the next 30 days (RenewalReset, RecertConfirm boards). The nightly task `recertify` (2:00) resets through `fix\fixer::reset_completion()`: one transaction and fix log entry per learner, course completion and the activity completions the course needs only (grades, attempts, certificates stay), past completion kept in `recert`, undo while the person has not started again. Reset now on the course report's Training tab (CRTrainingReset), past completions in the learner report (LRTrainingHistory). Certificate lapses soon gains the Your training is open again variant |
| Site health checks (2026-12-06, Stage T) | `opcache` (as the plugin's pages last saw it, since tasks run on the command line), `diskspace` (under 10% or 5 GB, Critical under 5%), `tempfiles` (over 5 GB Warning, or grown a quarter and 1 GB in a week Info; the nightly task `note_server` adds the folders up, at most 200,000 files, and keeps 60 days of totals), `adhocbacklog` (waiting over an hour or over 1,000 due), `sessionstore` (database or files with 1,000 people active in 30 days, Info), `largecourses` (over 5 GB from the storage data, Info), `backupage` (newest successful automated backup over 7 days old). Server readings go through `check\site\server`, which tests replace with a made up server. Server changes stay with the server team |
| Ask (2026-12-06, Stage U) | One search box on every page of the plugin (no button in the Moodle™ header since 1.37.4) answers from the question pool (`data/questions.json`, 199 questions) and the plugin's own tables: matching in `ask\matcher`, answers in `ask\answerer`, each with the report or page to open next. No AI and nothing sent. Ask words (site administration) add an administrator's own words. Nothing found shows the nearest questions. The question builder (`builder.php`) covers who, what, when and by |
| Views by role (2026-12-06, Stage U) | `local\scope` works out what each person may see: site administrators the whole site, program managers their categories (`viewcategoryreport`), teachers their courses, advisors the people in the advisor cohorts (`viewadvisees`, setting Advisor cohorts). Every report, answer, dashboard, person and course page filters through it; limited views see Reports and Help only, never site figures. Capabilities still have no archetypes |
| Dashboards (2026-12-06, Stage U) | `dashboards.php`: a gallery of five ready made dashboards (First weeks of term, My advisees, Compliance this month, My courses this week, Site health) and dashboards of one's own made from any answer (table `dash`). Each explains itself: what changed since last week, why (a course over twice or under half the median), what to do next, and a list for advisors sent through Moodle™ messaging. Term dates per category (`terms.php`, table `term`) start the weeks; withdrawals come from the log (`withdraw`); the nightly `note_warnings` keeps 120 days of counts in `warnday`. Email me every Monday (`send_dashboards`, Monday 7:00) and a one page briefing (page or PDF), built from the DashGallery, DashView and Briefing boards |
| Teacher block (2026-12-06, Stage U) | This course this week for teachers, from the TeacherBlock board: the companion plugin `block_chronifycompliance` (in `companion/`, its own ZIP and Marketplace listing) and, for sites without it, a panel on course pages (`teacherpanel`) and on the Dashboard (`teacherpanelmy`), both off by default and skipped where the block is on the page |
| Risk with reasons (2026-12-06, Stage V) | `report\risk_score` v2: seven parts with points and thresholds in settings (access 30, pace 20, not started 15, missed deadlines 15, quiz trend 10, quiet 5, week one 5; bands 40 and 70). `progress` keeps reasons (top three codes), parts, finish by (own pace after 7 days, else the course's usual days; -1 beyond two years), next step (cmid and usual minutes) and dismissed. Every label shows its reasons; Why this label (`course\risk_explain`) explains it, with Dismiss and a note through `fixer::dismiss_label()` (table `dismiss`, undo, comes back when a new reason appears, 12 months). Shown on the course report's Learners tab (Watch filter), learner report, Course progress and User access (Why at risk, Finish by) and the teacher block (At risk) |
| Forecasts (2026-12-06, Stage V) | `warnday` keeps completions and 400 days. `course\lastrun`: the previous term of the category when terms are set, otherwise 52 weeks back; the Summary forecast draws it dashed and Compared with similar courses shows Last run. Nothing shows until that day was kept. The renewal wave (`recert\wave`): due in 90 days by calendar month and course, split by Reset when due, on the Overview, Certifications and renewals (`designed_report::get_lead_panel()`) and Renewal periods |
| Content findings (2026-12-06, Stage V) | Table `content` (no user ids), nightly task `note_content` (4:45), `content\finder`: dead ends (stuck before an activity with an open finding), will cause trouble (leave rate of learners who reached it, last 14 days against the 28 before, or after an edit against before it; at least 10 learners each side, 20% and up 10 points), questions (80% wrong, separation below 0 or under 0.1), skipped (not needed for completion, 50% of those who reached it never opened it), slow (3 times the neighbours). Content tab (`content\view`), Dismiss keyed by `finder::key()`, back when the number gets worse. Tags on Activities, time per activity on Time |
| Stage V releases (2026-12-06) | V1 to V4 ship as 1.35.0 (V4r), V5 to V10 as 1.36.0. Learner nudges off by default (site and course setting). Suggestions are resets only, never due date extensions. What works needs 10 courses on each side and speaks of associations. Reach out is for teachers |
| What works and usual time (2026-12-07, Stage V) | Dataset `patterns` (table `pattern`) keeps each course's design flags, completion and drop off; `report\whatworks` compares courses with and without a flag (10 on each side) and the What works report (order 130) speaks of associations; the course Summary's What to do next gains an idea. `local\activehours` keeps each person's events by hour of the week over 60 days (table `activehour`, Sunday task `note_patterns`); prepared messages can go at the usual time (ad hoc tasks, msglog `pending`, `lastsend`, `cancelled`, Cancel the rest on the timeline) |
| Nudge sequences (2026-12-07, Stage V) | `notify\sequences`: Not started (3, 7, teacher 14), Stuck (7, 14, teacher 21), Due soon (14, 7, teacher 2 days before). Each is a notification outside `notify\notifications` (provider `sequence`), steps as levels so the sender's rules apply; membership in `seqin` (one sequence per course, leaves when moved, completed, at the end or turned off; late joiners start at the first step except Due soon; 90 days kept). Off by default: site switch (administrators), each sequence, each course (Choose courses or Nudges for this course on the Training tab, teachers of the course too). Task `run_sequences` every 15 minutes. Sequences tab and editor from the NotifSequences and NotifSequenceEdit boards |
| Reach out (2026-12-07, Stage V) | `reachout.php`, `reach\reachout`: up to five learners per course (Watch and At risk, most at risk first, then longest away), teachers left out; Mark as contacted (table `contact`, 14 days unless a new reason, 90 days kept), Dismiss through the risk label's dismissal, Send a message opens Moodle™ messaging. Capability `viewreachout` (no archetypes) with course update. Notification Reach out this week (teachers, Monday 7:00) and a teacher block link. Built from the ReachOut and TeacherBlockV boards |
| Alerts and suggested resets (2026-12-07, Stage V) | Notifications Content needs a look (teachers, once per finding) and Content health this week (administrators, Monday 8:00); content findings keep their first found time. Timeline filter Content and nudges (content findings, sequences, reminders being sent). `course\suggest`: Take the new version (overdue, 80% done, the remaining activity changed after their result; `fixer::reset_activity`, `fix\activity_reset`) and lapsed renewals (`reset_completion`), on the Training tab and the learner report (CRTrainingV, LRTrainingV, CRTimelineV boards). Your week (learners, Monday 8:00, off by default, chosen courses) |
| Ask Chronify (2026-12-10, Stage X, released 1.41.1) | A chat with Chronify (`chat.php`, Ask Chronify in the menu and first in the Ask box) once an administrator connects AI on Connect AI: their own Claude or OpenAI key, or Moodle™'s AI providers. Answers come only from 29 read-only tools over the plugin's data (`classes/ai/tools/`), each filtered through `local\scope`, capped at 200 rows with paging and stamped with the data's age. Short text with report snapshots that open beside the chat (Save as dashboard, PDF, Prepare a message, Add to my plan); tables and charts drawn from tool rows; a number check drops sentences and figures not in the tool results; a sources line on every answer. Explain and fix on problems, Do these first and section criticals (fix plans with Fix it for me through the existing preview, confirm and undo). My plan (`aitask`, tasks close when their problems are gone). The weekly AI briefing is part of it, not optional: written as each site administrator on Monday and sent by the notification `aibriefing` (on by default). Live reads are asked inside the chat and allowed once: five prepared reads for everyone who may ask, and queries Chronify writes (checked by `ai\query`) only with `useaiquery`. People's names are sent by default, a setting on Connect AI. Capabilities `useai`, `useaiquery`, `manageai`, no archetypes. Tables `aiconv`, `aimsg`, `ailog`, `aitask`. Off on every install. Built from the boards AI* in `dev/design/boards`; golden questions in `dev/ai/golden-questions.json` (`dev/ai-golden.php`). Plan: https://claude.ai/artifact/Rthi7KRS8jAi811p93Q9k9 |
| Features (2026-12-16, step Y1, 1.43.0) | `local\features`: four sections (the menu items Completion, Security and Compliance, Reports, Notifications), features inside each and two on every page (Ask, Teacher panels), config `feature_<key>` (absent or 1 is on), all on by default. A section off leaves the menu (`workspace_nav`), its pages call `features::require()` and show the FeatureOff board, its tasks return early, its checks are disabled through `base_check::is_enabled()` (so the health score uses only sections on), reports through `report_registry`, Ask questions through `pool::allowed()` (`features::reads_on()`), Chronify tools through `toolbox`. `NEEDS`: Reach out needs Risk labels, Frameworks needs Security checks. Overview only with two sections or more, else index.php opens the first section on. Features page `features.php` (site administrators, `moodle/site:config`) under Data processing, turning a section off asks first; each change logs `feature_changed`. Nothing is deleted |
| Free review offer (2026-12-16, step Z1, 1.44.0) | `review.php` (Help, site administrators, `moodle/site:config`) built from the OfferPage board: `review\review_file` makes one JSON file (format `chronify-review`, version 1) of ten parts, My plan off by default; courses numbered worst first, named only with Include course names; never people, emails, usernames, IP addresses, keys or paths. See what is inside (`output\review_pages`) shows it as printable pages. Request My Free Review opens https://www.chronifyai.com/freereview in a new tab; the plugin sends nothing. `review\offer`: the Overview card (OfferOverview board; Not now 30 days, never, 90 days after a download) and `offer::line()` under Do these first (when the card is away), on Upgrade readiness when blocking and on Frameworks when controls are not met (in place of the Kanonik invitation). Feature `offer` on every page (`features::EVERYWHERE`). Preferences `local_chronifycompliance_offer` and `local_chronifycompliance_reviewfile`, no tables |
| Access (2026-11-27) | Site administrators only: capabilities have no archetypes. Teacher access comes later |

## Rules for every change

- One build guide step per branch and pull request. Branch name: `step/<id>-<slug>`, for example `step/a1-rename`.
- Pages never query live Moodle tables for heavy data. They read the plugin's own tables. Logs, SCORM
  tracking and file storage are read only by refresh tasks, incrementally, in batches.
- Checks are read only (`run()` never writes). Writes happen only through `fix\fixer`: transaction, fix log, undo.
- Every new check: language strings `check:<id>:name` and `check:<id>:desc`, an entry in `docs/checks.md`,
  a PHPUnit test, and a demo scenario: a course in `tests/classes/demo/scenario/`, or for a site check a site
  scenario (fail and pass states) in `tests/classes/demo/site_scenario/`.
- Every new report, check, notification or page: its questions in `data/questions.json` with `ask:q:<id>` and
  `ask:q:<id>:also` strings, in the same pull request. `php local/chronifycompliance/dev/check-questions.php` (from the
  Moodle directory) must say the question pool is complete.
- Every new table: `db/install.xml`, Privacy API entries in `classes/privacy/provider.php`, cleanup in the cleanup task.
- Security fixes always preview and confirm. Nothing security related is applied automatically.
- User facing text: plain words, no em dashes and no en dashes.
- Moodle coding style: phpcs and phpdoc with zero warnings, GPL header on every file.
- If the plan is unclear, ask in the pull request instead of guessing.

## Folder map

- `classes/ai/` Ask Chronify (Stage X): `toolbox` and the 29 read-only tools in `classes/ai/tools/` (each a thin wrapper
  over the classes the pages use, filtered by `local\scope`, capped at 200 rows with paging, stamped with the data's age);
  `chat::submit()` keeps a question and the chat page asks for its answer in a request of its own (`chat_run.php`,
  `chat::answer()` under a lock per chat) and reads progress (`chat_progress.php`), both with a signed run token
  (`chat::run_token()`) and no login session;
  `connection` with the adapters in `classes/ai/providers/` (Claude, OpenAI, Moodle™'s AI providers), `settings`,
  `usage` (the `ailog` table and the limits); the pages Connect AI and What was sent (`ai.php`, `output\ai_view`);
  the chat (`chat.php`, `output\chat_view`): `chat` runs the tool loop (6 rounds) and keeps chats in `aiconv` and
  `aimsg`, `prompt` is the system prompt (versioned), `answer` reads the model's JSON, drops sentences whose numbers
  are not in the data read, and builds report snapshots from the tool's own rows; Explain and fix (step X4) starts a chat
  from a problem or a section's criticals (`chat::explain()`, `chat.php?explain=` or `?section=`) and `answer::plan()`
  checks the fix plan and limits Fix it for me to problems the tools read as fixable (AIChatFix board)
- `classes/plan/` My plan (step X5, `plan.php`, `output\plan_view`, AIPlan board): `tasks` in the table `aitask`, added from
  answers, fix plans and problems (Add to my plan, template `plan_add`) or by hand; `tasks::close_gone()` closes tasks whose
  problems are no longer open, called when a scan finishes, after Check again and after Fix it for me; the weekly AI briefing
  (step X5b, `ai\briefing`): the task `write_ai_briefings` (Monday 5:30) writes, as each site administrator, a chat of kind
  `briefing:<week>` whenever AI is connected (not optional), and the notification `aibriefing` (on by default) sends it at 7:00; saved answers
  (step X5c, `ai\saved`): a report keeps its tool call and drawing (`call`, `spec`), and dashboard items `{t, a, s}` read that
  tool again as the viewer each time (`dashboards.php?action=saveai` and `aipdf`); prepared reads (step X6,
  `classes/ai/reads/`): five fixed read only queries of Moodle's own tables (1,000 rows, scope checked), asked for with the
  tool `prepared_read`; the chat pauses on a card (message status `permission`, state kept in its blocks) and
  `chat::resume()` reads and goes on after Allow once, or goes on without it after Not now; choices logged in `ailog`; queries
  Chronify writes (step X7, `ai\query`, tool `propose_query`, capability `useaiquery`): `query::check()` refuses anything but
  one SELECT of the tables in `query::TABLES` with :courseid (no comments, quotes of names, writes, waits, files, catalogs,
  WITH, UNION, LIMIT, * or secret and contact columns; hostile cases in `tests/ai/query_test.php`); `query::run()` reads in its
  own read only transaction (statement timeout on PostgreSQL, MAX_EXECUTION_TIME on MySQL), 1,000 rows, scope filtered
- `classes/ask/` Ask: the question pool (`data/questions.json`), matching and answers
- `classes/check/` engine (`base_check`, registry, auditors, `finding`) and the checks by pack
- `classes/fix/` fixer, previews, fix log, undo
- `classes/help/`, `help/en/`, `pix/help/` the Help page, its content and screenshots, and the PDF
- `classes/fixhelp/` Fix it for me: guided fix steps, progress, Check again, expert requests
- `classes/plugins/` the plugins installed on the site (Moodle's own plugin manager and update check), plugin advisories and replacements (`data/plugin-*.json`)
- `classes/scorm/` SCORM package analysis
- `classes/links/` link check
- `classes/local/` scan manager, stores, dashboard data, access
- `classes/output/`, `templates/`, `amd/src/` screens
- `classes/task/` scheduled and ad hoc tasks
- `tests/` PHPUnit, Behat, demo scenarios and seeder
- `dev/` development scripts (not part of the release ZIP)

Reserved tables: `local_chronifycompliance_connect` and `local_chronifycompliance_fixplan` exist (step A7) but no
code writes to them until Connect and signed fix plans ship. Do not use them for anything else.

## Local test site

```bash
dev/setup-testsite.sh            # Moodle 4.5 + PostgreSQL in ~/moodle-dev, plugin linked, PHPUnit ready
dev/run-tests.sh                 # this plugin's PHPUnit suite
dev/run-tests.sh ~/moodle-dev/moodle405 --filter=scan_manager
```

The first setup takes about 10 minutes (Moodle clone, install, PHPUnit init). Baseline before any
change: 153 PHPUnit tests, all passing.

Large site for data layer measurements (PostgreSQL only), run from the Moodle directory:

```bash
php local/chronifycompliance/dev/seed-large-site.php --users=100000 --courses=3000 --logs=10000000 --days=120
php local/chronifycompliance/dev/measure-refresh.php --dataset=activity
```

Seeding 100,000 users, 300 courses and 10 million log rows takes about 3 minutes (courses add about
4 seconds per 100). Measured 2026-11-27 on that site: the activity dataset's first load (7.5 million rows
in 90 days) takes 39 seconds of work, 13 minutes with the default 5 seconds between batches.

More data for the other datasets (enrolments, files, SCORM tracking, task log): `php local/chronifycompliance/dev/seed-large-extras.php`
(defaults: 1 million enrolments, 500,000 files, 300 SCORM activities with 200,000 attempts, 200,000 task log rows; about
20 seconds). Measured 2026-11-28 with `measure-refresh.php`, work time of a full load without pauses: enrolments 983,451
rows in 2 seconds, storage 500,005 files in 3 seconds, plugins and SCORM under 1 second, tasks 200,000 rows in 2 seconds.
With the default 5 seconds between batches all five fit in one 10 minute run, next to activity's 13 minutes.

Course progress and People datasets (step H1, 2026-11-30), after `seed-large-extras.php` (which also adds city,
country, three custom profile fields and course access): progress reads 281,808 active enrolments in 282 batches of
1,000 in 10 seconds of work (about 24 minutes with the default 5 seconds between batches); people reads 101,001
accounts and 470,000 profile field values in 51 batches of 2,000 in 9 seconds (about 4 minutes paced). Both fit the
refresh window next to the others.

Course progress and User access on the same site (step H6, 2026-11-30, full page, warm cache): 0.24 to 0.52 seconds
with profile field filters, search, category filter and sorting by risk; the slowest is Course progress with a
profile field filter and a search (281,808 enrolments, 101,001 people).

Reports on the same site (2026-11-28, PHP built-in server, warm cache, full page): every one of the ten reports opens
in 0.2 to 0.6 seconds; Course activity is the slowest (distinct users per course over the period).

Performance pass (step F3, 2026-11-28), `php local/chronifycompliance/dev/measure-performance.php` on the same
site plus 10 size S and one size M course from `admin/tool/generator` (the M course has 307 activities and 1,000
learners), queries slower than 0.5 s logged:

| Work | Time | Target |
| --- | --- | --- |
| Site check, all site checks | 0.2 s | quick first pass within 3 minutes |
| Quick first pass, 20 sample courses | 0.1 to 0.3 s | within 3 minutes |
| Full scan, 311 courses (M course alone 0.04 s) | 1.2 to 1.6 s | nightly |
| Full load of all six datasets, no pauses | 33 s (activity 27 s) | inside the 1 to 5 refresh window |
| Framework evaluation, score snapshot, cleanup | under 0.05 s each | |
| Each report, dashboard, Security and Frameworks views | 0.01 to 0.14 s of work | under 1 s |
| Queries slower than 0.5 s | 1, the first load start below (background, once) | none on pages |

The first load start of activity (`MIN(id)` of the log with a time condition) takes 5.3 s once, in the background
task. Reading the first row through the time index is faster but wrong: rows written with older times and higher ids
(restored or imported logs) would be skipped, so the exact query stays.

Stage K reports (step K4, 2026-12-03): `php local/chronifycompliance/dev/seed-large-stagek.php` (after the two seeds
above; about 2 minutes, PostgreSQL) adds activities to 100 seed courses and, for 2,000 learners each, 120,225 submissions,
180,992 final grades, 160,226 quiz attempts with 800,804 question attempts, 257,931 forum posts, 120,185 H5P attempts,
50,115 feedback responses, 60,133 completions, 77,603 badges, 152,265 competency ratings, 499,985 messages and 780,000
page views. Full loads without pauses: moduleviews 7.8 million log rows in 43 s (14 minutes paced), messages 20 s,
quizzes 8 s, every other new dataset 6 s or less. Pages (warm, full page through the web server): the 13 reports open in
0.13 to 0.77 s, Competencies the slowest; `measure-performance.php --skipdatasets` logs no query slower than 0.5 s.
Stage M reports (step M5, 2026-12-03): `php local/chronifycompliance/dev/seed-large-stagem.php` (after the seeds above;
a few seconds) adds 200,000 AI actions, Accessibility toolkit results for every course and three required courses. Full
loads without pauses: sessions 7.8 million log rows in 100 s (the first time only, then incremental), aiusage 200,000
actions in 5 s, gradebands 180,204 grades in 7 s, overdue 15,838 rows, grading, timespent, readiness and accessibility
2 s or less. Attendance was measured with test data only (mod_attendance is not on the large site). Pages (warm, full
page through the web server): the eight reports on the site open in 0.10 to 0.65 s, Time spent the slowest (medians of
the period).

Time tracking (step N6, 2026-12-03): `php local/chronifycompliance/dev/measure-timetrack.php --users=10000 --minutes=3 --tabs=1.5`
works on a day a year ahead and removes its rows. The beat endpoint's work is 0.25 to 0.3 ms a beat (about 3,500 a second
on one PHP worker). The minute task, with one beat per open tab a minute: 10,000 active people with 1.5 tabs (15,000 beats)
in 0.6 s, 50,000 (75,000 beats) in 8 s. Daily rows and each person's latest session are read in one query per 1,000
people and updated with one CASE update per 500 rows. On the same site `usertime` loads 101,047 rows in 25 s (5 minutes
paced), `sitetime` 366 days in 2 s; the eight reports with new columns in N4 open in 0.13 to 0.42 s.

Learner report (step P9, 2026-12-04, warm, full page through the web server): every tab opens in 0.12 to 0.35 s on the
large site, for a learner enrolled in 57 courses, a teacher of 11 courses, a learner with 26 quiz attempts and one with
632 forum posts; the export page in 0.15 to 0.33 s; the full PDF with every tab is made in 0.13 to 0.25 s (about 160 KB).

Course report data (step R1, 2026-12-04): `coursechanges` reads 7.7 million log rows in 38 s (13.6 minutes paced) and keeps
2,566 changes; `quizzes` with question discrimination loads 160,226 attempts in 15 s and judges 424 of 524 questions; the
weekly course health of 318 courses takes 0.16 s.

Course report (step R11, 2026-12-04, warm, rendering the page's content in PHP, for the course with most learners:
2,901): Summary 0.10 s, Learners 0.09 s, Activities 0.11 s, Assessment 0.07 s, Engagement 0.20 s, Time 0.07 s,
Training 0.07 s, Teachers 0.09 s. `rank_courses` ranks 106 courses in 0.4 to 1.3 s.

Notifications (step S9, 2026-12-04): `php local/chronifycompliance/dev/measure-notify.php --users=10000` sends one
notification to 10,000 people through the ad hoc task `send_notification` and removes what it wrote: 10,000 in 80 s
(125 a second, web only on the test site). Every notification forced once on the large site: overdue 13,961 and
stuck 15,158 messages in about 10 minutes; teachers with many courses stop at the daily cap of 5.

Stage T (step T9, 2026-12-06, large site): all site checks with the seven new health checks 0.39 s (`tempfiles` reads the
real moodledata, at most 200,000 files); the full scan of 318 courses 2.5 s. Recertification reads: who is due in the course
with most completions (601) 0.003 s, the confirm preview and Ready to take it again under 0.01 s, Due in 30 days for 318
courses 0.001 s.

Ask (step U10, 2026-12-06, large site): `php local/chronifycompliance/dev/measure-ask.php --user=2 --teacher=3` types every
question of the pool a letter at a time. For an administrator suggestions take 0.005 s at the median (95th percentile 0.008 s,
slowest 0.095 s over 810 runs), answers 0.001 s at the median and 0.31 s at the slowest when warm (Competencies; the first cold
answer 3.6 s), briefings 0.11 s or less. For a teacher of 9 courses suggestions 0.004 s at the median, answers 0.099 s at the
slowest, My courses this week 0.95 s. Pages: First weeks of term 1.4 s, the briefing 1.5 s (PDF 189 KB), a course page with the
panel 1.6 s. Withdrawals first load 862 rows in 37 s; `note_warnings` 117 courses in 1.2 s; `send_dashboards` 0.7 s.

Stage V (step V4r, 2026-12-06, large site): the progress dataset with risk v2 loads in 44 s (24.3 minutes paced, was 24.0);
User access reads the top risk course at 0.16 ms a person; `note_warnings` with completions 0.2 s warm; the renewal wave
0.15 s; the forecast with the last run 0.38 s for the course with most learners; `note_content` 6.8 s for 117 courses
(400 question and 113 skipped findings); the Content tab 0.06 s.

Stage V second half (step V10, 2026-12-07, large site): the patterns dataset 106 courses in 1 s; usual hours for 85,345 people
in 39 s; the What works page 0.02 s. Sequences with all three on in 117 courses: the first membership sync 34,623 people in
1.5 s, later runs 0.8 s, due steps found in 1 s. Reach out for the 10 courses with most at risk 0.26 s. Suggestions for the
busiest course 0.01 s; Content needs a look 400 findings in 0.29 s; the timeline 0.05 s warm. Your week works out 43,908
learners in 3.1 to 4.4 s.

Chronify's tools (step X1, 2026-12-10, large site, warm): `php local/chronifycompliance/dev/ai-tool.php --user=2 --tool=<name>
--args='{...}'` prints what the model receives. Every one of the 27 tools answers in 0.15 s or less for an administrator
(course tools on the course with most learners, 2,901), and a result is 40 to 3,500 tokens (course_learners with 50 rows
the largest). The first call after the database starts takes several seconds while PostgreSQL reads the tables.

Ask Chronify on the large site (step X8, 2026-12-10, warm): `php local/chronifycompliance/dev/ai-golden.php --tools --user=2` times
the tools the 31 golden questions need on the course with most learners (2,901): every tool 0.2 s or less except run_report
(0.38 s for Active users); course_learners dropped from 1.8 s to 0.09 s once only the page's rows were worked out
(`result::page()` with a map). Prepared reads: quiz attempts 423 rows 0.01 s, submissions 303 rows 0.01 s, the course log
1,000 of 7,138 rows 0.28 s (22 s before the read used the log's course, anonymous and time index), enrolment methods 0.005 s.
A checked query of 1,000 quiz attempts 0.005 s; the query check 1,000 times 0.009 s. `--live` asks the connected AI.

Demo data for the screenshots: `dev/seed-assessment.php`, then `dev/seed-learner-reports.php` and `dev/seed-engagement.php`
(from the Moodle directory, on a small test site).

Building JavaScript: `dev/build-js.sh` (needs `npm ci` in the Moodle directory once). Language strings
must stay sorted: `dev/check-lang-order.py`.

## Release ZIP

Before each release, rebuild the vulnerability list: `php dev/build-vulnerability-list.php` (needs internet;
`--input=page.html` for saved pages). It merges new announcements into `data/vulnerabilities.json`, which ships.

Build the ZIP with `dev/build-zip.sh` (writes `build/local_chronifycompliance-<release>.zip` from the last commit).
`.gitattributes` leaves out `dev/`, `.github/`, `CLAUDE.md` and the local configuration files. Marketplace text and
screenshots are in `dev/marketplace/`.

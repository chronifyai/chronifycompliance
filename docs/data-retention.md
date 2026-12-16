# Data retention

Every table of the plugin, what it holds, and what keeps it from growing without limit. The hourly cleanup task
(*Chronify.Compliance cleanup*) applies the time limits; the observers remove rows of deleted courses and users at
once. Tables marked *no user data* hold no user ids (see `NO_USER_DATA` in `classes/privacy/provider.php`).

| Table | Holds | Limit |
| --- | --- | --- |
| `finding` | Problems found by checks | Resolved: 90 days. Fixed: two years (with their fixes). Open and ignored: as long as the problem exists. Deleted courses: at once |
| `fixlog` | Fixes, with values before and after, for undo | Two years. Deleted courses: at once |
| `pkg` | SCORM package analyses | Other parser versions: next cleanup. Package files gone: 7 days |
| `scan` | Full site scans | Finished or cancelled: 90 days. Stuck: cancelled after 6 hours |
| `audit` | Last check of each course and of the site | One row per course. Deleted courses: at once |
| `link` | Links found in course content | Replaced by each link check. Deleted courses: at once |
| `linkcheck` | Link check runs | The latest of each course is kept; others 90 days. Deleted courses: at once |
| `refresh` | State of each dataset (no user data) | One row per dataset; datasets removed in a newer version: next cleanup |
| `actday` | Events per learner, course and day | Daily data retention (default 730 days). Deleted users and courses: at once |
| `siteday` | Site totals per day (no user data) | Daily data retention |
| `compl` | Latest completion per learner and course | One row per learner and course. Deleted users and courses: at once |
| `scormev` | What learners' SCORM attempts reported, per package (no user data) | One row per SCORM activity; deleted activities: next cleanup |
| `score` | Weekly health score snapshots (no user data) | Two years |
| `connect` | Reserved for Connect (nothing writes to it in this build) | One row at most |
| `fixplan` | Reserved for signed fix plans (nothing writes to it in this build) | Deleted courses: next cleanup |
| `fwresult` | Status of each framework control (no user data) | Replaced on each evaluation; frameworks no longer chosen: next cleanup |
| `enrolfact` | Enrolments per course and method (no user data) | Last complete pass only; deleted courses: at once |
| `filefact` | Files and bytes per course, component and area (no user data) | Last complete pass only; deleted courses: at once |
| `pluginfact` | Plugin instances per course, and per plugin (no user data) | Last complete pass only; deleted courses: at once |
| `scormfact` | Learners and outcomes per SCORM activity (no user data) | Last complete pass only; deleted courses: at once |
| `progress` | Progress, last access and risk score per learner and course | Last complete pass only (refreshed nightly). Deleted users and courses: at once |
| `people` | Account created, last access and number of courses per account | Last complete pass only. Deleted users: at once |
| `asub` | Latest submission per learner and assignment: when, late or not, when graded and by whom | Last complete pass only (refreshed nightly). Deleted users and courses: at once |
| `aitem` | One row per assignment with the teacher who grades it most | Last complete pass only. Deleted courses: at once; deleted teachers no longer named |
| `gfact` | Final course grade per learner as a percentage, and whether it meets the grade to pass | Last complete pass only. Deleted users and courses: at once |
| `gcourse` | Final grade figures per course and report period (no user data) | Last complete pass only; deleted courses: at once |
| `qatt` | Finished quiz attempts: score, passed, when and how long | Last complete pass only. Deleted users and courses: at once |
| `qitem` | One row per quiz (no user data) | Last complete pass only; deleted courses: at once |
| `qques` | Attempts and right answers per quiz and question, with sums for how well each question tells strong from weak learners (no user data) | Last complete pass only; deleted courses: at once |
| `qbq` | Questions with their type, category, whether a quiz uses them and when last answered (no user data) | Last complete pass only |
| `qbcat` | Question categories (no user data) | Last complete pass only |
| `cchange` | Changes to courses, sections and activities from the standard log, and who made them | Daily data retention. Deleted users: their id is removed. Deleted courses: at once |
| `cscore` | Weekly health score of each checked course (no user data) | Two years. Deleted courses: at once |
| `msglog` | Prepared messages sent from the course report: kind, counts and date (no user data, no text) | Two years. Deleted courses: at once |
| `cweek` | Courses that need a look this week: the nightly ranking (no user data) | Replaced every night. Deleted courses: at once |
| `nrule` | Notification rules: on or off, settings, when each last ran, and who changed it | While the notification exists. Deleted users: their id is removed |
| `nsent` | Who was told about which problem and how many times, so nothing is sent twice | Until the reason is gone (finished, graded, fixed), at most a year after the last message. Deleted users: at once |
| `nlog` | Sent log of notifications: sent, skipped with reasons and channels (no user data, no text) | 12 months |
| `modview` | First and last time each person opened each activity | Until not opened for the daily data retention period. Deleted users and courses: at once |
| `dropuser` | Furthest activity each learner reached in a course, and when last seen | Last complete pass only. Deleted users and courses: at once |
| `dropstep` | Learners who reached each activity of a course (no user data) | Last complete pass only; deleted courses: at once |
| `dropcourse` | Starters, finishers and the biggest drop of each course (no user data) | Last complete pass only; deleted courses: at once |
| `ctime` | Course completions with when the learner was enrolled | Last complete pass only. Deleted users and courses: at once |
| `ctcourse` | Time to complete figures per course and report period (no user data) | Last complete pass only; deleted courses: at once |
| `cert` | Latest completion or certificate with an expiry per person | Last complete pass only. Deleted users: at once |
| `bissue` | Badges each person earned | Last complete pass only. Deleted users: at once |
| `bitem` | One row per badge (no user data) | Last complete pass only |
| `ucomp` | Proficient, in progress or not started per person and competency | Last complete pass only. Deleted users: at once |
| `citem` | One row per competency with ratings (no user data) | Last complete pass only |
| `fpost` | Forum posts with author, course and time to first reply (no text) | Last complete pass only. Deleted users and courses: at once |
| `fitem` | One row per forum (no user data) | Last complete pass only; deleted courses: at once |
| `fforum` | Forum figures per report period (no user data) | Last complete pass only; deleted courses: at once |
| `hatt` | H5P attempts: finished or not, and score | Last complete pass only. Deleted users and courses: at once |
| `hitem` | One row per H5P activity with its content type (no user data) | Last complete pass only; deleted courses: at once |
| `fbresp` | Feedback responses, without who answered (no user data) | Last complete pass only; deleted courses: at once |
| `fbrate` | Answers to rated feedback questions from 1 to 5, without who answered (no user data) | Last complete pass only; deleted courses: at once |
| `fbitem` | One row per feedback activity (no user data) | Last complete pass only; deleted courses: at once |
| `msgfact` | Messages sent per day, sender, course and kind: counts only, never the text | Last complete pass only, last 365 days. Deleted users: at once |
| `msgcourse` | Message figures per course, report period and kind (counts only, no user data) | Last complete pass only |
| `sesday` | Estimated seconds and sessions per person, course and day, from clicks (single clicks are not stored) | The refresh keep setting (default 730 days). Deleted users and courses: at once |
| `sesstate` | The time and course of each person's last click read, to join sessions across refreshes | Until the person has no click for the keep setting. Deleted users: at once |
| `gwait` | Work waiting for a grade per activity: counts only (no user data) | Last complete pass only; deleted courses: at once |
| `gteacher` | Teachers of each course with when they last opened it | Last complete pass only. Deleted users and courses: at once |
| `tscourse` | Time spent per course and report period: counts and medians (no user data) | Last complete pass only; deleted courses: at once |
| `odue` | Each person's required courses (due date, when finished, progress, last access) and renewals lapsed or due in 14 days | Last complete pass only. Deleted users and courses: at once |
| `attsess` | Past sessions of the Attendance activity and whether attendance was taken (no user data) | Last complete pass only; deleted courses: at once |
| `attlog` | How each learner was marked in each past session: present, late, excused or absent (no remarks) | Last complete pass only. Deleted users and courses: at once |
| `attuser` | Each learner and course with an attendance mark, and the last session marked | Last complete pass only. Deleted users and courses: at once |
| `readycourse` | Courses starting within 30 days and running courses, with their open readiness items (no user data) | Last complete pass only; deleted courses: at once |
| `gband` | One row per final course grade or withdrawal: letter band, percent, passed (no user data) | Last complete pass only; deleted courses: at once |
| `aiact` | Each AI action: who, course, action, provider, success, tokens and the error text of a failed action; never prompts or answers | Last complete pass only. Deleted users and courses: at once |
| `acsum` | Accessibility toolkit results per course: activities, failing activities, errors by kind (no user data) | Last complete pass only; deleted courses: at once |
| `acact` | Accessibility toolkit activities per course and type (no user data) | Last complete pass only; deleted courses: at once |
| `timebeat` | Time tracking beats waiting to be added up: person, course, activity, kind of page, seconds | Emptied every minute; beats older than a day are deleted |
| `timeday` | Active seconds per person, course, activity, kind of page and day | The time tracking retention setting (2 years by default). Deleted users and courses: at once |
| `timesess` | Sessions: start, end and active seconds | The time tracking retention setting. Deleted users: at once |
| `timeuc` | Each person's time in each course, measured or estimated | Last complete pass only. Deleted users and courses: at once |
| `timeuser` | Each person's time on the site in the last 30 days | Last complete pass only. Deleted users: at once |
| `timecourse` | Usual times per course: medians of those who completed and who stopped (no user data) | Last complete pass only; deleted courses: at once |
| `timecm` | Time per activity: people with measured time and their median (no user data) | Last complete pass only; deleted courses: at once |
| `timesite` | Time on the site per day and the median visit, the last year (no user data) | Last complete pass only |
| `userfield` | Profile field values used to filter reports | Last complete pass only. Deleted users: at once |
| `template` | Filter templates saved by administrators, private to each | Until the administrator deletes them. Deleted users: at once |
| `expert` | Requests the administrator sent to an expert team (ChronifyAI Experts or Kanonik Experts) from their own mail app (Ask an expert) | One year, or until the problem is gone. Deleted courses: at once |
| `fwreview` | Reviews of a framework mapping recorded on the site: who reviewed it, their role and note | Kept as the review history. Frameworks no longer shipped: at the next cleanup. Deleted users: at once |
| `recert` | Past completions kept when a course was opened again for renewal: completion date, grade, certificate, when and how it was reset, and who chose Reset now | Kept as the audit record. Undone resets: kept, marked undone. Deleted users and courses: at once |
| `dismiss` | Risk labels someone dismissed for a learner, with the note and the reasons at the time | Until a new reason appears or it is undone, then one year. Deleted courses and users: at once |
| `askpair` | Ask: which question people chose for a phrase, and how often (no user ids) | Questions gone from the pool: at the next cleanup. Chosen once: one year |
| `askword` | Ask: the site's own phrasings and who changed them last | Until an administrator removes them |
| `dash` | Dashboards each person saved from Ask or copied from the gallery, private to each | Until the person deletes them. Deleted users: at once |
| `term` | Term dates per course category, and who changed them last | Until an administrator removes them |
| `withdraw` | Withdrawals dataset: unenrolments per course and week (counts only) | Weeks past the data retention period |
| `content` | Content findings per course module (no user data), replaced every night | Current only; removed with the course |
| `pattern` | Course design patterns and outcomes for What works (no user data) | Current pass only |
| `activehour` | Each person's events by hour of the week over the last 60 days | Replaced every week; removed with the person |
| `contact` | Learners a teacher marked as contacted on Reach out, with their reasons then | 90 days; removed with the person |
| `ailog` | Each request to the connected AI (Ask Chronify): who asked, the question, tools, the tools called and with what, live reads, tokens, how many people were named | Question text and the tools called for the days set on Connect AI (30 by default), the rest 12 months; removed with the person |
| `aiconv` | Chats with Chronify: who, the title (the first question) and when | The days set on Connect AI after the last message (30 by default); removed with the person |
| `aimsg` | Messages of those chats: the question, and the answer drawn from the tools' results | With their chat |
| `aitask` | Tasks of My plan: owner, who added it, what to do, the course or person, where it came from, the problems behind it, due date and status | 12 months after it was closed; removed with its owner or the person it is about |
| `seqin` | Who is in which nudge sequence in which course, the step reached and why they left | 90 days after they leave; removed with the person or the course |
| `warnday` | Early warnings and completions per course and day (counts only), for week on week changes and the forecast's last run | 400 days |
| `taskday` | Task runs per task and day (no user data) | Daily data retention |
| `datasum` | Site totals per dataset, day and metric (no user data) | Daily data retention |

Daily data retention is the *Keep daily data* setting (default 730 days, about 24 months).

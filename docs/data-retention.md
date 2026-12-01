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
| `userfield` | Profile field values used to filter reports | Last complete pass only. Deleted users: at once |
| `template` | Filter templates saved by administrators, private to each | Until the administrator deletes them. Deleted users: at once |
| `expert` | Requests the administrator sent to an expert team (ChronifyAI Experts or Kanonik Experts) from their own mail app (Ask an expert) | One year, or until the problem is gone. Deleted courses: at once |
| `taskday` | Task runs per task and day (no user data) | Daily data retention |
| `datasum` | Site totals per dataset, day and metric (no user data) | Daily data retention |

Daily data retention is the *Keep daily data* setting (default 730 days, about 24 months).

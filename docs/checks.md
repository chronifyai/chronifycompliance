# Chronify.Compliance checks

Every check is read-only. Fixable checks show a preview first, write a fix log entry, and can be undone.
Each check can be switched off, or given another severity, in *Site administration > Plugins > Local plugins > Chronify.Compliance > Checks*.

Checks are grouped in packs: **Completion**, **Content**, **Site and performance** and **Security**. The settings page lists the checks by pack, and each pack gets its own score.

Severity: **Critical** means learners can never complete, or complete when they should not. **Warning** means a likely mistake. **Info** is a suggestion.

## Course completion

### No completion conditions (`nocriteria`) · Critical
Course completion is on, but no completion conditions are set, so nobody can ever complete the course. It is Critical when activities track completion (completion is clearly intended), Info otherwise. **Fix:** open *Course completion* and choose the conditions.

### Completion tracking off (`trackingoff`) · Info · fixable
Activities have completion conditions, but completion tracking is off in the course settings, so nothing is recorded. **Fix:** turn on completion tracking (the plugin's fix does this, and undo turns it off again).

### Key activity not required (`trackednotrequired`) · Warning · fixable
A graded or key activity (quiz, SCORM, assignment, H5P, lesson) tracks completion but is not one of the course completion conditions, while other activities are. Usually the activity was forgotten. It is skipped when the activity conditions use "any". **Fix:** add the activity to the course completion conditions.

### Activity added after completion was set up (`addedaftercriteria`) · Warning · fixable
A key activity (quiz, SCORM, assignment, H5P, lesson) or an activity with a grade or submission rule was added after the completion settings were last saved, and is not required. Moodle does not add new activities to the conditions by itself. The save time comes from the plugin's own record, so a course is checked once its completion settings have been saved after the plugin was installed. Logs are not read. **Fix:** add the activity to the conditions.

### Completed in a fraction of the usual time (`completedfast`) · Warning
In the last 90 days at least 3 learners completed the course in under a quarter of the usual active time: the median time of everyone who completed it, once at least 10 have. They may have clicked through without taking the content in. Time comes from time tracking, with the estimate from clicks for days before measuring began; the check is skipped when time tracking is off. The same rule gives the Fast tag on Course progress, and the finding links to Course progress filtered to the course and to Fast. **Fix:** look at those learners and at whether the course can be completed without the content, for example by requiring a passing grade.

### Weak completion condition (`weakcondition`) · Info
A required activity completes just by opening it, or by the learner ticking it. Completion then does not show that the work was done. SCORM activities are covered by "SCORM completes on view". **Fix:** use a stronger rule (grade, submission, passing grade) where it matters.

### Pass grade missing (`nopassgrade`) · Critical · fixable
"Receive a passing grade" is required but the grade to pass is 0, so any grade counts as a pass. Or the course grade condition has no pass value, so nobody can ever meet it. **Fix:** set the grade to pass (you enter the value in the preview).

### Pass grade can never be reached (`passgradeunreachable`) · Critical · fixable
The grade to pass is higher than the activity's maximum grade (Moodle does not check it again when the maximum grade is lowered later), the course grade condition is higher than the maximum course grade, or a quiz has no questions with marks. Nobody can pass, so nobody completes. **Fix:** set a grade to pass up to the maximum (you enter the value); an empty quiz needs questions.

### Grade completion without a pass requirement (`overlapgrade`) · Warning or Info · fixable
The activity completes on "receive a grade" but has a grade to pass. If the grade item is hidden, Moodle ignores the pass mark and failing learners complete it (Warning). If it is visible, failing learners see "complete (failed)", which does not count towards course completion; that is correct but often surprises teachers (Info). **Fix:** also require a passing grade.

### Required activity unreachable (`unreachable`) · Critical, or Warning
A required activity cannot be opened by a normal learner: it, its section or the subsection holding it (Moodle 5) is hidden, or its access restrictions can never be met (a deleted activity, grade item, group or grouping, or an activity without completion). Critical. These are warnings: hidden only from the course page, an empty group (it may fill at enrolment), an "until" date in the past, and a passed close date of a quiz, SCORM, choice or feedback or cut-off date of an assignment or forum. Dates are ignored once the course end date has passed. "Or" restrictions are only reported when every branch is impossible. Restrictions from other plugins (profile fields, third-party conditions) are not judged. **Fix:** correct the visibility, the restriction or the date.

### Circular dependency (`circular`) · Critical
Activities whose restrictions need each other to be completed first (directly, through their sections, or through "previous activity"), or courses that are each other's completion prerequisite. Nobody can get past them. **Fix:** remove one of the restrictions in the loop.

### Self completion block missing (`selfcompletionblock`) · Critical · fixable when the block is enabled
Self completion is a condition, but the course page shows no Self completion block (a block added to the site or a category with "Display throughout" counts). Moodle disables this block on new sites; then learners can only mark themselves complete in the Moodle app. **Fix:** add the block, or enable it on the site first, or use another condition.

### Broken prerequisite course (`prereqbroken`) · Critical
A course required for completion no longer exists, does not track completion, or has no completion conditions itself. **Fix:** update the prerequisite condition or fix the other course.

### Nobody can mark completion (`manualrole`) · Critical
"Manual completion by others" uses a role that no active (not suspended) user has in the course or above it, a role that is not allowed to mark completion (`moodle/course:markcomplete`), or a role that no longer exists. **Fix:** assign the role or the capability, or change the condition.

### Activity settings block completion (`activityrules`) · Critical, or Warning
An activity's own settings work against its completion rule: an assignment requires a submission but no submission type is enabled; an H5P activity requires a grade but attempt tracking is off; a quiz requires a passing grade with limited attempts and without "or all available attempts completed" (always a warning). Critical for required activities, warning for the others. **Fix:** change the activity settings or the rule.

### Learners cannot enrol (`enrolment`) · Warning
The course has completion conditions but no enabled enrolment method (guest access does not count), or every method has passed its end date. Courses that have ended are skipped. **Fix:** enable an enrolment method or extend its dates.

### Date or duration condition cannot be met (`datecriteria`) · Critical, or Warning
"Days after enrolment" is longer than every enabled enrolment method lasts, so enrolments end first (critical). Manual enrolment counts as unlimited: its period is only the default of the enrol dialog. Or the completion date is after the course end date (warning). **Fix:** shorten the condition, lengthen the enrolment, or correct the dates.

### Required activity deleted (`requireddeleted`) · Critical · fixable
A completion condition refers to an activity that was deleted, is being deleted, or belongs to another course. With "all activities" nobody can complete. **Fix:** remove the condition (undo adds it back). Learners who met every other condition are marked complete the next time their progress changes; the fix does not recalculate completion.

### Course readiness

Nine checks look at courses that start within the next 30 days. The first seven are the same items as the Course readiness report; the last two (self enrolment and due dates) show in the course report's Ready to launch. Courses that already started, or start later, are not checked. Broken links come from the link check and are shown only in the report.

### No teacher in a course starting soon (`readyteacher`) · Warning
Nobody has a teacher role (editing teacher or non-editing teacher) in the course. **Fix:** enrol a teacher.

### No learners in a course starting soon (`readylearners`) · Info
No active learner enrolment yet. **Fix:** enrol the learners, or check the enrolment method that should add them.

### Course starting soon is hidden (`readyvisible`) · Warning
The course is hidden from learners. **Fix:** show the course, or set it to show on its start date.

### No end date in a course starting soon (`readyenddate`) · Info
The course has no end date, so it never shows as finished. **Fix:** set the course end date.

### Few activities in a course starting soon (`readyactivities`) · Warning
Fewer than three activities (text and media areas do not count). **Fix:** add the course content before it starts.

### Empty sections in a course starting soon (`readysections`) · Info
A section after the first has nothing in it. **Fix:** add content or delete the section.

### Completion off in a course starting soon (`readycompletion`) · Info
Completion tracking is off and no activity tracks completion. When activities do track completion, *Completion tracking off* reports it instead. **Fix:** turn on completion tracking and set the completion conditions.

### Self enrolment misses the start of a course starting soon (`readyenrolment`) · Info
An enabled self enrolment method closes before the course start date or opens after it. One finding per method. **Fix:** change the method's enrolment dates in *Enrolment methods*, or leave it when it is intended.

### Due date outside the dates of a course starting soon (`readyduedates`) · Warning
An assignment (due date) or quiz (close date) is due before the course starts or after it ends. One finding per activity. **Fix:** change the activity's due date, or the course dates.

## Site

### Completion tasks (`completiontasks`) · Critical or Warning
The scheduled tasks "Calculate regular completion data" and "Completion mark as started" are disabled (Critical), have never run, are late or are failing (Warning). Learners are not marked complete while they do not run. **Fix:** enable the tasks and make sure cron runs.

### Cron not running (`cronstale`) · Critical
Cron is disabled, has never run, or has not started recently (setting, default 15 minutes). **Fix:** fix the cron job of the server.

### Completion disabled on the site (`completiondisabled`) · Critical
Completion tracking is off for the whole site while courses have completion set up. **Fix:** turn on *Enable completion tracking* in the advanced features.

### Moodle performance and status checks (`coreperformance`) · per result
Reads Moodle's own Check API results of the types *performance* and *status* (*Site administration > Reports > Performance overview* and *System status*, including checks of other plugins). Every result that is not OK becomes one finding: critical and error are Critical, warning is Warning, info and unknown are Info. The problem links to the setting core points to. Skipped: this plugin's own checks, and `core_dbschema` (it compares the whole database schema and is slow). **Fix:** follow the link to the setting.

### Failing tasks (`failingtasks`) · Warning
Scheduled tasks (not turned off) and ad hoc tasks that Moodle keeps retrying because they fail. The completion tasks are covered by `completiontasks`. **Fix:** *Scheduled tasks* and *Ad hoc tasks*: open the task log and fix the cause.

### Caching (`caching`) · Warning or Info · fixable
The language string cache or the template cache is off (Warning; one click turns it back on, unless config.php sets it). Sites with 1,000 or more users active in the last 30 days whose application cache uses the default file store (Info). **Fix:** one click, or *Caching > Configuration* for a Redis or Memcached store.

### PHP and database support (`phpdbsupport`) · Warning or Info
PHP, PostgreSQL, MySQL or MariaDB versions whose makers no longer give security updates (Warning), or stop within 90 days (Info). The end dates are kept in the check (`PHP_END`, `DB_END`) and updated with the plugin. Unknown versions are not reported. **Fix:** plan the upgrade with the server team.

### Backup status (`backupstatus`) · Warning or Info
Automated course backups are off (Info: many sites back up the whole server, so it costs the health score little), or courses failed their last automated backup (Warning). For frameworks, backups off still counts as a gap: NIST CSF 2.0 PR.DS-11 is Not met until automated backups run, or you show your own server backups as evidence. **Fix:** *Automated backup setup* and the *Backups* report.

### Log table keeps growing (`logretention`) · Warning
The standard log keeps events for ever while the site logs 10,000 or more events a day on average over 30 days. The counts come from the plugin's activity data (`siteday`), not from the log table. **Fix:** set *Keep logs for* in the standard log settings, after checking what your reports need.

### Plugin upgrade readiness (`upgradeready`) · Warning or Info
Plugins waiting for their upgrade, new and not installed, or missing from the disk (Warning). Add-on plugins whose version.php declares support only up to a Moodle version before the next one (Info). **Fix:** *Notifications* to finish upgrades; plugin updates before the next Moodle upgrade.

Every site check has a demo site scenario with a failing and a passing state, except `coresecurity` and `coreperformance`, which report whatever Moodle's own checks find on the site.

The site checks also appear in *Site administration > Reports > System status*, except the two that read Moodle's own checks.

### PHP opcache (`opcache`) · Warning
PHP opcache is off, or under 5% of its memory is free (or it reports itself full), so the server keeps compiling Moodle™'s code again. Read as the plugin's pages last saw it, because tasks run on the command line, which has its own opcache settings; a note older than 30 days is not used. **Fix:** turn on opcache and give it more memory (`opcache.memory_consumption`) on the web server. A server change: the plugin changes nothing.

### Free disk space (`diskspace`) · Warning or Critical
Free space where moodledata lives is under 10% or under 5 GB (Warning), or under 5% (Critical). **Fix:** free up space or give the server a larger disk. A server change: the plugin changes nothing.

### Temp, cache and trash folders (`tempfiles`) · Warning or Info
The temp, cache and trash folders in moodledata hold over 5 GB (Warning), or grew by a quarter and at least 1 GB since a week before (Info). The nightly task *Note the size of the temp, cache and trash folders* adds them up and keeps 60 days of totals; the check reads that note. At most 200,000 files are read, so a huge folder is reported as "at least". **Fix:** purge the caches, and check that the scheduled tasks that clean temp files and the trash run.

### Ad hoc task queue (`adhocbacklog`) · Warning
An ad hoc task has waited over an hour, or more than 1,000 are due and not started. **Fix:** *Ad hoc tasks*: see what waits, and give cron more runners or time.

### Session store (`sessionstore`) · Info
Sessions are kept in the database or in files while 1,000 or more people were active in the last 30 days. **Fix:** a session store such as Redis or Memcached (*Session handling*). A server change: the plugin changes nothing.

### Large courses (`largecourses`) · Info
Courses using over 5 GB of files each, from the storage data (Storage report), with the share kept in backups. **Fix:** remove old course backups and files no longer used.

### Age of the newest backup (`backupage`) · Warning
Automated backups are on, but the newest successful one is over 7 days old, or none has finished yet. Nothing is reported while no automated backup has run. **Fix:** *Backups report*: see why they fail or do not run, and check cron.

## Security

### Moodle security checks (`coresecurity`) · per result
Reads Moodle's own security checks (*Site administration > Reports > Security checks*, including checks of other plugins such as "No authentication"), with the same mapping as above. Skipped: `core_publicpaths`, because it requests the site's own web addresses, and a site audit makes no web requests (step C3 checks exposed files without them). **Fix:** follow the link to the setting. Nothing is changed automatically.

### Administrators without multi-factor authentication (`adminmfa`) · Critical
Multi-factor authentication (*Site administration > Plugins > Admin tools > Multi-factor authentication*) is off, or some site administrators have no second factor set up (an authenticator app, a security key or text messages; revoked factors do not count). With the email factor on, every administrator has a second factor. Administrators who sign in through a provider (OAuth 2, SAML2, Shibboleth, CAS, OpenID Connect, LTI or MNet), or with a sign in method the *Authentication type* factor lets through, are protected there and not counted. When every administrator signs in that way the check gives Info (*handled by your sign in provider*), and frameworks count it as no evidence either way. **Fix:** *Start setup* opens a two step wizard: choose the factors (authenticator app, security key or passkey, email code), then who is asked (administrators only by default, through the Non administrator factor) and how many days people have to set up (grace period, 7 days by default). The review shows every setting that changes and warns before applying; the change is logged and can be undone.

### Inactive administrator accounts (`inactiveadmins`) · Warning
Site administrators (not suspended) who have not logged in for 90 days or more. **Fix:** remove the administrator role from accounts nobody uses, or suspend them.

### Weak password policy (`passwordstrength`) · Warning
The password policy is off, the minimum length is below 8 characters, or accounts are never locked after failed logins. Moodle's own password policy check is not imported, because this check covers it. When nobody who can sign in uses a Moodle password (everyone signs in through a provider), the check gives Info instead and frameworks count it as no evidence either way. **Fix:** *Start setup* opens a two step wizard: length and character rules (12 characters suggested), then the lockout threshold (10 suggested). The review shows every setting that changes; the change turns the policy on, is logged and can be undone.

### Open self registration (`selfregistration`) · Warning or Info
Email based self registration is on. Warning without allowed email domains and reCAPTCHA; Info with reCAPTCHA only, or limited to email domains. **Fix:** *Manage authentication*: turn self registration off, or limit the domains and turn on reCAPTCHA.

### Guest access (`guestaccess`) · Warning or Info
Visitors are logged in as guest automatically (Warning); the login page offers guest access, or courses let guests in without a password (Info). **Fix:** the guest settings in *Site security settings*, *Manage authentication* and the guest access enrolment method.

### Risky capabilities for everyone (`riskyroles`) · Critical
The authenticated user, guest or default front page role is allowed capabilities with configuration, data loss or XSS risk across the site, beyond Moodle's defaults for that role. One finding per role. **Fix:** *Define roles*: reset the role or remove the capabilities.


### Personal data shown to everyone (`personaldata`) · Critical
The roles everyone gets (authenticated user, guest and the default front page role) are allowed capabilities that show other people's personal data across the site, such as *View all grades* (`moodle/grade:viewall`) or full user details, beyond what Moodle gives them by default. Every learner could then see every other learner's grades. Capabilities that also risk configuration, data loss or scripts are reported by `riskyroles` instead. Counts toward FERPA 99.12 and 99.31(a)(1), GDPR Art. 5(1)(f) and 32, and NIST CSF 2.0 PR.AA-05. **Fix:** *Define roles*, remove the capability from the role (Prohibit or Not set).
### Profiles visible without logging in (`profilevisibility`) · Warning · fixable
*Force users to log in for profiles* is off (and the whole site does not force log in), so anyone can see user profiles: names, pictures and the details users chose to show. Matters for FERPA directory information and GDPR data protection by default. **Fix:** one click turns *Force users to log in for profiles* on (preview and undo).

### Events are not logged (`logging`) · Critical
No installed log store is on (*Manage log stores*), so Moodle records no events and there is no audit trail. **Fix:** turn on the standard log, or another log store.

### Privacy officer not reachable (`privacyofficer`) · Warning or Info · fixable
*Contact the privacy officer* is off, so users cannot reach the privacy officer from their profile (Warning, one click fix), or no role is chosen as *Privacy officer role mapping*, so data requests reach only site administrators (Info). **Fix:** *Privacy settings*.

### No site policy to agree to (`sitepolicy`) · Warning
With the core handler, no *Site policy URL* is set. With the Policies tool, no policy has an active (current, not archived) version that logged in users must accept; optional policies do not count. **Fix:** *Privacy settings* or *Manage policies*.

### No data retention period (`dataretention`) · Warning
The data registry has no default purpose (with its retention period) for the site or for users (*Data registry defaults*), or the core task *Expired retention period*, which flags data for deletion, is turned off. Each is its own finding. **Fix:** set the defaults in the data registry and turn the task on.

### Data requests waiting too long (`datarequests`) · Warning
Requests to export or delete data (privacy tool) still pending, awaiting approval, approved or processing after 30 days. GDPR asks for an answer within one month. The message gives the count and the oldest wait. **Fix:** *Data requests*.

### Debug messages shown to everyone (`debugdisplay`) · Warning or Critical · fixable
*Display debug messages* is on, so errors appear on the page for everyone. Critical with the Developer debug level. **Fix:** one click turns the display off (undo turns it back on). When config.php sets it, the problem says so and there is no one click fix.

### Session and cookie settings (`sessioncookies`) · Warning or Info · fixable
Session cookies without HttpOnly, which only happens on old upgraded sites or when config.php turns it off (Warning; one click fix unless config.php sets it). Sessions that stay logged in for more than a day without activity (Info). **Fix:** HttpOnly by one click or in config.php; the session timeout in *Session handling*.

### Web services on without need (`webservices`) · Info · fixable
Web services are on, but no protocol is enabled and the mobile app is off. **Fix:** one click turns web services off (undo turns them back on).

### Risky web service tokens (`wstokens`) · Warning or Critical
Permanent tokens without an expiry date (Warning), and tokens of site administrators (Critical). **Fix:** *Manage tokens*: give tokens an expiry date, and use a dedicated user with only the needed capabilities instead of an administrator.

### Files exposed in the web folder (`exposedfiles`) · Critical
The data folder is inside the Moodle folder, or copies of config.php (for example `config.php.bak`, `config.old`, `config.php~`) are in it. Checked on disk, without web requests. **Fix:** move the data folder out of the web folder and delete the copies.

### Known Moodle security issues (`corevulnerabilities`) · Critical or Warning
Compares this Moodle release with the Moodle security announcements shipped in `data/vulnerabilities.json`. Critical when at least one missing fix is for a serious issue, Warning for minor ones; the message names the release to upgrade to. A version older than every supported branch is reported when the announcements say "and earlier unsupported versions". Info when the shipped list is more than 180 days old. **Fix:** upgrade Moodle; update the plugin for a newer list.

### Available updates (`availableupdates`) · Warning or Info
Reads what Moodle's own update check already stored: a newer build of this Moodle version (Warning, it carries the security fixes), plugin updates (Info), update notifications off or not checked for 7 days (Info). The plugin makes no web request. **Fix:** *Notifications* and *Plugins overview*.

### Add-on plugins with known security problems (`pluginvulnerable`) · Critical, or Warning
Installed add-on plugins whose release is older than the fix of an advisory in `data/plugin-advisories.json`, a list kept by hand and updated with each release (Critical), or whose release cannot be compared with it (Warning). One finding per plugin. **Fix:** update the plugin from *Plugins overview*.

### Add-on plugins no longer kept up to date (`pluginabandoned`) · Warning
Add-on plugins whose installed release is more than 3 years old, by the date in its version number, when Moodle's own update check knows nothing newer. One finding per plugin. **Fix:** a supported replacement (`data/plugin-replacements.json`), or uninstall.

### Add-on plugins not declared for this version (`pluginunsupported`) · Warning
Add-on plugins whose installed release declares a supported range in its version.php that leaves out the running Moodle version. Plugins that declare no range are not judged. **Fix:** a newer release (named when the update check knows one), or ask the maintainer.

All three read the plugins installed on the site through Moodle's plugin manager and the newer releases Moodle's own update check stored; the plugin makes no web request.

The vulnerability list is rebuilt before each release with `php dev/build-vulnerability-list.php`, which reads https://moodle.org/security/ (or saved pages with `--input`) and merges new announcements into the list; nothing is removed.

One click setting fixes show the exact change and a warning first, change only that one setting, are logged in *Reports > Config changes*, and can be undone from the fix history; undo is refused when the setting was changed again since.

The security checks also appear in *Site administration > Reports > Security checks*. Each has a demo site scenario (`tests/classes/demo/site_scenario/`) with a failing and a passing state.

## SCORM

### SCORM settings cannot be met (`scormstatusmismatch`) · Critical · fixable
The activity requires a status the package never reports (for example "passed" from a package that reports "completed"), or a score from a package that never sends one. What the package reports comes from learners' attempts (high confidence), the authoring tool settings (medium) or the manifest (low). Also reports packages Moodle cannot launch: no SCO, or imsmanifest.xml inside a folder of the zip. If learners are already marked complete, the message says so: something else is completing them. **Fix:** apply the recommended status setting; republish broken packages.

### SCORM requires a grade but sends no score (`scormgradenoscore`) · Critical or Info · fixable
"Require grade" or "Require passing grade" on a package without a quiz. When a learner finishes, Moodle records a grade of 0 (opening alone records nothing). With a grade to pass the 0 is always a fail and nobody completes (Critical); without one, the rule only means "finished" and every learner shows 0 in the gradebook (Info). Known from the authoring tool settings (Storyline, Rise) or from learners' attempts that report a status but never a score. Activities graded by "learning objects" are skipped. **Fix:** remove the grade rules and require the status the package reports.

### SCORM completes on view (`scormrequireview`) · Warning · fixable
Viewing is the only completion condition, so opening the package completes it. **Fix:** require the status the package reports.

### SCORM package sends no status (`scormnostatus`) · Critical
At least five recent attempts never reported a completion or success status. A status-based rule can never be met. **Fix:** republish the package with LMS reporting turned on.

### Multi-SCO package completes too early (`scormmultisco`) · Warning · fixable
A package with several SCOs completes when any one of them reports a status. **Fix:** require all SCOs to return a status.

### SCORM score and pass grade differ (`scormpassgrade`) · Warning · fixable
The minimum score required for completion is different from the grade to pass, so learners can complete while failing, or pass without completing. **Fix:** align the grade to pass with the score.

### SCORM quiz and completion (`scormquiz`) · Critical, Warning or Info · fixable
Moodle compares "Require minimum score" with the raw score the package reports, and every completion rule must be met. The pass mark comes from the authoring tool (for example a Storyline quiz) or the manifest mastery score; learners' attempts show whether scores are out of 100. Reported: the minimum score can never be reached because scores are out of fewer points (Critical); the minimum score differs from the quiz pass mark, so learners see "passed" without completing, or complete while failing (Warning); the package completes without its quiz being passed and no minimum score is set (Info). Nothing is reported when "passed" is required from a package that only reports "passed" after the quiz. **Fix:** set the minimum score to the pass mark (or the same share of the maximum points).

### Heavy SCORM package (`scormheavy`) · Info
The package is large for its first screen, slides or videos (rough estimate over the threshold, default 10 Mbps) or has more than 1,000 files. This is a size warning, not a measured speed: the estimate divides the first screen by 5 s, the largest slide asset by 2 s and adds the video bitrate (×1.5), with uncompressed sizes and no latency or caching. Moodle cannot know a learner's connection. **Fix:** compress media in the authoring tool.

### SCORM display size (`scormstage`) · Info
A fixed-size package (for example 960×540) does not fit the frame or pop-up the activity gives it, or the side table of contents takes width from it. **Fix:** adjust the display settings, or publish the package responsive.

### Language builds share saved progress (`scormmultibuild`) · Critical, or Info when the builds match
The package holds several complete course builds (usually one per language) behind one SCO, so all languages share one saved-progress record. If the builds differ (player version, slides, variables, objects on a slide), learners who switch language get endless loading or a blank screen. **Fix:** republish every language from one source project (translation export and import) with the same player version.

### Package replaced after learners started (`scormreplaced`) · Warning · fixable
The package was replaced while attempts still hold saved progress from the earlier version. The saved position can point to slides or lessons that no longer exist. **Fix:** reset the affected attempts, or set "Force new attempt" so completed learners start clean (the plugin's fix); avoid replacing packages after learners started.

### Saved progress too large for SCORM 1.2 (`scormsuspenddata`) · Warning or Info
SCORM 1.2 allows 4,096 characters of saved progress. Attempts over or near it are reported, as are packages that turn off their own limit on sites with SCORM standards mode on (Moodle then refuses longer saves). **Fix:** republish as SCORM 2004 (64,000 characters).

## Link check (extra, on request)

Not part of the completion audit and not counted in the health tiles. A teacher presses *Check links* on the course report; the check runs in the background for that course only.

New courses can also be checked automatically (setting *Check new courses automatically*, off by default): a scheduled task every 10 minutes checks courses created in the last 30 days (*New course period*) whose content changed since their last check and has not changed for 10 minutes, at most 20 courses per run. Courses older than that are only checked on request.

- **Where links are read:** course and section summaries, activity descriptions, page content, book chapters, lesson pages, glossary entries, question texts (latest version), URL activities, and links inside PDF, Word, PowerPoint and Excel files stored in the course (up to 20 MB each). Forum posts and other learner writing are not read.
- **Broken:** page not found (404, 410), a domain that does not exist, a link to a deleted activity or course, a missing file (embedded or via pluginfile.php), or a link to a draft file (only works for its author). **Fix:** edit the text with the *Edit* link.
- **Could not verify:** the site refused the check (401, 403, 429), timed out, had a certificate problem or a server error. Open the link yourself.
- **Not checked:** blocked by the site's HTTP security settings, or the limit per check was reached.

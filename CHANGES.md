# Changelog

## 1.44.0 (2026-12-16): Your free compliance review

- Your free compliance review, under Help for site administrators: thirty minutes with ChronifyAI Experts and Kanonik
  Experts about your own site, at no cost. Step 1 makes a review file, step 2 opens www.chronifyai.com/freereview in a
  new tab, where the administrator sends the request and uploads the file. The plugin sends nothing.
- The review file is one JSON file made on the site in a few seconds: site and server, health score with its history,
  red flags, every open problem, upgrade readiness with every plugin to update, plugins, frameworks, courses that need
  a look with every issue each has, settings and, when ticked, My plan. Courses are numbered unless Include course
  names is on; people are counted, never named; no passwords, keys, emails, IP addresses, file contents or server
  paths. See what is inside shows the same content as pages to read or print.
- The offer: a card on the Overview (Not now hides it for 30 days, Do not show this again for good, 90 days after a
  download), and one line under Do these first when the card is away, on Upgrade readiness when something blocks the
  upgrade and on Frameworks when controls are not met. Site administrators only; Free review offer on the Features
  page turns it off for everyone.
- Ask: How do I get a free review of my site? Help: Your free compliance review. Privacy: the two preferences it keeps.

## 1.43.1 (2026-12-16): Help and documentation brought up to date

- Help: Connect AI's Test connection tries without saving, the stored key and the key check; What was sent counts the
  people named and opens each question's detail; notifications, nudge steps and prepared messages are written in the
  rich text editor with placeholder buttons and are cleaned when saved and sent. New screenshot of a prepared message.
- Data retention: What was sent keeps the tools called for as long as the question text.
- Marketplace text: the rich text editor and Features.

## 1.43.0 (2026-12-16): Features, turn sections of the plugin on or off

- Features, under Data processing for site administrators, chooses what this site uses. Everything starts on.
- Sections: Completion, Security and Compliance, Reports and Notifications. A section turned off leaves the menu for
  everyone, its pages say it is off (with Turn on for site administrators and a way to a section that is on), its tasks
  and messages stop, its checks no longer run or count, Ask leaves out questions about it and Ask Chronify its tools.
  Turning a section off asks first and lists what stops. Nothing is deleted.
- Inside each section, features that can be turned off on their own: Completion and SCORM checks, Courses that need a
  look, Risk labels, Reach out (needs Risk labels), Recertification, Content findings and What works; Security and Site
  health checks, Upgrade readiness and Plugins, Frameworks (needs Security checks); Learning, Assessment and Engagement
  reports, Course and learner reports, Dashboards; Notifications, Nudge sequences, Prepared messages. On every page: Ask
  and the Teacher panels.
- With fewer than two sections on, the Overview is hidden and the plugin opens on the section that is on. The health
  score is made only from the sections that are on, and hidden when neither Completion nor Security and Compliance is.
- Each change is logged as an event (Feature turned on or off). Built from the Features, FeaturesConfirm and FeatureOff
  boards.

## 1.42.3 (2026-12-15): Fixes from the team review, and a rich text editor for messages

- Connect AI: Test connection tries the provider, model and key on the page without saving them; only Save keeps them,
  so a key the browser filled in never replaces the stored one. The stored key shows as its last four characters with
  Change key, and the key box tells password managers to leave it alone. A key that does not look like one for the
  chosen service (sk-ant- for Claude, sk- for OpenAI) is refused and the stored key stays (AISettings board).
- What was sent: Names shows how many people were named in what was sent (None, 12 names, or Not sent when nothing
  reached the service), counted when it happens; rows from before say whether the setting was on. Each question opens
  to what was read, the names, where it was sent with its tokens, live reads and any error (AILog board).
- The search box at the top of every page draws one focus ring around the whole box, whatever the theme does to inputs.
- Notifications, nudge sequence steps and prepared messages are written in the site's rich text editor: bold, italic,
  lists, headings, quotes and links. Placeholders are chips that go in at the cursor, and a placeholder the message does
  not fill is pointed out before saving. Texts saved before open as paragraphs and still go out as written.
- What a message may hold is cleaned when it is saved and again when it is sent or previewed: only a few formatting tags
  stay, links only to https, http and mailto addresses, no scripts, styles, frames, images, forms or event attributes.
  Placeholders are filled in as words, never as markup, and a link can point at a placeholder only when that placeholder
  is an address the plugin made (such as {link} or {courselink}). Subjects stay one line of plain text. Hostile cases
  are in the tests.
- Ask answers and the Site health dashboard link each problem to its guided fix only when it has one; every other
  problem opens its card on Security and Compliance or the course report. Site health problems are now listed among the
  checks there. An old guided fix link opens the problem's card with a note instead of an error.

## 1.42.2 (2026-12-11): Summary cards and charts in Ask Chronify

- An answer that reads a course, person or site summary always comes with a summary card: four tiles and, for a course,
  completion against the target (the fill, a mark at the target and how many more completions reach it). It opens beside
  the chat like any report, with Save as dashboard, PDF and Add to my plan (AIChatSummary board).
- A question that asks for a graph, chart or plot gets one: the model's choice when it can be drawn, else the read with
  most rows, else a result's own totals as bars. Days, weeks and months stay in their order; a number some rows leave out
  is drawn from the rows that have it. When nothing can be drawn, the answer says so.
- Chronify no longer writes about a chart or anything below in its text (prompt version 7).
- Figures ending in percent read as percentages (Completed 68%).

## 1.42.1 (2026-12-11): Fixes from site testing

- PDF exports of the course report, the learner report and Upgrade readiness load Moodle™'s file library themselves
  (Call to undefined function send_file() on some sites). A test checks every page that sends a file.
- Certificates come from whichever certificate plugin a site has: Moodle™'s Certificate manager (tool_certificate, now
  with or without an expiry date, archived issues left out) and Custom certificate (mod_customcert). Certificates that
  never expire show No expiry on the learner report and never lapse; Certifications and renewals and overdue renewals stay
  about certificates that expire. Without either plugin the Certificates section is left out unless renewals fill it.
- Recent completions on Active users show the date and time for anything before today (Feb 10, 2026 9:16 PM).
- Filled buttons written as links (Prepare a reminder, Ask Chronify and others) keep their own text colour, so they stay
  readable with Match my theme.
- Change who gets it on a prepared message opens a step in the panel: the group (Overdue, Stuck, At risk), a search and
  everyone in the group with a box to untick, Select all and Select none. The message keeps its text; only the people
  ticked get it, also when it goes to the background task (CRMessageWho board).
- My plan's status is a list the browser draws, saved when changed, so the table no longer cuts it off.

## 1.42.0 (2026-12-11): Answers in a request of their own

- Asking keeps the question and opens the chat at once; the chat page then asks for the answer in a request of its own
  (`chat_run.php`) and reads what Chronify is doing (`chat_progress.php`). Both use a signed run token instead of the
  login session, so a slow answer never holds the person's session and one question can no longer wait behind another.
- One answer at a time per chat (a lock); a second request for the same answer only waits for it.
- A failure on the way is written into the chat. When the page hears nothing for 20 seconds it says the server has not
  begun; after 200 seconds it stops waiting and offers Ask for the answer again. A question left without an answer for
  more than 10 minutes is not asked again on its own when the chat opens: it shows the same button.
- Explain and fix and Ask Chronify in the Ask box work the same way.

## 1.41.11 (2026-12-11): Claude's Model list starts with the default

- With a Claude key, the Model list put the newest model first and chose it (Claude Fable 5.2, the most expensive). It now
  puts the plugin's default first, Claude Sonnet 5.5, marked recommended. A model you chose stays chosen.

## 1.41.10 (2026-12-11): One deadline per answer

- An answer has two and a half minutes in all. Every request to the AI gets only the time left, and when it runs out the
  chat says the AI took too long and suggests asking again or a faster model, instead of waiting on.

## 1.41.9 (2026-12-11): Add to my plan, read cards and longer answers

- Add the plan to my plan, Add to my plan, Save as dashboard and Allow once or Not now on a read card work again from the chat:
  the chat's own script stopped every form that was not a question.
- Each reply may use up to 8,000 tokens (was 1,500), and a reply that ran out of room before writing anything is asked once
  more with twice the room. Claude and OpenAI models that think first no longer show The answer was cut off before it
  started.
- With OpenAI's Responses API, earlier answers in a chat go back as the model's own output messages.

## 1.41.8 (2026-12-11): Answers within about a minute and a half

- After 75 seconds of reading, Chronify is asked to answer with what it has read, so a question that leads to many steps
  (What should I fix first?) no longer runs on for minutes.
- On the last step the tools stay defined but none may be called (tool_choice none). OpenAI and Claude both refuse a
  conversation whose earlier tool calls have no tools defined, which could stop the last step.
- Chronify is told that Do these first is enough for what to fix first, with problem details for the top one or two only
  (prompt version 6).

## 1.41.7 (2026-12-11): Choose a model from a list

- Connect AI lists the models your key can use (OpenAI: chat models, the recommended one first; Claude: the models Anthropic
  lists), asked again each time you save or test. Without a list the Model box stays as before.

## 1.41.6 (2026-12-11): See what Chronify is doing

- While Chronify answers, the chat says what it is doing (working out what to read, reading each part of the data, thinking
  about it, step by step) and how many seconds it has taken.
- The rest of the plugin keeps working in other tabs while an answer is on its way (the session is released while waiting).
- Chronify is told to call every tool it needs at once and answer as soon as it can (prompt version 5), so most answers
  take one or two steps.
- A site remembers which OpenAI models answer through the Responses API, so later questions go there straight away.

## 1.41.5 (2026-12-11): OpenAI Responses API

- Models that take function tools only through OpenAI's Responses API (gpt-6.2-sol and others) now answer through it, still
  thinking a little before each step. Nothing is stored at OpenAI (`store` false). Other models keep Chat Completions.

## 1.41.4 (2026-12-11): OpenAI models that take tools only without reasoning

- When OpenAI says a model takes function tools only with reasoning effort none (gpt-6.2-sol and others), Chronify asks
  again with none instead of showing the error.

## 1.41.3 (2026-12-11): Answers with OpenAI

- OpenAI reasoning models get room to think (8,000 completion tokens, low reasoning effort), so an answer is no longer cut off
  before it starts. Models that refuse reasoning settings are asked again without them.
- An answer that comes back empty, or an API error inside a reply, now shows the reason in the chat instead of nothing.
- The chat keeps working when the browser or web server stops waiting; a question without an answer yet says so when the chat
  opens again.

## 1.41.2 (2026-12-11): OpenAI without a model

- Connect AI with OpenAI and an empty Model box now takes the newest general GPT model your key can use, and shows it.
  Before, it said to add a key even though one was there. When OpenAI lists no model for the key, the message says to
  type one.
- Ask Chronify in the side menu sits level with the other items, and the Overview's title has an Ask Chronify button
  once AI is connected.

## 1.41.1 (2026-12-10): Ask Chronify release

- Ask Chronify (steps X0 to X7) as one release: the chat, Explain and fix, My plan, Your week with Chronify, saved
  answers, prepared reads and queries Chronify writes. README, Help and the Marketplace text describe it: optional,
  off until an administrator connects AI, and What was sent lists every request.
- Faster on large sites: a course's learners for Chronify work out only the rows of the page (1.8 s to 0.09 s for a
  course of 2,901 learners), and the course log read uses the log's own index (22 s to 0.28 s).
- Golden questions for Ask Chronify (`dev/ai/golden-questions.json`) and `dev/ai-golden.php`, which times the tools
  they need without AI or asks the connected AI and checks each answer.

## 1.41.0 (2026-12-10): Queries Chronify writes

- For people with the capability Allow AI queries (site administrators; no other role has it by default), Chronify can
  write one query of Moodle™'s own tables when neither the plugin's data nor a prepared read can answer.
- The plugin checks every query before you see it: one SELECT, learning record tables only (never passwords, sessions,
  keys or configuration), columns by name, no emails or other contact details, no comments, second statements, writes,
  waits or file reads, and about one course you may see. A query that fails the check is refused; the answer says so.
- A checked query waits on a card with the question, the query and what was checked. After Allow once it runs read only,
  at most 1,000 rows and 10 seconds, and people outside what you may see are left out. Every choice is logged in What
  was sent.

## 1.40.0 (2026-12-10): Prepared reads

- When the plugin's own data cannot answer, Chronify can ask to read Moodle™'s own records with one of five prepared
  reads: quiz attempts, the grade book, assignment submissions, a course's log in a date range, and a course's
  enrolment methods. The chat pauses on a card that says what would be read and about how many rows; nothing is read
  until you choose Allow once, and Not now lets Chronify go on without it.
- Each read is a fixed query: read only, within the course and people you may see, at most 1,000 rows. What you chose
  and how many rows were read are logged in What was sent.

## 1.39.2 (2026-12-10): Save an answer

- Beside a report of Chronify: Save as dashboard keeps it on your dashboards, where it is read again from the plugin's
  data each time it opens (no AI is asked again), and appears in the dashboard's briefing and Email me every Monday; PDF
  makes the one page briefing of it from today's data; Prepare a message opens the course's prepared reminder (overdue,
  stuck or at risk learners) when the report is about one course you may message.
- Add a task can give the task to someone else: site administrators and managers for whoever sees the whole site, the
  teachers of your courses otherwise.

## 1.39.1 (2026-12-10): Your week with Chronify

- While AI is connected, Chronify writes each site administrator a weekly briefing early on Monday (task Write the weekly
  AI briefings, 5:30): what changed last week and the one thing to do first, from what that administrator may see, with
  every figure checked. It is kept as a chat of its own, so the administrator can reply.
- The notification Your week with Chronify sends it at 7:00 and is on from the start. The site's AI limits apply.

## 1.39.0 (2026-12-10): My plan

- My plan in the menu, with the count of your open tasks: what to do, the course or person, where it came from, the
  owner, the due date and the status (To do, Doing, Done, Dropped), in the tabs Open, Done and My team. Add a task adds
  one by hand.
- Add to my plan on an answer of Chronify (beside its report), on a fix plan (Add the plan to my plan) and in the menu of
  every open problem. A task is due in a week and is not added twice while open.
- A task tied to problems closes by itself when none of them is open any more: after the nightly scan, Check again or
  Fix it for me. It stays on the Open tab for a week with what closed it, and shows on the course timeline.
- My team: everyone's tasks for site administrators, otherwise the tasks you added and those about your courses.
- Privacy: tasks (`aitask`) are exported with their owner, who added them and the person they are about, and deleted
  with their owner or that person; closed tasks are kept for 12 months.

## 1.38.1 (2026-12-10): Explain and fix

- Explain and fix on every open problem (in its menu) and on each line of Do these first; Explain all criticals next to
  Fix all criticals on the Completion and Security and Compliance dashboards. Each starts a chat with Chronify that
  shows where it started and opens a fix plan beside the chat: what is wrong, why it matters on your site, up to three
  figures, and the steps in the order to work in.
- The plan offers only the plugin's own fixes: Fix it for me (the dashboards' preview, confirm and undo, for the
  problems Chronify read as fixable and that are still open), Guided fix and Ask an expert. Sentences and figures not
  backed by the data are left out, as in every answer.
- Chronify's problem list can be narrowed to one check and gives each problem's course, whether it is required training,
  its learners and start date, with totals; one problem's details give the site score now and after fixing.

## 1.38.0 (2026-12-10): Ask Chronify

- Ask Chronify in the side menu, and as the first suggestion of the Ask box, for people with Ask Chronify once AI is
  connected: a chat that answers from your site's data only, within what the person asking may see. Each answer
  says what it read, shows a report snapshot with its figures and bars, and gives one recommended next step with
  buttons and the reports it came from.
- Every figure is checked: a sentence whose numbers are not in the data read is left out, and the answer says so.
- Open full report shows the whole report beside the chat, with the chat moved to the side.
- Chats are kept 30 days by default (setting), each person sees only their own, and they are exported and deleted
  with the person (tables `aiconv` and `aimsg`).
- When Ask finds nothing, it offers to ask Chronify instead, or tells administrators how to connect AI.

## 1.37.8 (2026-12-10): Connect AI

- Connect AI and What was sent, under Data processing for administrators with the new capability Connect AI and see
  what was sent. Choose Claude or OpenAI with your own key, or one of Moodle™'s AI providers, test the connection,
  choose whether people's names are sent (on by default; otherwise Person 1, Person 2), and set questions per person
  per day, tokens per month for the site and how long question text is kept. AI is off until you turn it on, and
  nothing is sent before that. Chronify's answers come in 1.38.0.
- The 27 read-only tools Chronify will answer from, each filtered to what the person asking may see.
- New capabilities Ask Chronify (on the site or in a course) and Allow AI queries, without archetypes.
- Privacy: the request log (`ailog`) is exported and deleted with the person; the AI provider is declared as an
  external location used only when AI is connected.

## 1.37.7 (2026-12-07): Time tracking off by default

- Time tracking is off until a site administrator turns it on (Time tracking settings). Sites that already turned
  it on or off keep their choice. While it is off, reports show estimates from clicks.

## 1.37.6 (2026-12-07): ChronifyAI, LLC

- The top menu link reads Chronify.Compliance instead of Compliance.
- Copyright is ChronifyAI, LLC (https://compliance.chronifyai.com) in every file. The invitations setting names
  ChronifyAI and Kanonik.
- README: no version line or Screens section, and Installation opens Chronify.Compliance in the top menu.

## 1.37.5 (2026-12-07): Course pages look like every other page

- The course report, Why not complete and SCORM analysis no longer open as pages of the course. Themes that show
  course pages differently (narrower, with a Back button) now show them like every other page of the plugin, with
  the full side menu. Who may open them is still checked for the course.

## 1.37.4 (2026-12-07): No Ask button in the Moodle™ top bar

- The plugin no longer adds an Ask button to the Moodle™ top bar. Ask stays as the search box at the top of every page
  of the plugin.

## 1.37.3 (2026-12-07): Every course name opens its report

- Course names in Time spent, Teacher activity and Attendance open the course report in the plugin, like every
  other report. They used to open the course.
- SCORM analysis keeps the side menu, with Completion, SCORM packages marked.

## 1.37.2 (2026-12-07): Course reports stay in the plugin

- On Completion, Courses, a course name now opens its course report in the plugin instead of the course itself.
- The course report and Why not complete keep the plugin's side menu, with Completion, Courses marked, also when
  opened from the course page (View completion health). Before, they opened without the side menu.

## 1.37.1 (2026-12-07): Reports menu

- Reports: clicking Reports opens its Overview, with Overview and Dashboards under Reports in the side menu (the
  Dashboards button in the header is gone). Find a learner or a course has the Learner and Course switch joined to the
  search box, with Recently opened on the same line. Search reports moves to the All reports line, before Sort by.

## 1.37.0 (2026-12-07): The Overview, organized

- The Overview now reads in the order you act: the health score, then Do these first next to Courses that need a look
  this week, then three rows of three panels: Learning (Completion, Reports, Renewal wave), Site (Security and
  Compliance, Upgrade readiness, Plugins) and This plugin (Notifications, Data processing, Health score). Every panel
  has the same shape, so the rows line up; a part with nothing to report keeps its place and says so.
- The heading reads Your Learning Environment at a glance. The scan in progress shows inside the Data processing
  panel, the 12 week chart inside the Health score panel. The large Ask box on the Overview is gone: the Ask box at
  the top of every page stays. The page stays full width, like every other page.
- Built from the OverviewGrid board (`dev/design-check.py`), with the Help page and its screenshots updated.


## 1.36.1 (2026-12-07): Fixes

- Upgrade readiness and the Overview named two or three plugins with a string that did not exist, which showed a
  debugging message on sites with debugging on. Ask words opened with a missing template. A new test checks that every
  string and template the screens name exists.

## 1.36.0 (2026-12-07): Suggest and act (Stage V, second half)

- V5: What works, a report of course patterns across the site (10 courses on each side, spoken of as associations;
  dataset `patterns`), with a hint in the course Summary's What to do next. Each person's usual hour (table
  `activehour`, weekly task Note usual hours); prepared messages can go at each person's usual time, with still to
  send and Cancel the rest on the timeline.
- V6: nudge sequences. Not started, Stuck and Due soon, off by default with a site switch and a switch per course,
  steps at each person's usual time through the notification sender (limits, daily cap, no weekends, Pause all). New
  table `seqin`, task Run nudge sequences every 15 minutes, the Sequences tab with its editor and Nudges for this course
  on the Training tab.
- V7: Reach out for teachers: up to five learners per course to reach out to this week with the reasons and the next
  step, Mark as contacted (new table `contact`) and Dismiss, capability `viewreachout`, the Monday notification Reach
  out this week and a link in the teacher block.
- V8: Content needs a look (teachers) and Content health this week (administrators); Content and nudges on the course
  timeline; Suggested for learners on the Training tab and the learner report: resets only, through the fixer with a
  preview, the fix history and undo (new `fixer::reset_activity`).
- V9: Your week, a Monday notification to learners with their courses in progress, off by default.
- V10: Help (Nudge sequences, Your week and alerts, Reach out, Suggested resets) with three screenshots, Ask questions
  (213 in the pool), Marketplace text and measurements.

## 1.35.0 (2026-12-06): Risk with reasons, forecasts and content (Stage V, first half)

- V1: risk score, version 2. Seven parts with points and thresholds in the settings (last access 30, pace 20, never
  started 15, missed deadlines 15, quiz trend 10, quiet 5, week one 5); Course progress keeps the top three reasons, a
  Finish by date at each learner's own pace and the next step. Why this label explains a label part by part, with
  Dismiss and a note (new table `dismiss`, in the fix history with undo).
- V2: risk with reasons, Finish by and the next step on the course report's Learners tab (with a Watch filter), the
  learner report, Course progress and User access (Why at risk, Finish by) and the teacher block (At risk).
- V3: the forecast against the same weeks of the last run (the previous term, or a year ago; `warnday` now keeps
  completions for 400 days), the same week of the previous term on early warning dashboards, and the renewal wave
  (next 90 days by month and course, split by Reset when due) on the Overview, Certifications and renewals and Renewal
  periods.
- V4: the course report's Content tab: dead ends, content that will cause trouble, questions most get wrong or that do
  not separate, content most skip and slow activities, worst first, each with the fix and Dismiss (new table
  `content`, nightly task Content findings per course). Skipped and Slow tags on the Activities tab, time per activity
  on the Time tab.
- V4r: Help section Risk, forecasts and content with four screenshots, Marketplace text, measurements.

## 1.34.0 (2026-12-06): Ask, dashboards, roles and the teacher block (Stage U)

- U1 to U3: Ask. A pool of 199 questions, each matched to what people type (with Ask words an administrator can add
  for their own site) and answered from the plugin's own data, with the report or page to open next. No AI, nothing sent.
- U4: Ask on every page: a search box at the top of every screen and in the Moodle™ header, the answer page, Nothing
  found with the nearest questions, and Ask words in the site administration.
- U5: views by role. Program managers see the categories they manage (capability `viewcategoryreport`), teachers the
  courses they teach and advisors the people in the cohorts set as advisor cohorts (capability `viewadvisees`), in every
  report, answer and dashboard. Site figures stay with administrators.
- U6: the question builder (who, what, when, by), the dashboard gallery with five ready made dashboards and dashboards
  of your own made from any answer (new table `dash`).
- U7: early warnings that explain themselves: what changed since last week, why (the course that stands out) and what
  to do next, a list for advisors sent through Moodle™ messaging, term dates per category (new table `term`), the
  withdrawals dataset read from the log (new table `withdraw`) and the nightly task Note early warnings (new table
  `warnday`, 120 days).
- U8: Email me every Monday for any dashboard (task Send dashboards, Monday 7:00, through the message provider
  Dashboards) and a one page briefing for a meeting, on the page or as a PDF.
- U9: This course this week for teachers: the companion block `block_chronifycompliance` (its own ZIP from
  `dev/build-block-zip.sh`), and two settings, off by default, that show the same panel on course pages and on the
  Dashboard for sites without the block.
- U10: Help section Ask and dashboards with new screenshots, Marketplace text and two new screenshots, measurements
  (`dev/measure-ask.php`).

## 1.33.0 (2026-12-06): Upgrades, plugins, recertification and site health (Stage T)

- T1: the plugins installed on the site, read from Moodle™'s own plugin manager and update check, the same data as
  Plugins overview. Nothing is downloaded by this plugin. Plugin advisories and replacements ship in
  `data/plugin-advisories.json` and `data/plugin-replacements.json`.
- T2: three security checks, `pluginvulnerable` (a known security problem in the installed release), `pluginabandoned`
  (no release for 3 years) and `pluginunsupported` (does not declare support for this Moodle™ version). Ask an expert
  goes to ChronifyAI Experts for every check; Kanonik Experts keep framework controls not met and Need another
  framework. Fix all criticals is one button per section dashboard.
- T3: Plugins, a new tab of Security and Compliance built from the Plugins board: every add-on plugin with its risk,
  filters, replacements and a CSV.
- T4 and T5: Upgrade readiness, a new tab built from the UpgradeReady board: choose a Moodle™ version and get the
  server changes, each plugin with what to do, the theme and the steps in order, as CSV or PDF; two Overview panels
  (OverviewUpgrade board).
- T6 and T7: recertification. Renewal periods gain Reset when due per course (off by default, 30 days before or on the
  day), confirmed the first time with who would be reset in the next 30 days. The nightly task Open courses again for
  renewal resets through the fixer, one transaction and fix log entry per learner, with undo while the person has not
  started again. Only completion is reset: grades, attempts and certificates stay. Past completions are kept in the new
  table `recert` and shown in the course report and learner report. Reset now on the course report's Training tab.
  Certificate lapses soon gains the Your training is open again variant.
- T8: seven site health checks, `opcache`, `diskspace`, `tempfiles`, `adhocbacklog`, `sessionstore`, `largecourses`
  and `backupage`, with demo site scenarios. 80 checks in all.
- T8b: `tempfiles` also tells when the folders grow week on week (Info); the nightly task Note the size of the temp,
  cache and trash folders adds them up and keeps 60 days of totals.
- T9: Help sections Upgrade readiness, Plugins and Renewal periods and resets with new screenshots.

## 1.32.2 (2026-12-05): Coverage on real sites

- Coverage lists at most three names, then how many more, in the note about site level managers, the compliance
  contact and each category; categories covered by site level managers show Covered at site level, not Nobody.
- Learners on required training says when no required training is set up, with a link to set it up.
- Counts read right for one (1 gets them on the web only, 1 of 1 category).

## 1.32.1 (2026-12-05): Final release

- Vulnerability list: MSA-26-0053 to MSA-26-0062 (fixed in 5.3.1, 5.2.5, 5.1.9 and 4.5.16).
- Marketplace text and twelve new screenshots (not in the ZIP).

## 1.32.0 (2026-12-04): Notifications (Stage S)

- S1: the notification engine. Each person is told once per problem, again only when it gets worse, within a limit
  per person and at most 5 a day from the plugin apart from critical alerts. Nothing is sent on Saturday or Sunday
  except critical alerts, nothing while Pause all is on, and a notification stops when its reason is gone. Messages
  go through Moodle™ notifications, one provider per notification, so each person chooses web, email or the app. New
  tables `nrule`, `nsent` and `nlog`, the scheduled task Send notifications (every 5 minutes) and the ad hoc task
  Send a scheduled notification.
- S2: Notifications in the menu, between Reports and Data processing, built from the NotifList and NotifEdit boards:
  every notification by receiver with on and off, and an edit panel with when, time, limit, courses, weekends, the
  text with placeholders, a preview as a real person and Send me a test. New capability `managenotifications`;
  notifications that reach learners also need site configuration to turn on.
- S3: eight notifications to administrators: critical security problem and cron, backups or tasks failing (both on
  by default, weekends too), the weekly course digest, health score dropped, framework control now Not met,
  framework mapping updated, data refresh failed and the monthly summary.
- S4: seven notifications to teachers: grading backlog, unanswered forum questions, learners stuck, course starts
  soon and is not ready, a quiz question most get wrong, SCORM not recording progress and broken links.
- S5: nine notifications to learners: required training due soon, overdue, certificate lapses soon, stopped at an
  activity, away from a course, new required training, course starts soon, welcome back and completion confirmed.
- S6: four notifications to managers (the Manager role by category or for the site) and three to the compliance
  contact: data requests waiting, a framework control changed and the quarterly review.
- S7: Sent log (counts and dates only, 12 months, CSV export) and Coverage (who can be reached, managers by
  category, the compliance contact), built from the NotifSentLog and NotifCoverage boards.
- S8: the Notifications dashboard (Pause all, needs a look, Did it help?, coming up with Skip this once, worth
  turning on, per receiver and per week) and a Notifications panel on the Overview, built from the NotifDashboard
  and NotifOverview boards. The menu shows how many things need a look.
- S9: load test (10,000 people in 80 seconds), Help section with screenshots.

## 1.31.0 (2026-12-04): The course report (Stage R)

- R1: data for the course report. New dataset `coursechanges` (course settings, sections and activities created,
  changed or deleted, and who did it, from the standard log). The quizzes dataset now works out how well each question
  tells strong from weak learners (point biserial correlation, judged from 20 answers). The weekly score task also
  stores each checked course's health score for its trend. Expected time per activity comes from the median measured
  time (`cmtime`). New tables `cchange` and `cscore`.
- R2: the course report opens on its Summary tab, built from the CRSummary board: a headline (how complete, how
  many overdue, where learners are stuck), status, learners, teachers and the last change, chips for category, format,
  dates and renewal, six numbers, What to do next (critical problems, stuck learners, overdue required training, the
  grading backlog and a question most get wrong, most urgent first), the forecast to the due date and a comparison with
  the category and site. Teachers are left out of learner counts. The Health tab still opens the problems from the
  checks until R6.
- R3: Learners and Activities tabs, built from the CRLearners and CRActivities boards. Learners by status (Overdue,
  including a lapsed renewal; Stuck, 3 or more learners stopped at the same activity for 7 days; At risk; Not started;
  In progress; Completed) with progress, where each stopped, time with its pace, last access and due date, 50 a page.
  Activities: where learners stop (biggest drop and stuck activity marked) and each activity's reach, median time,
  expected time (the usual time for its type on the site) and flags (Stuck, Review, to grade, Rarely opened). The
  Summary's stuck and overdue steps open the Learners tab.
- R4: Assessment and Engagement tabs, built from the CRAssessment and CREngagement boards. Assessment: median grade
  next to the category, quiz attempts, work waiting for a grade, late submissions, course grades in bands against the
  pass mark, assignments, and question analysis (share correct, whether the question tells strong from weak learners,
  and what it suggests: check the answer key, too easy, hard but fair). Engagement: active learners in 7 days and per
  week for 13 weeks with the trend, forum posts and questions waiting 3 days for an answer, H5P attempts, feedback
  ratings (counts only) and badges. Measured on the large site: every tab renders in 0.06 to 0.2 s (warm).
- R5: Time, Training and Teachers tabs, built from the CRTime, CRTraining and CRTeachers boards. Time (only while
  time tracking is on): total, median next to the usual time, fastest and slowest 10%, time per week and time to
  complete in bands. Training: who must take the course (the Required training rule), overdue, due in 30 days,
  certificates that lapse in 60 days, the renewal period and renewals month by month. Teachers: graded in 30 days,
  waiting, median days to grade, forum replies, last edit, time and last access for each teacher, and recent changes
  to the course from the logs. The Summary's grading step opens the Teachers tab.
- R6: Health, Timeline and Ready to launch, built from the CRHealth, CRTimeline and CRReadiness boards. Health: the
  weekly health trend (with the change to the course behind the biggest drop), the latest scan and every open problem
  with what to do, plus broken links; the full problems view with fixes, ignored and fixed stays one link away.
  Timeline: completions and enrolments by day, due dates and learners who became overdue, teacher changes, new forum
  questions and changes in health, for 7, 30, 90 days or a year, with filters. Ready to launch replaces the Summary for
  a course that starts within 30 days: each readiness item marked Not ready, Check or Ready, with where to fix it, and
  a headline with the days to the start. Two new checks in the Completion pack: `readyenrolment` (self enrolment
  closes before the start or opens after it, Info) and `readyduedates` (an assignment or quiz due outside the course
  dates, Warning), each with a demo scenario. 70 checks.
- R7: prepared messages, built from the CRMessage board. From the Learners tab (overdue, stuck or at risk), the
  Teachers tab (one teacher or every teacher with work waiting) and the Summary's steps, a panel shows who gets it and a
  prepared text to edit; Send delivers it through Moodle™ messaging from your account (a notification for people who
  do not accept messages from you), lists over 50 in a background task. An optional copy goes to each learner's manager
  (new setting: Manager profile field). Only the kind, counts and date are stored (new table `msglog`), shown on the
  course timeline; event `course_message_sent`. New capability `sendcoursemessage` (no archetypes).
- R8: Courses that need a look this week, from the CoursesThisWeek board. A nightly task (`rank_courses`, 5:00) ranks
  the courses by urgency (not ready and starting within 14 days, stuck learners, required training due within 7 days
  and less than half done, 5 or more submissions waiting over a week, health down 10 points in 4 weeks), each course
  once with its most urgent reason, into the new table `cweek` (no user data). The first five show on the Completion
  dashboard and the Overview, each opening the course report at the right tab; See all lists up to 50. Large site:
  106 courses ranked in under 1.3 s.
- R10: export and ways in. Export on the course report: a PDF for an audit file with the tabs you tick and a signature
  block, or a CSV of the learners, the activities or the quiz questions, with a preview of the first page; each export
  is logged (event `course_report_exported`). Find a learner becomes Find a learner or a course on the Reports page
  (Learner and Course switch, suggestions as you type); `course.php` without a course is Find a course, and the course
  search in the tab bar uses it. Course names in the reports open the course report. The course's More menu link is
  now called Course report.
- R11: measured on the large site; Help section Course report with two screenshots (Summary and a prepared message);
  All problems of a course in the Completion section of Help; release 1.31.0.

## 1.30.0 (2026-12-04): Frameworks you can trust (Stage Q)

- Q1: the Overview headline is Your Learning Environment at a glance. Mappings are described as prepared by Kanonik
  from the official text and reviewed for the site by the organization. The README is rewritten from the code and a
  test keeps its numbers in step.
- Q2: new check `personaldata` (Personal data shown to everyone): the roles everyone gets can see other people's
  grades or details across the site. FERPA 99.12 now uses it, and it counts toward FERPA 99.31(a)(1), GDPR Art. 5(1)(f)
  and 32, and NIST CSF 2.0 PR.AA-05. Info findings that are a real gap (automated backups off, updates not checked,
  no privacy officer role) count as Not met in frameworks while staying Info in the health score. PR.DS-11 reworded.
  Framework files: FERPA and GDPR revision 2, NIST CSF 2.0 revision 3.
- Q3: the nightly full scan (Scan all courses, 3:00) is on by default, as Help says. An upgrade turns it on unless the
  administrator changed or turned off the task themselves.
- Q4: ignoring a problem that counts things (tokens that never expire, administrator tokens, known security issues,
  courses open to guests, failing tasks) covers what was there when it was ignored. A new token, issue, course or
  failing task shows it again; removing one does not. Ignores made before this keep covering what is there now.
- Q5: the administrator MFA and password checks see sign in through a provider (OAuth 2, SAML2, Shibboleth, CAS,
  OpenID Connect, LTI, MNet) and the MFA plugin's Authentication type factor. Those administrators are not counted;
  when all sign in that way the checks give Info, and frameworks show the check as handled by your sign in provider
  (no evidence either way) instead of a false Critical.
- Q6: each framework page opens with About this framework: what it is, Read the official text, who prepared the
  mapping (Kanonik, revision and month) and the review for your site. Mark as reviewed records who checked the
  mapping, with an optional role and note, and logs it; the page shows Reviewed for your site, or Updated since your
  review with the controls a later revision changed. The evidence export carries both lines. Each control shows
  How we check it. Framework files: `prepared`, `changes`, `clauseprefix` and a `clause` link per control replace
  `review`. New table `fwreview`.
- Q7: links between the frameworks and the plugin. Each control links to its clause in the official text (Read
  §99.12), Setup step 2 links each framework's official text, and every finding shows Counts toward with the controls
  of your chosen frameworks it moves, each opening that control on the Frameworks page. The same list is in Help
  (Every check, A to Z) and in the Ask an expert email.
- Q8: Coming soon is replaced by Need another framework?, on Setup, at the bottom of the Frameworks page and as a
  link on the Overview frameworks panel. Contact Kanonik opens a drawer: frameworks to ask about (ISO/IEC 27001,
  SOC 2, HIPAA, WCAG 2.2, Other), contact details, when you need it, and the email exactly as it will be sent to
  Kanonik Experts, with Open in my email and Copy text. The plugin sends nothing; the card then shows Asked Kanonik
  on the date.
- Q9: Help screenshot of the Frameworks page with About this framework and the review; release 1.30.0.

## 1.29.0 (2026-12-04): Learner report, measured and documented (step P9)

- Measured on the large site: every tab of the learner report opens in 0.12 to 0.35 s, the PDF is made in under
  0.3 s.
- Help: a Learner report section with screenshots of the Summary tab and the export.

## 1.28.0 (2026-12-04): Learner report, ways in (step P8)

- Find a learner on the Reports page: suggestions as you type, by name, email or ID number, each with Overdue, Up to
  date or Teacher.
- Every person's name in Course progress, User access, Overdue training, Certifications, Attendance, Assignments,
  Needs grading and Teacher activity opens their learner report.
- The one course diagnostic links to the full learner report.

## 1.27.0 (2026-12-04): Learner report, Export (step P7)

- Export, as the board LRExport: a PDF for an audit file with the tabs you tick and a signature block (prepared by,
  date, a line for the manager), a CSV of their courses and a CSV of their timeline. A preview of the PDF's first
  page. Made on the site; each export is logged.

## 1.26.0 (2026-12-04): Learner report, Timeline (step P6)

- Timeline tab, as the board LRTimeline: enrolments and completions, required courses that became overdue and
  certificates that lapsed, quiz attempts and submissions, badges, and grading done as a teacher, newest first. A
  period (7 days to 1 year), filters and Show earlier. Built from the plugin's own data, not the log.

## 1.25.0 (2026-12-04): Learner report, Assessment and Engagement (step P5)

- Assessment tab, as the board LRAssessment: average grade against the course average, quiz attempts, assignments
  and what waits for a grade; course grades; quizzes with attempts of those allowed, best score and pass mark;
  assignments missing, late, submitted or graded.
- Engagement tab, as the board LREngagement: forum posts in 90 days with the replies they got, badges, competencies
  in their learning plans, and messages sent (counts only).
- Index (pass, discussionid) on forum posts.

## 1.24.0 (2026-12-04): Learner report, Time (step P4)

- Time tab, as the board LRTime: time on site, learning and teaching time and active days in 30 days; a calendar of
  active days over 13 weeks; time per course over 90 days (teaching black, learning green, slow amber); active time
  per week; when they are active by hour; visits. Shown only while time tracking is on.
- The cards of designed reports are a partial template (`design_card`) shared with the learner report, with two new
  charts: a calendar of days and numbers in a card.

## 1.23.0 (2026-12-04): Learner report, Training (step P3)

- Training tab, as the board LRTraining: required courses, up to date, due in 30 days and overdue; the required
  courses with why they are required, status, due, completed, renewal period and certificate; certificates with
  their state; and Coming up: overdue and lapsed first, then due dates and renewals.

## 1.22.0 (2026-12-04): Learner report, Summary (step P2)

- New page person.php: the learner report of one person. Header with email, Active or Suspended, last access,
  account created, profile fields and data age; Copy summary for a manager and Export; tabs with the overdue count;
  a Learner search.
- Summary tab, exactly as the board LRSummary: where they stand and what would help with an Explain button; the
  numbers; Learning and Teaching tables with role tags and coloured statuses, time with pace, paged after 25 rows and
  Hide completed; problems from checks in their courses.
- `dev/learner-preview.php` draws a learner report board's fixture for `dev/design-check.py` (LRSummary 3.65%).

## 1.21.0 (2026-12-04): Learner report data (step P1)

- `learner\person`: one person across every course, from the plugin's own tables: profile fields, the courses they
  learn in with status (completed, overdue, at risk, not started, in progress), the courses they teach (needs grading,
  up to date), problems from checks in their courses, the numbers, the headline, where they stand and what would help.
- Indexes on (pass, userid) for submissions, grades, quiz attempts, badges, competencies, forum posts, messages,
  certificates and H5P attempts, so one person's rows come back fast.
- Events: learner report viewed and exported.

## 1.20.0 (2026-12-04): Time on the learner diagnostic (step N7)

- The learner diagnostic shows time, as on the approved board: time in the course with its pace tag and the usual
  time, active days, the median visit, time on the site; the time in each activity condition; time per activity with
  the usual time; and the learner's courses, each opening the diagnostic for that course. Hidden when time tracking
  is off.
- The board's Visits column per activity shows Active days: visits are counted for the site, not per activity.
- A learner with nothing left to do no longer sees a placeholder in the verdict.

## 1.19.0 (2026-12-03): Time tracking at scale, Help (step N6)

- The minute task adds up beats in batches: one read of daily rows and latest sessions per 1,000 people and one update
  per 500 rows. 10,000 active people take 0.6 s a minute instead of 8 s; 50,000 take 8 s.
- `dev/measure-timetrack.php`: load test of the beat endpoint and the minute task.
- Help: time in Course progress, the pace tags and Pace filter, measured Time spent, the time columns of the other
  reports, and Active time, Usual time and Pace in the glossary. New Course progress screenshot.

## 1.18.0 (2026-12-03): Completed too fast (step N5)

- New check in the Completion pack, Completed in a fraction of the usual time (`completedfast`, Warning): in the last
  90 days at least 3 learners completed the course in under a quarter of the usual active time, once 10 have
  completed. The finding links to Course progress filtered to Fast. Demo scenario, PHPUnit test, docs entry.
- A finding can name its own link label (`urlstr` in its details).

## 1.17.0 (2026-12-03): Time columns for activities and the site (step N4)

- New dataset cmtime: the median measured time per activity. New dataset sitetime: measured time on the site per day
  and the median visit.
- Assignments: Median time in assignment. H5P content: Median time. SCORM overview: Median time. Forums: Hours in
  forum. Teacher activity: Hours in course. Needs grading: Hours grading, last 7 days. Active users: Active hours.
  Logins: Median visit. The designed boards carry the new columns.

## 1.16.0 (2026-12-03): Time columns for people and courses (step N3)

- New dataset usertime: each person's time in each course, their time on the site in the last 30 days, and per course
  the usual time of those who completed and of those who stopped.
- Course progress: Time in course with a pace tag (Fast, On time, Slow against the usual time, once 10 have
  completed) and a Pace filter.
- User access: Time on site, last 30 days. Overdue training and Certifications: Time in course. Course activity:
  Total hours. Completion rates: Median time to complete. Time to complete: Median active time. Drop off points: Time
  before stopping. The designed boards of the last four carry the new columns.

## 1.15.0 (2026-12-03): Time spent is measured (step N2)

- Time spent reads measured time from the day measuring began, and the estimate from clicks before that, laid out
  exactly as the updated board: a measured description, "Measured since" under the chart, and est. on courses whose
  time is mostly estimated.
- `timetrack::days_sql()` gives every report the same mix of estimate and measured time per person, course and day.

## 1.14.0 (2026-12-03): Time tracking (step N1)

- Measured active time on every page: a small script counts the seconds a page is in front of someone who is using
  it, and pauses after 60 seconds without a click, key press, scroll or playing video. Beats go to the plugin's
  `beat.php` on the same site with a signed page token (no login session, so idle tabs never keep one alive).
- A task every minute adds the beats up into daily totals per person, course, activity and kind of page, and into
  sessions. A person gets at most 60 seconds a minute, so two open tabs are not counted twice.
- Settings, Time tracking: Measure time spent (on), Measure administrators (off), Keep measured time (2 years).
- A first visit message for each site administrator, with a line to add to the site policy.
- Only seconds are kept: no page addresses, text or links. Privacy API with export, cleanup and retention.

## 1.13.1 (2026-12-03): Stage M measured and documented (step M5)

- Help: a screenshot of the Required training page with what each part does.
- `dev/seed-large-stagem.php` adds AI actions, Accessibility results and required courses to the large test site.
  Measured there: every Stage M dataset loads in under 2 minutes without pauses, and the reports open in 0.10 to
  0.65 s.

## 1.13.0 (2026-12-03): AI usage and Accessibility (step M4)

- AI usage, laid out exactly as its design board: AI actions per day, people, tokens and failed actions, by provider,
  action and course, with the most common errors. Prompts and answers are never read. Shown on Moodle™ 4.5 and later.
- Accessibility, laid out exactly as its design board: the Accessibility toolkit's errors by kind and by course, and
  the activity types that fail most. Shown when the toolkit is installed, with a hint to turn it on when it is off.
- New datasets: aiusage (one row per AI action) and accessibility (results per course and activity type, no user ids).

## 1.12.0 (2026-12-03): Course readiness and Grade distribution (step M3)

- Course readiness, laid out exactly as its design board: courses starting in the next 30 days and running courses
  with learners, checked against eight items (a teacher, learners, visible, an end date, at least 3 activities, no
  empty sections, completion on, no broken links).
- Seven new checks in the Completion pack for courses starting in the next 30 days, each with a demo course:
  `readyteacher`, `readylearners`, `readyvisible`, `readyenddate`, `readyactivities`, `readysections` and
  `readycompletion`. They count in the health score. Broken links stay with the link check.
- Grade distribution, laid out exactly as its design board: final course grades as letters from each course's grade
  letters, the pass rate, and the D, F and withdrawn rate by course and category.
- New datasets: readiness (courses and their open items, no user ids) and gradebands (one row per final grade or
  withdrawal, no user ids). Attendance keeps one row per learner and course for a faster table.

## 1.11.0 (2026-12-03): Overdue training and Attendance (step M2)

- Required training page, next to Renewal periods: for each course, a number of days after enrolment or a fixed due
  date, and if you like a cohort whose members must take it even before they are enrolled.
- Overdue training, laid out exactly as its design board: required enrolments, done on time, people overdue and due
  in the next 14 days, overdue by profile field and by course. A lapsed renewal from Certifications counts as overdue.
- Attendance, laid out exactly as its design board, shown when the Attendance activity (mod_attendance) is installed:
  sessions held, attendance rate by week and course, learners below the threshold (setting Attendance threshold,
  80% by default) and past sessions not taken. Excused marks are left out of the rate. Remarks are never copied.
- Reports can now depend on another plugin: a report shows only when what it reads is installed.
- New datasets: overdue (each person's required courses and lapsed renewals) and attendance (past sessions, and how
  each learner was marked).

## 1.10.0 (2026-12-03): Needs grading, Teacher activity and Time spent (step M1)

- Three reports laid out exactly as their design boards:
  - Needs grading: each teacher's list of work to grade across assignments, quiz answers graded by hand and graded
    forums, with what waits more than 7 days.
  - Teacher activity: active teachers, courses without a teacher, courses with no teacher activity in 14 days, and
    the time to the first reply in forums.
  - Time spent: an estimate from clicks grouped into sessions (setting Session gap, 30 minutes by default), with
    hours per day, medians per course and for those who completed.
- New datasets: grading (counts per activity, teachers per course), sessions (seconds and sessions per person,
  course and day, never single clicks) and timespent (figures per course and period, no user ids).

## Stage M boards (step M0)

- Nine design boards for the Stage M reports in `dev/design/boards`, with their sample values in `dev/design/fixtures`:
  Needs grading, Overdue training, Teacher activity, Time spent, Attendance, Course readiness, Grade distribution,
  AI usage and Accessibility.
- The catalog tag Compliance, for Overdue training.

## 1.9.1 (2026-12-03): a true Overview (step L2)

- The Overview shows the whole site, laid out as its design board: the overall health score, one panel per section
  (Completion, Security and Compliance, Reports, Data processing) with its main figures and a link to it, the top 3
  problems across the site with the section each belongs to, and the score over 12 weeks.
- The pack tiles, Fix all criticals buttons, Frameworks card and invitation moved to the section dashboards.
- What costs the most points is gone: Do these first on each dashboard lists the same problems.
- Help: the Overview, the Completion dashboard and the Security and Compliance dashboard, with new screenshots; the
  Courses, Security checks and Frameworks screenshots show the tabs.

## 1.9.0 (2026-12-03): section dashboards (step L1)

- Completion, and Security and Compliance, each open on their own dashboard, laid out as the design boards:
  - Completion: a completion score (Completion and Content packs), Fix the completion criticals, the two pack tiles and
    healthy courses, Do these first for completion, Where learners stall, SCORM packages and the ChronifyAI invitation.
  - Security and Compliance: a security and site score (Security and Site and performance packs), Fix the security
    criticals, the two pack tiles and the controls met, Do these first for security and site, Frameworks, the score
    over 12 weeks and the Kanonik invitation.
- Tabs under each section's header lead to its pages: Courses and SCORM packages, Security checks and Frameworks. The
  side menu shows the same pages under the open section.
- The side menu counts critical problems by section: Site and performance now counts under Security and Compliance.
- Links to a filtered course list or a group of security checks keep working and open the right tab.

## 1.8.1 (2026-12-03): Stage K finished (step K4)

- Fix: the Quizzes refresh stopped on sites with more than one batch of attempts (question counts are written per
  batch and added up at the end; the index on them may not be unique).
- Messages keeps each course's figures per period and kind, worked out once per refresh: the table no longer adds up
  messages while the page opens.
- The headline, numbers and cards of a designed report share one set of figures per page.
- Renewal periods: a search shows only the courses that match.
- Help: the shared layout of the new reports and the Renewal periods page, with screenshots.
- Measured on the large test site (`dev/seed-large-stagek.php`): every new report opens in under 1 second.

## 1.8.0 (2026-12-03): engagement reports (step K3)

- Four new reports, each laid out exactly as its design board, tagged Engagement in the catalog:
  - Forums: posts, discussions started, posts with no reply after 3 days (announcements left out), median time to the
    first reply, posts per day.
  - H5P content: H5P activities, people who opened one, share finished by content type, average score, learners per
    week.
  - Feedback and surveys: responses, response rate against course completions, average rating out of 5 and rated
    poor, with rated questions of the same wording added up across activities. Who answered is never stored.
  - Messages: messages sent, people messaging, share to a teacher, unread after 7 days, per day and by who writes to
    whom. Counts only: the text of a message is never read. The last 365 days are kept.
- Four new datasets (forums, h5p, feedback, messages) and ten tables, with Privacy API entries, retention rules and
  cleanup. Report ids may now contain digits.
- `dev/seed-engagement.php` adds data for these reports to a test site.

## 1.7.0 (2026-12-03): learner reports (step K2)

- Five new reports, each laid out exactly as its design board:
  - Drop off points: for one course, learners who reached each activity in course order, where most stop, and who
    stopped part way (away 7, 14 or 30 days). Views come from a new incremental read of the standard log.
  - Time to complete: days from enrolment to completion, median and middle half per course against the time each
    course expects (start to end date).
  - Certifications and renewals: valid, expiring in 30 and 90 days, and lapsed, by month and by person. Set how many
    months a course completion stays valid on the new Renewal periods page; certificates with an expiry from
    tool_certificate count too.
  - Badges: earned in the period, people with a badge, badges available and never earned, most earned and each week.
  - Competencies: proficient, in progress and not started by framework and competency, from learning plans.
- Six new datasets (moduleviews, dropoff, completiontime, certifications, badges, competencies) and eleven tables, with
  Privacy API entries, retention rules and cleanup.
- Fix: the dropdowns of designed reports without a period (Question bank) now show.
- `dev/seed-learner-reports.php` adds data for these reports to a test site.

## 1.6.0 (2026-12-02): assessment reports (step K1)

- Four new reports, each laid out exactly as its design board, tagged Assessment in the catalog:
  - Assignments: what is waiting to be graded and for how long, median time to grade by teacher, and submissions
    that came in late. Filter by course or category and teacher.
  - Grades: average final grade, pass rate, the spread of final grades with the pass mark, and courses grading much
    higher (over 92%) or much lower (under 55%).
  - Quizzes: attempts, average score, passed at the first attempt, attempts per learner, the questions most people get
    wrong (at least 20 attempts) and attempts needed to pass. Filter by course or category and quiz.
  - Question bank: questions by type, questions no quiz uses (directly or through a random question), categories and
    hidden questions. Filter by course or category and question type.
- Four new nightly snapshot datasets (assignments, grades, quizzes, questionbank) read by refresh tasks in batches;
  the pages read only the plugin's own tables. Nine new tables, with Privacy API entries, retention rules and cleanup.
- `dev/seed-assessment.php` adds assessment data to a test site.

## 1.5.1 (2026-12-02): designed report pages (step K0)

- A report page that follows its design board exactly: breadcrumb and headline sentence, period and dropdown filters,
  four numbers, cards with the boards' charts (bars, columns with a marker, line, stacks, ranges and steps) and a
  sortable table with pages. The 13 new reports of Stage K use it; the existing reports are unchanged.
- Report specific filters (x[name] in the address), kept in templates.
- `dev/design-check.py` compares each report, drawn with its board's sample values, with the board in
  `dev/design/boards`.

## 1.5.0 (2026-12-02): reports catalog

- Reports opens on a catalog of tiles: Recently opened, pinned reports as large tiles (main numbers, a small chart and
  saved templates), then every other report with its question, tag and main number.
- Sort by Needs a look (reports whose watched number moved 10% or more the worrying way since a week before come
  first, with the reason on the tile), Most used or A to Z. Search finds a report by name, question or tag.
- Pins, recently opened reports, use counts and the sort are kept per administrator in one user preference, exported
  by the privacy provider. Course progress and User access are pinned at first.
- The tiles read a summary saved by a new daily task (05:00) and whenever a dataset finishes loading; the catalog never
  runs a report.
- Each report has a Reports breadcrumb back to the catalog and a star to pin it; the Report menu lists pinned reports
  first.
- Help: the Reports section describes the catalog, with a new screenshot.

## 1.4.0 (2026-12-01): two expert teams

- Ask an expert writes to the team for the problem: ChronifyAI Experts <hello@chronifyai.com> for completion, SCORM
  and content, Kanonik Experts <hello@kanonik.ai> for security checks, site checks and framework gaps. The check's
  pack decides the team, on every page. Both reply within 24 hours; the plugin still sends nothing.
- The Overview's Fix all criticals is now one button per team, Fix completion criticals and Fix security criticals,
  each shown only when its team has critical problems and each opening an email with only that team's problems.
- Frameworks: controls that are not met or partly met have Ask an expert. The email to Kanonik Experts names the
  framework, the control and the open problems behind it.
- The problem badge names the team that was asked (for example Kanonik Experts asked 1 Dec). The request log keeps the
  team (new column, filled in for earlier requests on upgrade) and the privacy export shows it.
- Help: Fix it for me explains the two teams, and Every check, A to Z shows which team each check writes to.

## 1.1.1 (2026-11-30): report fixes

- Course progress and User access: moving to the next page of the table no longer stops with a coding error (profile
  field names are now formatted without the page context, which the table's paging request does not have).
- Profile fields sit on the same line as Search and Courses or Categories when there is room; Search gives way
  first, and on narrow screens the profile fields move as one block to the next line.
- Under every report table the download choice, its label and the page numbers line up on one line.
- Report tables no longer offer Show all: a page of up to 5,000 rows is slow on large sites, and the export gives
  every row.

## 1.1.0 (2026-11-30): Course progress and User access reports

- H1: two new datasets, refreshed nightly with the others: Course progress (one row per active enrolment, with
  progress, last access and a risk score) and People and profile fields (one row per account, plus every standard
  and custom profile field value for filtering). Privacy API export and delete; removed with deleted users and courses.
- H2: a Risk score settings page (Site administration > Plugins > Local plugins > Chronify.Compliance > Risk score):
  points and thresholds of the four parts, the Medium and High bands, and the days without access that make someone
  at risk in User access. Defaults: 40 points full at 30 days, 30 points full at 50% behind, 20, 10 after 14 days;
  Medium from 40, High from 70; at risk after 30 days.
- H3: the filter bar of the reports about people (search, show by course or category, profile fields, status, Run
  report) and filter templates: Save as template asks for a name and lists the filters saved; templates are private
  to each administrator, shown as chips, applied with a click and deleted after a confirmation.
- H4: the Course progress report in the Report menu: one row per enrolment with name and email, a column for each
  profile field filtered by, course, progress, risk score with its band, enrolment and completion dates; completed
  rows tinted green and high risk rows red; Completed, In progress, Not started and High risk above the table; Excel,
  PDF and CSV exports with the same filters.
- H5: the User access report: one row per account with name and email, profile field columns, courses, account
  created, last access (Never logged in), days since access and an At risk or Not at risk label; at risk rows tinted
  red; filtered by status as well; At risk, Never logged in and Active in the last 30 days above the table.
- H6: on the large test site both reports open in 0.24 to 0.52 seconds with filters, templates and sorting.

## 1.0.5 (2026-11-29): review fixes

- The logo reads Chronify.Compliance in every color setting: the dot is a period in the accent color, with no box.
- The side menu is 10% wider.
- The SCORM and content pack is now called Content.
- Header buttons line up with the top of the title on every screen.
- Reports: the line above the title reads Reports only.
- Frameworks: controls outside Moodle are no longer listed on the page, on Overview or in the PDF and CSV export;
  totals count Moodle controls only. The Kanonik note is now a panel under the summary.
- The Kanonik, Ask.ChronifyAI and expert review notes share one panel: heading, one line, a button and Hide for 30 days.
  The Reports link now reads Try Ask.ChronifyAI.
- Completion no longer shows the Tricky SCORM or completion setup note.
- Overview: the right column is wider, so Frameworks and the trend have room.

## 1.0.4 (2026-11-29): plugin colors

- New setting Plugin colors: Chronify colors (default), Match my theme, or Custom color. Only the accent changes; red,
  amber and green keep their meaning. Colors close to red or orange become ink, and every color is adjusted for
  readable text.

## 1.0.3 (2026-11-29): Reports match the design

- Active users leads with the last full day ("1,284 people used the site on Friday, 27 November"), shows each figure's
  change on the period before, and draws daily active users as a line with a soft fill, with Show chart data.
- Recent completions links to the Completion rates report. The category filter sits beside its label.
- The side menu shows when the data was last processed, the next refresh and a Refresh now link.

## 1.0.2 (2026-11-29): report picker

- Reports: choose a report from the Report menu next to Export, instead of the list on the left, so the report uses
  the full width.
- The period is a row of buttons (7 days, 30 days, 90 days, 1 year) that apply at once.

## 1.0.1 (2026-11-29): own space and visual style

- The plugin is its own space: Compliance in Moodle's top menu for site administrators, no Site administration tabs
  on its pages (still listed under Site administration > Reports).
- Its own visual style on all screens, the same on any theme, with bundled Geist fonts (no outside requests).
- Overview: the score as a ruler from 0 to 100 with where healthy starts and where the site lands once the criticals
  are fixed, pack meters, a queue of fixes ordered by points gained, frameworks and trend.
- Reports: Active users shows recent completions and the completion and engagement distributions under a full width
  chart; its day table stays available through Export.
- Completion no longer shows the Site health box. Data and refresh is now Data processing.

## 1.0.0 (2026-11-29): first release of Chronify.Compliance

First stable release, for Moodle 4.5 to 5.3. What it adds over Completion Doctor 0.2.3:

- Four packs, 59 checks: Completion (17), SCORM and content (12), Site and performance (10), Security (20),
  including Moodle's own security checks as findings and a shipped list of Moodle security announcements.
- A health score per pack and overall, with a weekly trend.
- Guided fixes for security settings, always previewed and confirmed; one click and bulk fixes with undo.
- Frameworks: NIST CSF 2.0, GDPR and FERPA mapped to the checks, with a PDF and CSV evidence export.
- Ten reports and the Data and refresh page, built on six background datasets.
- Setup wizard, dashboard and workspaces for Completion, Security, Frameworks and Reports.
- Site administrators only: the capabilities are given to no role by default.
- Nothing is sent outside the site.

The steps that built it, in order:

## 0.3.0 (unreleased): Chronify.Compliance, step A1

- Renamed from Completion Doctor (`local_completiondoctor`) to Chronify.Compliance (`local_chronifycompliance`).
  This is a fresh install: tables, capabilities, settings and language strings use the new name, and the
  old upgrade steps are removed.
- Course completion checks moved from the `check\course` namespace to `check\completion`.
- Step A2: every check belongs to a pack (Completion, SCORM and content, Site and performance, Security).
  The registry filters and groups checks by pack, and the checks settings page lists them under a heading per pack.
  Checks added through the `register_checks` hook can choose a pack; without one they go to Site (site scope)
  or Completion.
- Step A3: data layer core. New table `local_chronifycompliance_refresh` holds each dataset's read position
  (high water mark) and last refresh outcome. Datasets (`data\dataset`, discovered in `data\datasets`) read
  source rows after the high water mark in batches; the refresher saves each batch and the new mark in one
  transaction, so an interrupted refresh resumes without duplicates. A scheduled task refreshes due datasets
  inside the refresh window (default 1 to 5) within a time budget; an ad hoc task serves Refresh now. Both
  respect Pause all scans. New settings: refresh window, rows per batch, seconds between batches, minutes per run.
- Step A4: first dataset, Activity. One pass over the standard log fills events per user, course and day
  (`local_chronifycompliance_actday`), site totals per day with active users, logins, failed logins and completions
  (`local_chronifycompliance_siteday`), and the latest completion per user and course (`local_chronifycompliance_compl`).
  The first load reads the last 90 days (setting); daily data is kept 730 days (setting). Privacy API covers the new
  tables; deleting a course removes its rows. Measured on 100,000 users and 7.5 million log rows in 90 days: first
  load 39 seconds of work, 13 minutes with the default pause between batches.
- Step A5: SCORM evidence (what learners' latest attempts reported) is stored in `local_chronifycompliance_scormev`
  instead of a one-day cache. Checks and background tasks collect it when it is more than a day old; the SCORM panel
  and the analysis web service only read what is stored and show when it was collected, or that it is not collected
  yet. Page views no longer read the SCORM tracking tables. The `evidence` cache definition is removed.
- Step A6: health score (`score\health_score`). Per pack: 100 minus 10 per critical, 3 per warning and 0.5 per info
  finding (open findings of enabled checks; ignored ones count half), never below 0. Site scores count Completion and
  SCORM findings per 100 audited courses. Overall: weighted average (Security 35, Completion 30, Site 20, SCORM 15) over
  packs that have enabled checks. Labels: healthy from 80, needs attention from 50, at risk below. Course scores use
  the course's own findings. A weekly task stores snapshots (`local_chronifycompliance_score`) for the trend; the
  cleanup task drops snapshots older than two years.
- Step A7: tables reserved for later releases: `local_chronifycompliance_connect` (Connect consent and status) and
  `local_chronifycompliance_fixplan` (signed fix plans). Nothing writes to them yet; they are covered by the Privacy
  API, course deletion and the cleanup task so the later features start from a complete schema.
- Step B1: shared page components. Top navigation between the workspaces (only pages that exist are listed); a data
  age line showing when the data was refreshed, with Refresh now (new web service
  `local_chronifycompliance_request_refresh`) and refreshing, failed and no data states; an undo toast for 30 seconds
  after a fix is applied; and a dismissible invitation slot (hidden for 30 days per user, user preferences
  `local_chronifycompliance_invite_*`) with an admin switch to turn invitations off. An administrator component
  gallery (`components.php`) shows every component in each state.
- Step B2: main dashboard (`index.php`). Overall health score with its status and the change since last week, a
  breakdown of the checks that cost the most points, one tile per pack (score and worst severity count, linking to
  its workspace), the last 12 weekly scores as a chart, and the top 3 actions with one main action each (Preview fix,
  Open course report or Review courses) and a Fix it for me button that is not active yet. States: Finish setup
  before the first check, Scanning while a scan runs, Paused. The dashboard reads only the plugin's tables; measured
  at about 0.1 seconds with 300 courses and 60,000 findings (`dev/measure-dashboard.php`). The course list with its
  health tiles and filters moved to the Completion workspace (`completion.php`) until step B4 rebuilds it.
- Step B3: first run wizard (`setup.php`). Three steps: sector and country, frameworks (NIST CSF 2.0 always
  suggested, GDPR for Europe, FERPA for US education; ISO/IEC 27001, SOC 2, HIPAA and WCAG 2.2 shown as coming soon), and Start first
  check, which checks the site settings at once and starts a scan whose first batch is the 20 most recently changed
  visible courses. The dashboard opens the wizard until it is finished or skipped (never on a site that already has
  results); after Skip it shows a Finish setup card. Answers are stored as plugin settings (`sector`, `country`,
  `frameworks`) for the framework views in Stage D. Site administration has a Set up link to run it again.
- Step B4: Completion workspace (`completion.php`). Last full scan line with Scan all courses; tiles for courses
  with critical problems, with warnings and healthy; the course table (Report Builder, exports to CSV, Excel and PDF)
  with Critical and Warnings columns, sorted worst first, and a tick box per course; Fix all one click problems,
  which shows one combined preview of every fix that needs no decision in the ticked courses, applies only those, and
  offers Undo for all of them (new web services `local_chronifycompliance_preview_bulk_fix` and
  `local_chronifycompliance_apply_bulk_fix`; at most 200 fixes per run; Security findings are never fixed in bulk);
  a SCORM strip (packages analyzed, activities with SCORM problems, link to those courses); site checks from the
  stored findings. The page no longer runs the site checks live or counts packages in the file table, and the
  `sitehealth` cache is removed.
- Step B5: course report restyled. Header with the time of the last check, Check again, "Why hasn't a learner
  completed?" and the completion settings. Tabs Problems, Ignored, Fixed and Links (`course.php?tab=`); only the
  open tab is built. Finding cards have one main action by fix level (Preview fix for users who may apply fixes,
  otherwise Set up for the activity settings, SCORM analysis, Reopen or Undo) and a More menu with Details, Ignore
  and the other links. The Fixed tab is the course's fix history (who applied each fix and when, undone or not)
  with Undo on the latest fix of each problem. Check links moved into the Links tab.
- Step B6: learner diagnostic and SCORM analysis restyled. The diagnostic ("Why hasn't this learner completed?")
  shows the status in one line, every condition as Met, Not met or Blocking with its evidence, and a verdict
  (`learner\verdict`): a course setting problem (deleted or hidden required activity, or an open problem on the
  blocking activity, named, with Preview fix when the user may apply it) or what the learner still needs to do.
  Copy summary puts a plain text version on the clipboard for a support reply. The SCORM analysis shows the
  package and what learners reported side by side, a Confidence column in the recommended settings, Preview
  recommended settings (the activity's fixable problem), Fix it for me (not active yet) and a republish guide when
  attempts never send a score.
- Step C1: Moodle's own checks as findings. `coresecurity` (Security pack) reads core's security checks and
  `coreperformance` (Site pack) its performance and status checks, each result that is not OK as one site finding
  (critical and error: Critical, warning: Warning, info and unknown: Info) with the core link as the card's Set up
  action. Skipped: this plugin's checks, `core_publicpaths` (web requests) and `core_dbschema` (slow). The Security
  pack now has a score. Neither check is offered back to core's System status page. Measured on 100,000 users:
  0.04 and 0.11 seconds.
- Step C2: access and account checks in the Security pack: `adminmfa`, `inactiveadmins`, `passwordstrength`,
  `selfregistration`, `guestaccess`, `riskyroles` (risky capabilities beyond Moodle's defaults for the roles
  everyone gets). Each links to the setting that fixes it; none is fixed automatically. Security checks are offered
  to core's Security checks report. New demo site scenarios (`tests\demo\site_scenario`) with a failing and a
  passing state per site check, and a Behat step to apply one. Access stays with site administrators only.
- Step C3: configuration and web service checks in the Security pack: `debugdisplay`, `sessioncookies`,
  `webservices`, `wstokens`, `exposedfiles` (data folder or config.php copies in the web folder, checked on disk).
  First security fixes: one click setting fixes for debug display, HttpOnly cookies and unused web services. Each
  shows the change and a warning in the preview, changes one setting, is logged in Config changes and can be
  undone (refused if the setting changed since). Settings forced in config.php are reported without a fix.
- Step C4: versions and vulnerability list. `data/vulnerabilities.json` (format 1) lists Moodle security
  announcements with their affected ranges and fixes; `security\vulnerability_list` loads and parses it, and
  `dev/build-vulnerability-list.php` rebuilds it from https://moodle.org/security/ (or saved pages) by merging.
  New checks: `corevulnerabilities` (missing fixes for this release, unsupported versions, old list) and
  `availableupdates` (newer build of this version and plugin updates from Moodle's stored update check, update
  notifications off or stale). No web requests from the plugin.
- Step C5: Site and performance checks: `failingtasks`, `caching` (one click fixes for the language string and
  template caches), `phpdbsupport` (end of security support of PHP and the database, dates in the check),
  `backupstatus`, `logretention` (log never cleaned while it grows fast, from the plugin's activity data) and
  `upgradeready` (pending plugin upgrades, add-ons without declared support for the next Moodle). The setting fix
  moved into the `check\setting_fix` trait and the link helpers into `site_check`, so site checks of any pack
  use them. Every site check now has a demo site scenario (the existing ones too), and a test enforces it.
  Measured on 100,000 users: all site checks together take under half a second.
- Step C6: Security view (`security.php`, the Security and Compliance tab). Security and Frameworks pill tabs
  (Frameworks arrives in Stage D), when the site was checked with Check again (runs the site checks now), tiles
  for critical, warnings and passed checks that filter the list, problems grouped into Access and accounts,
  Configuration, Updates and versions, and Server and files (groups with a critical problem open), each a finding
  card with one action, the passed checks for auditors, ignored problems with Reopen, and the invitation below the
  results. Details of findings from Moodle's own checks name the core check. Reads only stored findings.
- Step C7: guided fixes for security problems that need decisions (`check\guided_fix`, `guided.php`). Weak
  password policy and Administrators without multi-factor authentication show Start setup: a short wizard that
  explains each choice with safe suggestions (12 character passwords, lockout after 10 failed sign ins; authenticator
  app, administrators only, 7 days to set up), then a review of every setting that changes with warnings, then Apply.
  The change goes through the fixer, so it is logged in Config changes and can be undone from the toast or the card.
  Setting fixes now change several settings at once (`setting_fix`), and MFA factors are turned on the way the MFA
  settings page does. Weak password policy now also reports a policy that is off, so Moodle's own password policy
  check is no longer imported (`core_import_check::get_covered()`).
- Step D1: framework engine (`framework\loader`, `framework\evaluator`, `framework\result_store`). Frameworks are
  JSON files in `data/frameworks`, validated on load (a broken file is skipped). Each control links to checks with a
  rule (all or any) or says why it is outside Moodle. Statuses: Met, Partly met, Not met, Not checked yet and Outside
  Moodle; ignored problems do not meet a control, checks turned off give no evidence. Chosen frameworks are evaluated
  after every site check and nightly (task *Evaluate compliance frameworks*) into the new table
  `local_chronifycompliance_fwresult`; cleanup removes results of frameworks no longer chosen. See `docs/frameworks.md`.
- Step D2: NIST CSF 2.0 (`data/frameworks/nistcsf2.json`): all 106 subcategories in 22 categories. 15 are checked
  in Moodle (identity and access, data security, platform security, capacity, monitoring, vulnerabilities and life
  cycle), each saying what the checks cover; the other 91 are Outside Moodle with the reason. Review table for the
  sign off in `docs/frameworks/nistcsf2.md`, generated by `dev/framework-review.py`. Every shipped framework file is
  tested: it validates, is offered in the wizard, has no dashes, and linked controls say what they cover.
- Step D3: GDPR (`data/frameworks/gdpr.json`, Articles 5 to 49, 29 provisions, 15 checked in Moodle) and FERPA
  (`data/frameworks/ferpa.json`, 34 CFR Part 99 Subparts B to D, 12 provisions, 5 checked in Moodle), with review
  tables in `docs/frameworks/`. New checks the mapping needed: `privacyofficer`, `sitepolicy`, `dataretention`,
  `datarequests` (shown in a new Privacy and data protection group on the Security view), `profilevisibility` and
  `logging`. NIST CSF 2.0 PR.PS-04 now links to `logging` (revision 2).
- Step D4: Frameworks view (`frameworks.php`, the Frameworks pill of Security and Compliance). One tab per chosen
  framework, a summary of met, partly met and not met controls, the scope line ("It is not a statement that your
  organization is compliant"), when results were made and whether the mapping was reviewed. Controls checked in Moodle
  sort Not met first (or by control), each with the checks behind it and a link to their findings; controls outside
  Moodle are listed apart with the reason. Choose frameworks opens step 2 of the wizard and returns to the view.
- Step D5: evidence export from the Frameworks view (`frameworkexport.php`, `framework\evidence_export`). PDF with
  site, export date, framework version, mapping revision and review, Moodle version, status counts and the scope line,
  then each control checked in Moodle with its status and the state of each check behind it, then the controls outside
  Moodle with the reason. CSV with one row per control (framework, version and revision on every row) for spreadsheets
  or to import into Kanonik by hand.
- Step E1: the remaining datasets. Snapshot datasets read their whole source on each refresh into a new pass, and
  readers use the last complete pass, so a refresh in progress is never half shown: enrolments (per course and
  method: active, suspended, ended, new in 30 days), storage (files and bytes per course, component and area), plugins
  (activities per course with hidden ones, blocks per course) and SCORM overview (per activity: learners, attempts,
  completed, passed, failed). Tasks (runs, failures and run time per task and day) reads the task log incrementally.
  New table `local_chronifycompliance_datasum` keeps site totals per dataset and day for trends. Cleanup applies the
  retention period to every dataset; deleting a course removes its rows from every dataset. Measured on the large seed
  site: all five load in seconds (see `CLAUDE.md`). New dev script `dev/seed-large-extras.php`.
- Step E2: report framework. `report\base_report` gives every ready report the same layout: title and description,
  data age with Refresh now, filters (period, category, course, only what the summary tables hold), two to four
  headline numbers, one chart, and the detail table as a Report Builder system report (`report_table`, built from
  the report's table description, with sorting, paging and the CSV, Excel, PDF and other exports). Before the dataset's
  first load the report shows "First load in progress" with a progress bar instead of zeros. The Reports workspace
  (`reports.php`) lists the reports; the first one, Active users (`siteday` and `actday`), runs end to end.
- Step E3: reports 1 to 5. Active users (from E2), Course activity (active users, events and last activity per course,
  top ten chart), Completion rates (active enrolments, completions in the period and in total, completion rate per
  course, completions per day), Inactive courses (courses with no activity in the period, visible ones and ones with
  active enrolments, used or inactive chart) and Enrolment health (active, suspended, ended and new enrolments per
  course and method, active enrolments over time). Report columns can show a course with its link, a plugin name and
  yes or no. Tested against direct counts on the Moodle tables of a demo site; each opens in about 0.1 s or less on
  the large seed site.
- Step E4: reports 6 to 10. Storage (size, files and courses with files; size by component; per course, component
  and area), Plugin usage (plugins in use, installed but unused, activities and hidden ones; plugins used in most
  courses; per plugin: courses, instances, hidden), SCORM overview (activities, learners, completion rate, learners who
  failed; completed and not yet per activity; per activity: learners, attempts, completed, passed, failed, rate, last
  activity), Logins (logins, failed logins and their share, busiest day; per day) and Site load (events per day,
  busiest day, task runs and failures; events and task run time per day; per task and day). The plugins dataset now
  adds one site row per installed activity module and block, so unused plugins show with zeros. Each report matches
  direct counts on a demo site and opens in under 0.25 s on the large seed site.
- Step E5: Reports workspace finished against UX screen 9: the list of ten reports, the open report with data age and
  Refresh now, filters with an Export menu beside them (CSV, Excel, PDF through Report Builder), headline cards, the
  chart, the detail table, and the Chronify invitation. Every report opens in under 1 second on the large seed site
  (0.2 to 0.6 s, see `CLAUDE.md`).
- Step E6: Data and refresh page (`data.php`, UX screen 10). One row per dataset: last refreshed, rows read, run
  time, status (OK, not loaded yet, waiting for cron, running now with progress, first load or continuing in the next
  window, failed with the error in plain words while pages keep the last good data), and Refresh or Cancel. Refresh all
  now, Pause all and Resume (the existing load control), when the next scheduled refresh runs (inside the refresh
  window), and the refresh settings with a link to edit them. Cancel drops a Refresh now that waits for cron, stops a
  running refresh before its next batch, and ends a queued one; what was loaded stays.
- Step F1: Fix it for me (placeholder). A finding card whose problem has no one click fix, wizard or setting to open
  shows Fix it for me as its main action; the top actions of the dashboard show it where nothing else applies; the
  dashboard offers Fix all criticals when there is a critical problem; the SCORM panel shows it when a package must be
  republished or a problem has no fix. The buttons can be reached and pressed with the keyboard (not disabled, marked
  aria-disabled), say the service is coming, and send no request.
- Step F2: privacy and cleanup. Every table is covered: tables with user ids are described to the Privacy API, the
  others are listed in `provider::NO_USER_DATA`, and a test enforces both for every table in `install.xml`. Every
  table's limit is documented in `docs/data-retention.md` (also enforced by a test). Cleanup now removes fixes older
  than two years with their fixed findings, and learner activity of deleted users; a new `user_deleted` observer
  removes it at once. Cleanup takes under half a second on the large seed site.
- Step F3: performance pass. New dev script `dev/measure-performance.php` times a full site and course check, a full
  load of every dataset, framework evaluation, score, cleanup and every page, and lists slow queries. No query on a
  page takes 0.5 s or more. The only slow query is the first load start of the activity dataset (5.3 s once, in the
  background, on 10 million log rows); a faster version through the time index was tried and dropped because it
  skipped restored or imported log rows. Results in `CLAUDE.md`.
- Step F4: accessibility and mobile. Every screen passes axe (WCAG 2.1 AA) and fits a 360 px phone; a Behat
  feature checks all 10 screens at that size and the Security filters with the keyboard alone. Fixed: two text
  colours below 4.5:1, Report Builder tables that widened pages, rows that stuck out on phones, unnamed progress
  bars. Checklist in `docs/accessibility.md`.
- Step F5: text review of all 1,190 strings. "Log in" and "failed logins" replace "sign in", as in Moodle's own
  settings; "email" replaces "e-mail".
- Step F7: release files. README rewritten for 1.0.0, Marketplace text and screenshots in `dev/marketplace/`, and
  `dev/build-zip.sh` builds the release ZIP without development files. Counts in reports and on the Data and refresh
  page use the language's thousands separator (7,399,582). The last "signing in" strings now say "logging in".
  Found by installing the ZIP on a clean site: opening the course report of the front page queued a check that
  failed; the front page now goes to the dashboard and is never queued.

## 0.2.3 (unreleased): QA fixes

- Site dashboard: "Scan all courses" and "Cancel scan" stay together on the right while a scan runs (VM-317).
- Site dashboard downloads (CSV, Excel, HTML, JSON, ODS, PDF) no longer get a debugging message added at the end, which broke the Excel, ODS and JSON files on sites that show debugging messages (VM-316).
- Site dashboard: the Critical, Warnings and Info counts and filters now include every course with at least one problem of that level, so a course with a critical problem and a warning appears under both. The tiles are renamed "Courses with warnings" and "Courses with suggestions" (VM-313).

## 0.2.2 (unreleased): code review round 2

- A check answers a "Check again" request made in the same second it started, so the page no longer stays on "Checking…".
- While scans are paused, batches of a cancelled scan end at once instead of waiting for the pause to end.
- Development tooling (ZIP build script, CI configuration, research notes) is no longer part of the plugin folder.

## 0.2.1 (unreleased): code review round 1

- First release: the database is created from `install.xml`; the upgrade steps of the development versions are removed (test sites with a version before 0.2.0 need a reinstall).
- "Check again" while a check of the same course is running queues a new check, and a check only answers requests made before it started. Requests never answered are cleared after an hour.
- Scans paused for a long time are no longer cancelled when the pause ends; stuck scans are cancelled only by the clean-up task, never by a page view. Cancelling a scan no longer deletes rows of Moodle's task queue: waiting batches skip themselves, and a running batch stops before its next course.
- A SCORM package is never analyzed twice at the same time (lock per package).
- Link checks whose task died are marked as failed after two hours without progress, so the button works again.
- `datecriteria`: the enrolment period of manual enrolment is only a default and no longer counts as a limit.
- `selfcompletionblock`: a Self completion block shown on every course page from the site or a category counts.
- `circular`: course prerequisites are read once per check, not cached for the whole process.
- Bulk changes of findings and stored links set their modification time and user.
- The clean-up task runs hourly.
- The demo seeder moved to `tests/cli/seed_demo.php`. Unused strings removed. American spelling throughout (the event is now `package_analyzed`).

## 0.2.0 (unreleased): senior review

- Fixes use core APIs (completion criteria classes, the course completion updated event, core's activity completion update) and never recalculate completion, like Moodle's own completion settings page. The preview says how many learners met every other condition.
- Undo refuses, with a clear message, when the setting was changed after the fix.
- Checks run in the background: re-check, SCORM analysis and the first report visit queue a task; pages poll and update themselves. Web services queue instead of running checks.
- Automatic link checks are off by default and run from a scheduled task that picks new courses whose content changed (course cache revision); no event observers. New table `local_completiondoctor_linkcheck`.
- Moodle log events for report views, learner diagnostics, SCORM analysis views, the dashboard, fixes, undos, ignore and reopen, scans and link checks.
- Learner diagnostic respects separate groups and shows the site's identity fields.
- Turning a check off resolves its open findings; changing a check's severity updates stored findings.
- Scans: cancel, stuck scans cancelled after 6 hours, no duplicate re-checks. Package analysis gives up after 3 failed attempts. Dry runs store nothing.
- Daily clean-up task. Fix log rows are deleted with their course.
- Names and dates in messages are formatted when shown (multi-language names, the viewer's time zone); course loops list course names.
- Checks: `unreachable` treats past dates, closed activities and empty groups as warnings, ignores dates after the course end, and follows Moodle 5 subsections; `addedaftercriteria` no longer reads the log and only reports key activities; `manualrole` checks the capability and active users; `prereqbroken` judges only the prerequisite's own settings; SCORM checks compare scores in the package's own units and treat "failed" as proof of pass/fail reporting.
- New checks: `activityrules` (assignment without submissions, H5P without tracking, quiz with limited attempts), `enrolment` (no open enrolment method), `datecriteria` (duration longer than enrolment, completion date after the course end).
- New setting *SCORM pop-ups open as full browser tabs*. Connection speed is now shown as a size estimate.
- Optional popup notification to teachers about new Critical problems (off by default).
- Theme colors instead of fixed colors; demo course generator moved to `tests/classes`.
- Persistent classes for every table (`usermodified` and `timemodified` everywhere), privacy provider updated.
- Fixed on a real site: SQL that joined core and plugin text columns failed where the tables have different collations.

## 0.1.0 (unreleased)

- Plugin skeleton: version, capabilities, settings page, privacy provider, language strings.
- Rule engine: checks, findings with fingerprints, audit context, course and site auditors, check registry with the `register_checks` hook.
- Data model: findings, SCORM package cache, fix log and scan tables.
- Fixer with preview, apply, undo and a fix log.
- Queued scans in batches (ad-hoc tasks with progress), a disabled scheduled site scan, optional re-audit after course changes.
- CLI: `scan.php`, `fix.php`, `seed_demo.php`.
- Privacy provider (metadata, export, anonymization).
- 13 course checks: trackingoff, nocriteria, trackednotrequired, addedaftercriteria, weakcondition, nopassgrade, overlapgrade, unreachable, circular, selfcompletionblock, prereqbroken, manualrole, requireddeleted. Fixes with undo for 7 of them.
- Audit table: last audit per course (time, duration, counts, errors).
- Demo courses for every check.
- 3 site checks (completiontasks, cronstale, completiondisabled), also shown on Site administration > Reports > System status.
- SCORM analyzer: manifest, authoring tool (Storyline, Rise; experimental Captivate, iSpring, Adapt, Evolve, Lectora), reporting mode, stage size, connection speed, language builds, cached by content hash.
- Runtime evidence from learners' attempts (aggregates only), recommendations with confidence.
- 10 SCORM checks: scormstatusmismatch, scormrequireview, scormnostatus, scormmultisco, scormpassgrade, scormheavy, scormstage, scormmultibuild, scormreplaced, scormsuspenddata.
- `cli/analyze.php` for a zip file, an activity, or every package on the site (inline or queued).
- Course report with fix preview, apply, undo, ignore and reopen; SCORM analysis panel; learner completion diagnostic; site dashboard (report builder, filters, export, scan progress); warning banner for teachers; "Completion health" in the course menu.
- Web services: audit_course, preview_fix, apply_fix, undo_fix, ignore_finding, get_scan_status.
- Web services: get_findings, analyze_scorm, analyze_package, explain_user_completion; pre-built service "Completion Doctor API" (disabled by default).
- Redesigned dashboard and course report: health tiles, top problems, site health, view chips, severity pills.
- Production safeguards: criteria save time recorded by the plugin (new audit field), bounded log lookup, single-pass cached SCORM evidence (sample 200), package analysis queue with hours and per-run limits, paced scans with one runner, media read budget, Pause all scans.
- Behat features: course report (fix, undo, ignore, reopen, access), dashboard (filters, scan), learner diagnostic, SCORM panel.
- Documentation of every check (`docs/checks.md`), shipped in the ZIP.
- Tested: install, upgrade from an earlier schema and uninstall on Moodle 4.5 (PostgreSQL) and 5.3 (MariaDB).
- Link check (extra): per-course, on-request check of links in texts and in PDF and Office files; internal links (deleted activities and courses, missing files, draft file links) and outside links (DNS, HTTP status), with throttling, limits and reuse of recent results. New table `local_completiondoctor_link`, capability `checklinks`, settings under *Link check*.
- Automatic link checks of new courses: after creation, copy or restore, and 10 minutes after changes during the first 30 days (settings *Check new courses automatically*, *New course period*).
- Link check tested end to end with real documents (Chrome and LibreOffice PDF, Word, Excel); these are now test fixtures. Refresh link on the links panel reloads the page.
- Links panel shows where each link is: grouped by course summary, section or activity (icon, type, name, section, Open and Edit), with the link text the learner sees and the field or file it is in. New field `linktext` in `local_completiondoctor_link`.
- Course report shows SCORM packages still waiting for analysis (large packages are analyzed in the background), with an *Analyze now* button that analyzes the package and checks the course again.
- New SCORM check `scormquiz` (quiz and completion): minimum score unreachable (points, not percent), different from the quiz pass mark, or quiz ignored by completion; fix sets the minimum score. Storyline pass mark is now read only from quiz scorings; learner evidence records the maximum score.
- New checks: `scormgradenoscore` (SCORM requires a grade but the package sends no score: grade 0 completes at once or always fails) and `passgradeunreachable` (grade to pass above the maximum grade, course grade condition above the maximum, quiz without marks), both fixable.

# Accessibility and mobile

Chronify.Compliance aims for WCAG 2.1 AA on every screen, at any width down to 360 px.

## How it is checked

- `tests/behat/accessibility.feature` opens all 10 screens at 360 x 740 px, runs Moodle's axe check
  (WCAG 2.1 A and AA, Section 508) and fails if the page scrolls sideways. It also uses the Security
  filters with the keyboard alone.
- Manual pass on 2026-11-28 with axe 4.10 in Chrome at 360 px, on the large test site (312 courses,
  100,000 users) plus the demo course `cd-demo-scormstatusmismatch`: no violations on any screen,
  no screen wider than 360 px.
- Colour pairs in `styles.css` measured with the WCAG formula: every text colour reaches at least 4.5:1
  on its background (lowest: the success note, 5.1:1 on white).

## Checklist

| Screen | Keyboard | Screen reader labels | Contrast | 360 px layout |
| --- | --- | --- | --- | --- |
| Setup (`setup.php`) | ✓ | ✓ | ✓ | ✓ |
| Dashboard (`index.php`) | ✓ | ✓ | ✓ | ✓ |
| Completion (`completion.php`) | ✓ | ✓ | ✓ | ✓ |
| Course report (`course.php`) | ✓ | ✓ | ✓ | ✓ |
| Learner diagnostic (`learner.php`) | ✓ | ✓ | ✓ | ✓ |
| SCORM panel (`scorm.php`) | ✓ | ✓ | ✓ | ✓ |
| Security and Compliance (`security.php`) | ✓ | ✓ | ✓ | ✓ |
| Frameworks (`frameworks.php`) | ✓ | ✓ | ✓ | ✓ |
| Reports (`reports.php`, all ten) | ✓ | ✓ | ✓ | ✓ |
| Data and refresh (`data.php`) | ✓ | ✓ | ✓ | ✓ |

What each column means:

- **Keyboard**: every action is a real link, button or form field (no clickable `div`), focus is never
  hidden, and the order follows the page. Fix previews open in Moodle modals, which keep focus inside.
- **Screen reader labels**: every form field has a `label`, every table has a caption or a heading
  right above it and `scope` on its header cells, progress bars have a name, icons that carry
  meaning have text next to them, and filters mark the current one with `aria-current`.
- **Contrast**: at least 4.5:1 for text, 3:1 for large text and controls. Status is never shown by
  colour alone; each pill also says Critical, Warning, Met and so on.
- **360 px layout**: the page never scrolls sideways. Wide tables scroll inside their own box, which
  can take keyboard focus so it can be scrolled without a mouse.

## Fixed in this pass

- The "no findings" pill text was 3.1:1 on its background; now 5.6:1.
- The invitation box used Bootstrap's light alert colours (text 3.9:1, link 4.1:1); it is now a plain bordered box with body text and the theme link colour.
- Report Builder tables on Completion and Reports pushed the page to 700 px; they now scroll in place.
- Two column rows on Reports and the SCORM panel stuck out 7 px on phones.
- Tables on the SCORM panel, fix previews, bulk preview and Frameworks scroll in their own focusable box.
- The scan and first load progress bars had no accessible name.

## Not covered

Charts come from Moodle's chart API, which offers "Show chart data" as an accessible table under
each chart. Moodle's own pages that the plugin links to (course settings, SCORM settings) are
outside this checklist.

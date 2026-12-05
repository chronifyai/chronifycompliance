# Frameworks

The plugin checks the Moodle part of a compliance framework and says so plainly. It never says a site is
compliant: every view and export carries the framework's scope line, for example "Moodle controls checked
against NIST CSF 2.0".

## Files

Each framework is one JSON file in `data/frameworks/<id>.json`, shipped with the plugin. Kanonik prepares each
mapping from the official text. Someone at the organization that runs the site reviews it for their site and records
that on the Frameworks page; the plugin never names a reviewer of its own. A file that does not validate is skipped with a developer message, so a
broken file never shows results. The wording of controls stays in the file, in English, so the whole mapping can be
reviewed as one document.

```json
{
    "schema": "local_chronifycompliance/framework/1",
    "id": "nistcsf2",
    "name": "NIST CSF 2.0",
    "version": "2.0",
    "revision": "1",
    "source": "https://www.nist.gov/cyberframework",
    "scope": "Moodle controls checked against NIST CSF 2.0. Controls outside Moodle need your own evidence.",
    "prepared": {"by": "Kanonik", "date": "2026-12-04"},
    "clauseprefix": "§",
    "changes": {"2": ["99.12"]},
    "groups": [{"id": "PR.AA", "name": "Identity management, authentication and access control"}],
    "controls": [
        {
            "id": "PR.AA-03",
            "group": "PR.AA",
            "title": "Users, services and hardware are authenticated",
            "text": "What the control asks for.",
            "checks": ["passwordstrength", "adminmfa"],
            "rule": "all",
            "note": "What the linked checks cover of the control.",
            "clause": "https://www.nist.gov/cyberframework"
        },
        {
            "id": "GV.OC-01",
            "group": "GV.OC",
            "title": "The organizational mission is understood",
            "outside": "Set by the organization's leadership, not in Moodle."
        }
    ]
}
```

| Key | Required | Meaning |
| --- | --- | --- |
| `schema` | yes | Always `local_chronifycompliance/framework/1`. |
| `id` | yes | 2 to 32 lowercase letters or digits, the same as the file name. |
| `name`, `version` | yes | Display name and the version of the framework the file maps. |
| `revision` | yes | Revision of the mapping file. Raise it on every change; stored with each result. |
| `scope` | yes | The scope line shown on every view and export. |
| `source` | no | Where the official text is published. |
| `prepared` | yes | Who prepared the mapping (`by`, Kanonik) and when (`date`, Y-m-d). Shown as Mapping prepared by Kanonik from the official text, with the revision and month. |
| `changes` | no | Revision => ids of the controls that revision changed. A site that reviewed an older revision sees Updated since your review and these controls. |
| `clauseprefix` | no | Text before a control id in links to its clause, for example `§` for FERPA. |
| `groups` | no | Groups (functions, articles, sections) in order. When given, every control names one. |
| `controls` | yes | At least one control. |

Each control has an `id` (unique in the file) and a `title`, and either `checks` (ids of checks that give evidence
for it, each existing in the plugin) or `outside` (why the plugin cannot judge it), never both. `rule` is `all`
(default) or `any`. `text`, `note` (shown as How we check it) and `clause` (an https link to the control in the
official text) are optional.

## Review for each site

Kanonik prepares each mapping. On the Frameworks page, *Mark as reviewed* records who at the organization checked
how the current revision applies to the site (name, optional role and note), in `local_chronifycompliance_fwreview`,
and logs the event `framework_reviewed`. The page and the evidence export show both lines. When a later release
raises the revision, the page shows *Updated since your review* with the controls listed in `changes`.

## Status of a control

The engine reads only the plugin's stored findings. Each linked check is in one state:

| State | When | Counts as |
| --- | --- | --- |
| pass | Enabled, has run, no open warning or critical finding (info findings do not count against it, except those the check names as a gap in `get_gap_messages()`, such as automated backups off) | Passing |
| fail | An open warning or critical finding | Not passing |
| ignored | Only ignored warning or critical findings | Not passing: ignoring a problem does not meet a control |
| external | The check says a provider outside Moodle handles it (`get_external_messages()`, for example every administrator signs in through SSO) | No evidence, left out |
| off, notrun, error, missing | Turned off, not run yet, failed on its last run, or no longer exists | No evidence, left out |

Site checks have run once the site was checked; course checks once any course was checked. A course check fails
when any course has an open problem, and the evidence records how many courses.

| Status | Rule |
| --- | --- |
| Met | Every check that gave evidence passes (rule `any`: at least one passes) |
| Partly met | Some pass, some do not (rule `all` only) |
| Not met | None pass |
| Not checked yet | No linked check gave evidence |
| Outside Moodle | The control has no checks, only `outside`. Kept in the mapping files for reviewers, but not shown on the Frameworks page, on Overview or in the PDF and CSV evidence export: the plugin can neither check nor fix them, and the Kanonik panel points to where they are covered. |

## When results are made

The chosen frameworks (first run wizard, step 2) are evaluated after every site check (nightly and Check again)
and by the nightly task *Evaluate compliance frameworks*. Results go to `local_chronifycompliance_fwresult`, one row
per framework and control with the status and the evidence (JSON of each linked check's state and counts), and are
replaced on each run. The hourly cleanup removes results of frameworks that are no longer chosen or shipped.

# FERPA mapping for review

Generated from `data/frameworks/ferpa.json` (revision 2) by `dev/framework-review.py`. Do not edit by hand.

**Scope line:** Moodle™ controls checked against FERPA (34 CFR Part 99, Subparts B to D). Notices, consent and hearings are handled by your school outside Moodle™ and need your own evidence.

**Prepared by:** Kanonik, from the official text. Each site records its own review on the Frameworks page.

12 controls: 5 checked in Moodle, 7 outside Moodle.

## Checked in Moodle

| Control | Checks (rule) | What the checks cover |
| --- | --- | --- |
| **99.10** Right to inspect and review education records | `datarequests` (all) | Data export requests through the privacy tool are answered within 30 days. Requests made outside Moodle™ need the school's own records. |
| **99.12** Limits on the right to inspect | `personaldata` (all) | Capabilities that show other people's records, such as every learner's grades or full profile details, are not given to everyone. |
| **99.31(a)(1)** School officials with a legitimate educational interest | `riskyroles`, `personaldata`, `guestaccess`, `adminmfa`, `passwordstrength`, `inactiveadmins`, `wstokens` (all) | Roles do not give everyone access to other users' data, guests do not get in automatically, administrator login is protected, unused administrator accounts are removed, and web service tokens are limited. Who is enrolled with which role stays with the school. |
| **99.32** Record of disclosures | `logging` (all) | Moodle™ logs who viewed and changed records. Disclosures outside Moodle™ need the school's own record. |
| **99.37** Directory information | `profilevisibility` (all) | Profiles, which show names and pictures, need a login. What counts as directory information, and opt outs, are set by the school. |

## Outside Moodle


### Subpart B: Rights of inspection and review of education records

| Control | Why outside Moodle |
| --- | --- |
| **99.7** Annual notification of rights | Handled by the school's policies and staff, outside Moodle™. |

### Subpart C: Amendment of education records

| Control | Why outside Moodle |
| --- | --- |
| **99.20** Request to amend education records | Handled by the school's policies and staff, outside Moodle™. |
| **99.21 and 99.22** Right to a hearing | Handled by the school's policies and staff, outside Moodle™. |

### Subpart D: Disclosure of personally identifiable information

| Control | Why outside Moodle |
| --- | --- |
| **99.30** Prior consent for disclosure | Consent for disclosures is recorded by the school outside Moodle™. |
| **99.33** Limits on redisclosure | Handled by the school's policies and staff, outside Moodle™. |
| **99.34 and 99.35** Disclosures to other schools and authorities | Handled by the school's policies and staff, outside Moodle™. |
| **99.36** Health or safety emergencies | Handled by the school's policies and staff, outside Moodle™. |

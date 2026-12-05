# GDPR mapping for review

Generated from `data/frameworks/gdpr.json` (revision 2) by `dev/framework-review.py`. Do not edit by hand.

**Scope line:** Moodle™ controls checked against the GDPR obligations of a controller (Articles 5 to 49). Legal bases, contracts and breach response are outside Moodle™ and need your own evidence.

**Prepared by:** Kanonik, from the official text. Each site records its own review on the Frameworks page.

29 controls: 15 checked in Moodle, 14 outside Moodle.

## Checked in Moodle

| Control | Checks (rule) | What the checks cover |
| --- | --- | --- |
| **Art. 5(1)(a)** Lawfulness, fairness and transparency | `sitepolicy` (all) | Users are told how their data is used through a site or privacy policy they agree to. The legal basis itself is the organization's decision. |
| **Art. 5(1)(b)** Purpose limitation | `dataretention` (all) | The data registry gives the site and users a purpose. Whether the purposes are right is the organization's decision. |
| **Art. 5(1)(e)** Storage limitation | `dataretention`, `logretention` (all) | A retention period is set in the data registry, the expired data task runs, and the standard log does not keep events for ever. |
| **Art. 5(1)(f)** Integrity and confidentiality | `passwordstrength`, `adminmfa`, `riskyroles`, `personaldata`, `exposedfiles`, `debugdisplay`, `sessioncookies` (all) | Login security, capabilities given to everyone, exposed files, debug output and session cookies. |
| **Art. 5(2)** Accountability | `logging` (all) | Moodle™ logs events, so changes and access can be shown later. Demonstrating compliance overall needs the organization's own records. |
| **Art. 7** Conditions for consent | `sitepolicy` (all) | With the Policies tool, Moodle™ records who accepted each policy version. Consent for other purposes needs its own records. |
| **Art. 12** Transparent information and modalities | `datarequests`, `privacyofficer` (all) | Data requests are answered within 30 days and people can reach the privacy officer. |
| **Art. 13 and 14** Information to be provided | `sitepolicy` (all) | A site or privacy policy users agree to. Its content needs the organization's review. |
| **Art. 15** Right of access | `datarequests`, `privacyofficer` (all) | Export requests through the privacy tool are answered in time and people can reach the privacy officer. |
| **Art. 17** Right to erasure | `datarequests`, `dataretention` (all) | Delete requests are answered in time and expired data is flagged for deletion. |
| **Art. 20** Right to data portability | `datarequests` (all) | The privacy tool exports a user's data as files; requests are answered in time. |
| **Art. 25** Data protection by design and by default | `profilevisibility`, `guestaccess`, `selfregistration` (all) | Profiles need a login, guests do not get in automatically, and self registration is limited. |
| **Art. 30** Records of processing activities | `dataretention` (all) | The data registry records purposes and retention for the site and users. The full record of processing is kept by the organization. |
| **Art. 32** Security of processing | `passwordstrength`, `adminmfa`, `riskyroles`, `personaldata`, `exposedfiles`, `debugdisplay`, `sessioncookies`, `corevulnerabilities`, `availableupdates`, `backupstatus` (all) | Login security, roles, exposed files, debug output, session cookies, known security issues, updates and backups. |
| **Art. 37 to 39** Data protection officer | `privacyofficer` (all) | People can contact the privacy officer from their profile and a role is chosen as privacy officer. Whether a DPO is required is the organization's decision. |

## Outside Moodle


### Chapter II: Principles

| Control | Why outside Moodle |
| --- | --- |
| **Art. 5(1)(c)** Data minimisation | Which profile fields and activities collect data is a course and site design decision the plugin cannot judge. |
| **Art. 5(1)(d)** Accuracy | Users and staff keep records accurate; the plugin cannot judge accuracy. |
| **Art. 6** Lawfulness of processing | Decided and documented by the organization (the controller), not in Moodle™ settings. |
| **Art. 8** Conditions applicable to a child's consent | Moodle™ can verify the digital age of consent at sign up (Digital age of consent verification); whether it applies depends on who uses the site. |
| **Art. 9** Special categories of personal data | Whether courses or profile fields collect special category data is the organization's decision. |

### Chapter III: Rights of the data subject

| Control | Why outside Moodle |
| --- | --- |
| **Art. 16** Right to rectification | Users can edit their own profile; corrections to other records are handled by staff. |
| **Art. 18** Right to restriction of processing | Decided and documented by the organization (the controller), not in Moodle™ settings. |
| **Art. 21** Right to object | Decided and documented by the organization (the controller), not in Moodle™ settings. |
| **Art. 22** Automated decision making | Whether automated grading or analytics decide anything significant is the organization's decision. |

### Chapter IV: Controller and processor

| Control | Why outside Moodle |
| --- | --- |
| **Art. 24** Responsibility of the controller | Decided and documented by the organization (the controller), not in Moodle™ settings. |
| **Art. 28** Processor | Contracts with hosting providers and other processors are kept outside Moodle™. |
| **Art. 33 and 34** Personal data breach notification | Breach response is run by the organization. Moodle™ logs (see Art. 5(2)) help find out what happened. |
| **Art. 35** Data protection impact assessment | Decided and documented by the organization (the controller), not in Moodle™ settings. |

### Chapter V: Transfers to third countries

| Control | Why outside Moodle |
| --- | --- |
| **Art. 44 to 49** Transfers to third countries | Where Moodle™ and its services are hosted, and the agreements for that, are decided outside Moodle™. |

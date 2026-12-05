# NIST CSF 2.0 mapping for review

Generated from `data/frameworks/nistcsf2.json` (revision 3) by `dev/framework-review.py`. Do not edit by hand.

**Scope line:** Moodle™ controls checked against NIST CSF 2.0. Most of the framework covers your whole organization; those controls are outside Moodle™, are not listed here and need your own evidence.

**Prepared by:** Kanonik, from the official text. Each site records its own review on the Frameworks page.

106 controls: 16 checked in Moodle, 90 outside Moodle.

## Checked in Moodle

| Control | Checks (rule) | What the checks cover |
| --- | --- | --- |
| **ID.AM-08** Systems, hardware, software, services, and data are managed throughout their life cycles | `phpdbsupport`, `upgradeready`, `availableupdates` (all) | The Moodle™ part: PHP and database versions are still supported, plugins are ready for the next upgrade, and updates are applied. |
| **ID.RA-01** Vulnerabilities in assets are identified, validated, and recorded | `corevulnerabilities`, `availableupdates`, `coresecurity` (all) | Known Moodle™ security issues for the installed version, available updates, and Moodle™'s own security checks. Hosting, network and other systems need their own scans. |
| **PR.AA-01** Identities and credentials for authorized users, services, and hardware are managed by the organization | `inactiveadmins`, `wstokens`, `selfregistration` (all) | Administrator accounts nobody uses, web service tokens with too much access or no expiry, and open self registration. |
| **PR.AA-02** Identities are proofed and bound to credentials based on the context of interactions | `selfregistration` (all) | Self registration without email domains or reCAPTCHA lets anyone create an account. How identities are proofed elsewhere needs your own evidence. |
| **PR.AA-03** Users, services, and hardware are authenticated | `passwordstrength`, `adminmfa`, `guestaccess`, `sessioncookies` (all) | Password policy and lockout, multi-factor authentication for administrators, automatic guest log in, and session timeout. |
| **PR.AA-04** Identity assertions are protected, conveyed, and verified | `sessioncookies` (all) | Session cookies are protected (HttpOnly). Single sign on providers need their own evidence. |
| **PR.AA-05** Access permissions, entitlements, and authorizations are defined in a policy, managed, enforced, and reviewed, and incorporate the principles of least privilege and separation of duties | `riskyroles`, `personaldata`, `guestaccess`, `webservices`, `wstokens` (all) | Risky capabilities given to everyone, guest access to courses, web services on without need, and over privileged tokens. Reviewing who has which role stays with you. |
| **PR.DS-01** The confidentiality, integrity, and availability of data-at-rest are protected | `exposedfiles` (all) | The data folder is outside the web folder and no copies of config.php can be downloaded. Disk and database encryption are set up on the server. |
| **PR.DS-02** The confidentiality, integrity, and availability of data-in-transit are protected | `coresecurity`, `sessioncookies` (all) | Moodle™'s own security checks (including HTTPS related settings) and session cookie settings. TLS on the server needs its own evidence. |
| **PR.DS-10** The confidentiality, integrity, and availability of data-in-use are protected | `debugdisplay` (all) | Debug messages, which can show paths and data, are not shown to users. |
| **PR.DS-11** Backups of data are created, protected, maintained, and tested | `backupstatus` (all) | Moodle™ automated course backups are on and the last runs succeeded. While they are off this is Not met, even if you back up another way: then the server, database and data folder backups, and restore tests, are your own evidence. |
| **PR.PS-01** Configuration management practices are established and applied | `coresecurity`, `debugdisplay`, `sessioncookies`, `webservices` (all) | Security related settings: Moodle™'s own security checks, debug display, session cookies and web services. |
| **PR.PS-02** Software is maintained, replaced, and removed commensurate with risk | `availableupdates`, `corevulnerabilities`, `phpdbsupport`, `upgradeready` (all) | Moodle™ and plugins are kept up to date and on supported PHP and database versions. |
| **PR.PS-04** Log records are generated and made available for continuous monitoring | `logging` (all) | At least one log store is on, so Moodle™ records events. Sending logs to monitoring is set up outside Moodle™. |
| **PR.IR-04** Adequate resource capacity to ensure availability is maintained | `caching`, `coreperformance` (all) | Caching and Moodle™'s own performance checks. Server sizing and load testing need your own evidence. |
| **DE.CM-09** Computing hardware and software, runtime environments, and their data are monitored to find potentially adverse events | `cronstale`, `failingtasks`, `coreperformance` (all) | Cron runs, scheduled tasks do not keep failing, and Moodle™'s own status checks pass. |

## Outside Moodle


### Govern: Organizational Context

| Control | Why outside Moodle |
| --- | --- |
| **GV.OC-01** The organizational mission is understood and informs cybersecurity risk management | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.OC-02** Internal and external stakeholders are understood, and their needs and expectations regarding cybersecurity risk management are understood and considered | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.OC-03** Legal, regulatory, and contractual requirements regarding cybersecurity, including privacy and civil liberties obligations, are understood and managed | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.OC-04** Critical objectives, capabilities, and services that external stakeholders depend on or expect from the organization are understood and communicated | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.OC-05** Outcomes, capabilities, and services that the organization depends on are understood and communicated | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |

### Govern: Risk Management Strategy

| Control | Why outside Moodle |
| --- | --- |
| **GV.RM-01** Risk management objectives are established and agreed to by organizational stakeholders | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RM-02** Risk appetite and risk tolerance statements are established, communicated, and maintained | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RM-03** Cybersecurity risk management activities and outcomes are included in enterprise risk management processes | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RM-04** Strategic direction that describes appropriate risk response options is established and communicated | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RM-05** Lines of communication across the organization are established for cybersecurity risks, including risks from suppliers and other third parties | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RM-06** A standardized method for calculating, documenting, categorizing, and prioritizing cybersecurity risks is established and communicated | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RM-07** Strategic opportunities (i.e., positive risks) are characterized and are included in organizational cybersecurity risk discussions | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |

### Govern: Roles, Responsibilities, and Authorities

| Control | Why outside Moodle |
| --- | --- |
| **GV.RR-01** Organizational leadership is responsible and accountable for cybersecurity risk and fosters a culture that is risk-aware, ethical, and continually improving | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RR-02** Roles, responsibilities, and authorities related to cybersecurity risk management are established, communicated, understood, and enforced | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RR-03** Adequate resources are allocated commensurate with the cybersecurity risk strategy, roles, responsibilities, and policies | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.RR-04** Cybersecurity is included in human resources practices | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |

### Govern: Policy

| Control | Why outside Moodle |
| --- | --- |
| **GV.PO-01** Policy for managing cybersecurity risks is established based on organizational context, cybersecurity strategy, and priorities and is communicated and enforced | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.PO-02** Policy for managing cybersecurity risks is reviewed, updated, communicated, and enforced to reflect changes in requirements, threats, technology, and organizational mission | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |

### Govern: Oversight

| Control | Why outside Moodle |
| --- | --- |
| **GV.OV-01** Cybersecurity risk management strategy outcomes are reviewed to inform and adjust strategy and direction | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.OV-02** The cybersecurity risk management strategy is reviewed and adjusted to ensure coverage of organizational requirements and risks | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.OV-03** Organizational cybersecurity risk management performance is measured and reviewed for adjustments needed | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |

### Govern: Cybersecurity Supply Chain Risk Management

| Control | Why outside Moodle |
| --- | --- |
| **GV.SC-01** A cybersecurity supply chain risk management program, strategy, objectives, policies, and processes are established and agreed to by organizational stakeholders | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-02** Cybersecurity roles and responsibilities for suppliers, customers, and partners are established, communicated, and coordinated internally and externally | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-03** Cybersecurity supply chain risk management is integrated into cybersecurity and enterprise risk management, risk assessment, and improvement processes | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-04** Suppliers are known and prioritized by criticality | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-05** Requirements to address cybersecurity risks in supply chains are established, prioritized, and integrated into contracts and other types of agreements with suppliers and other relevant third parties | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-06** Planning and due diligence are performed to reduce risks before entering into formal supplier or other third-party relationships | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-07** The risks posed by a supplier, their products and services, and other third parties are understood, recorded, prioritized, assessed, responded to, and monitored over the course of the relationship | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-08** Relevant suppliers and other third parties are included in incident planning, response, and recovery activities | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-09** Supply chain security practices are integrated into cybersecurity and enterprise risk management programs, and their performance is monitored throughout the technology product and service life cycle | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |
| **GV.SC-10** Cybersecurity supply chain risk management plans include provisions for activities that occur after the conclusion of a partnership or service agreement | Governance is set by the organization's leadership and policies, not in Moodle™ settings. |

### Identify: Asset Management

| Control | Why outside Moodle |
| --- | --- |
| **ID.AM-01** Inventories of hardware managed by the organization are maintained | Inventories and asset priorities are kept by the organization outside Moodle™. |
| **ID.AM-02** Inventories of software, services, and systems managed by the organization are maintained | Inventories and asset priorities are kept by the organization outside Moodle™. |
| **ID.AM-03** Representations of the organization's authorized network communication and internal and external network data flows are maintained | Inventories and asset priorities are kept by the organization outside Moodle™. |
| **ID.AM-04** Inventories of services provided by suppliers are maintained | Inventories and asset priorities are kept by the organization outside Moodle™. |
| **ID.AM-05** Assets are prioritized based on classification, criticality, resources, and impact on the mission | Inventories and asset priorities are kept by the organization outside Moodle™. |
| **ID.AM-07** Inventories of data and corresponding metadata for designated data types are maintained | Inventories and asset priorities are kept by the organization outside Moodle™. |

### Identify: Risk Assessment

| Control | Why outside Moodle |
| --- | --- |
| **ID.RA-02** Cyber threat intelligence is received from information sharing forums and sources | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-03** Internal and external threats to the organization are identified and recorded | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-04** Potential impacts and likelihoods of threats exploiting vulnerabilities are identified and recorded | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-05** Threats, vulnerabilities, likelihoods, and impacts are used to understand inherent risk and inform risk response prioritization | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-06** Risk responses are chosen, prioritized, planned, tracked, and communicated | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-07** Changes and exceptions are managed, assessed for risk impact, recorded, and tracked | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-08** Processes for receiving, analyzing, and responding to vulnerability disclosures are established | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-09** The authenticity and integrity of hardware and software are assessed prior to acquisition and use | Threat and risk analysis is done by the organization outside Moodle™. |
| **ID.RA-10** Critical suppliers are assessed prior to acquisition | Threat and risk analysis is done by the organization outside Moodle™. |

### Identify: Improvement

| Control | Why outside Moodle |
| --- | --- |
| **ID.IM-01** Improvements are identified from evaluations | Improvement processes are run by the organization outside Moodle™. |
| **ID.IM-02** Improvements are identified from security tests and exercises, including those done in coordination with suppliers and relevant third parties | Improvement processes are run by the organization outside Moodle™. |
| **ID.IM-03** Improvements are identified from execution of operational processes, procedures, and activities | Improvement processes are run by the organization outside Moodle™. |
| **ID.IM-04** Incident response plans and other cybersecurity plans that affect operations are established, communicated, maintained, and improved | Improvement processes are run by the organization outside Moodle™. |

### Protect: Identity Management, Authentication, and Access Control

| Control | Why outside Moodle |
| --- | --- |
| **PR.AA-06** Physical access to assets is managed, monitored, and enforced commensurate with risk | Physical access to servers is managed by whoever hosts Moodle™. |

### Protect: Awareness and Training

| Control | Why outside Moodle |
| --- | --- |
| **PR.AT-01** Personnel are provided with awareness and training so that they possess the knowledge and skills to perform general tasks with cybersecurity risks in mind | Awareness and training programs are organizational. Moodle™ can deliver the training, but the plugin cannot judge the program. |
| **PR.AT-02** Individuals in specialized roles are provided with awareness and training so that they possess the knowledge and skills to perform relevant tasks with cybersecurity risks in mind | Awareness and training programs are organizational. Moodle™ can deliver the training, but the plugin cannot judge the program. |

### Protect: Platform Security

| Control | Why outside Moodle |
| --- | --- |
| **PR.PS-03** Hardware is maintained, replaced, and removed commensurate with risk | Hardware is managed by whoever hosts Moodle™. |
| **PR.PS-05** Installation and execution of unauthorized software are prevented | Software installation on the server is controlled by whoever hosts Moodle™. |
| **PR.PS-06** Secure software development practices are integrated, and their performance is monitored throughout the software development life cycle | Applies to software you develop; the plugin does not review code. |

### Protect: Technology Infrastructure Resilience

| Control | Why outside Moodle |
| --- | --- |
| **PR.IR-01** Networks and environments are protected from unauthorized logical access and usage | Networks and firewalls are managed by whoever hosts Moodle™. |
| **PR.IR-02** The organization's technology assets are protected from environmental threats | Environmental protection of servers is the host's responsibility. |
| **PR.IR-03** Mechanisms are implemented to achieve resilience requirements in normal and adverse situations | Resilience (redundancy, failover) is delogged in the hosting setup. |

### Detect: Continuous Monitoring

| Control | Why outside Moodle |
| --- | --- |
| **DE.CM-01** Networks and network services are monitored to find potentially adverse events | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.CM-02** The physical environment is monitored to find potentially adverse events | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.CM-03** Personnel activity and technology usage are monitored to find potentially adverse events | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.CM-06** External service provider activities and services are monitored to find potentially adverse events | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |

### Detect: Adverse Event Analysis

| Control | Why outside Moodle |
| --- | --- |
| **DE.AE-02** Potentially adverse events are analyzed to better understand associated activities | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.AE-03** Information is correlated from multiple sources | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.AE-04** The estimated impact and scope of adverse events are determined | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.AE-06** Information on adverse events is provided to authorized staff and tools | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.AE-07** Cyber threat intelligence and other contextual information are integrated into the analysis | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |
| **DE.AE-08** Incidents are declared when adverse events meet the defined incident criteria | Monitoring and analysis of adverse events is done with tools and staff outside Moodle™. |

### Respond: Incident Management

| Control | Why outside Moodle |
| --- | --- |
| **RS.MA-01** The incident response plan is executed in coordination with relevant third parties once an incident is declared | Incident response is run by the organization outside Moodle™. |
| **RS.MA-02** Incident reports are triaged and validated | Incident response is run by the organization outside Moodle™. |
| **RS.MA-03** Incidents are categorized and prioritized | Incident response is run by the organization outside Moodle™. |
| **RS.MA-04** Incidents are escalated or elevated as needed | Incident response is run by the organization outside Moodle™. |
| **RS.MA-05** The criteria for initiating incident recovery are applied | Incident response is run by the organization outside Moodle™. |

### Respond: Incident Analysis

| Control | Why outside Moodle |
| --- | --- |
| **RS.AN-03** Analysis is performed to determine what has taken place during an incident and the root cause of the incident | Incident response is run by the organization outside Moodle™. |
| **RS.AN-06** Actions performed during an investigation are recorded, and the records' integrity and provenance are preserved | Incident response is run by the organization outside Moodle™. |
| **RS.AN-07** Incident data and metadata are collected, and their integrity and provenance are preserved | Incident response is run by the organization outside Moodle™. |
| **RS.AN-08** An incident's magnitude is estimated and validated | Incident response is run by the organization outside Moodle™. |

### Respond: Incident Response Reporting and Communication

| Control | Why outside Moodle |
| --- | --- |
| **RS.CO-02** Internal and external stakeholders are notified of incidents | Incident response is run by the organization outside Moodle™. |
| **RS.CO-03** Information is shared with designated internal and external stakeholders | Incident response is run by the organization outside Moodle™. |

### Respond: Incident Mitigation

| Control | Why outside Moodle |
| --- | --- |
| **RS.MI-01** Incidents are contained | Incident response is run by the organization outside Moodle™. |
| **RS.MI-02** Incidents are eradicated | Incident response is run by the organization outside Moodle™. |

### Recover: Incident Recovery Plan Execution

| Control | Why outside Moodle |
| --- | --- |
| **RC.RP-01** The recovery portion of the incident response plan is executed once initiated from the incident response process | Incident recovery is run by the organization outside Moodle™. |
| **RC.RP-02** Recovery actions are selected, scoped, prioritized, and performed | Incident recovery is run by the organization outside Moodle™. |
| **RC.RP-03** The integrity of backups and other restoration assets is verified before using them for restoration | Incident recovery is run by the organization outside Moodle™. |
| **RC.RP-04** Critical mission functions and cybersecurity risk management are considered to establish post-incident operational norms | Incident recovery is run by the organization outside Moodle™. |
| **RC.RP-05** The integrity of restored assets is verified, systems and services are restored, and normal operating status is confirmed | Incident recovery is run by the organization outside Moodle™. |
| **RC.RP-06** The criteria for determining the end of incident recovery are applied, and incident-related documentation is completed | Incident recovery is run by the organization outside Moodle™. |

### Recover: Incident Recovery Communication

| Control | Why outside Moodle |
| --- | --- |
| **RC.CO-03** Recovery activities and progress in restoring operational capabilities are communicated to designated internal and external stakeholders | Incident recovery is run by the organization outside Moodle™. |
| **RC.CO-04** Public updates on incident recovery are shared using approved methods and messaging | Incident recovery is run by the organization outside Moodle™. |

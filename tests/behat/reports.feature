@local @local_chronifycompliance
Feature: Administrators read ready reports from the plugin's own data
  In order to understand how the site is used without slow queries
  As an administrator
  I need reports with headline numbers, a chart, a detail table and exports

  Background:
    Given the following config values are set as admin:
      | config       | value | plugin                   |
      | refreshhours |       | local_chronifycompliance |
      | refreshpace  | 0     | local_chronifycompliance |

  Scenario: Before the first load the report says so
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/reports.php"
    Then I should see "Answers about your learners, courses and site" in the ".lcc-head" "css_element"
    And I should see "The numbers on the tiles appear after the next data refresh."
    When I click on "Active users" "link" in the "[data-region='reports-catalog']" "css_element"
    Then I should see "Active users" in the "[data-region='report-picker']" "css_element"
    And I should see "First load in progress."

  Scenario: Read the Active users report, filter the period and export it
    Given I log in as "admin"
    And I run the scheduled task "\local_chronifycompliance\task\refresh_datasets"
    When I visit "/local/chronifycompliance/reports.php?report=activeusers"
    Then I should see "Active in the last 7 days" in the "[data-region='report-headlines']" "css_element"
    And I should see "Recent completions" in the "[data-region='report-extras']" "css_element"
    And I should see "Engagement distribution" in the "[data-region='report-extras']" "css_element"
    When I click on "7 days" "link" in the "[data-region='report-period']" "css_element"
    Then I should see "7 days" in the "[data-region='report-period'] [aria-current]" "css_element"
    And following "Comma separated values (.csv)" should download between "50" and "100000" bytes
    And following "Microsoft Excel (.xlsx)" should download between "1000" and "1000000" bytes
    And following "Portable Document Format (.pdf)" should download between "1000" and "1000000" bytes
    And I should see "Want to ask your own questions about this data?"

  Scenario Outline: Every report opens with its headlines and its table or extra sections
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And I log in as "admin"
    And I run the scheduled task "\local_chronifycompliance\task\refresh_datasets"
    And I run the scheduled task "\local_chronifycompliance\task\report_summaries"
    When I visit "/local/chronifycompliance/reports.php"
    And I click on "<report>" "link" in the "[data-region='reports-catalog']" "css_element"
    Then I should see "<report>" in the ".lcc-head" "css_element"
    And I should see "<headline>" in the "[data-region='report-headlines']" "css_element"
    And "<detail>" "css_element" should exist

    Examples:
      | report           | headline                         | detail                                           |
      | Active users     | Active in the last 30 days       | [data-region='report-extras']                    |
      | Course progress  | High risk                        | [data-region='report-table'] .reportbuilder-report |
      | User access      | Never logged in                  | [data-region='report-table'] .reportbuilder-report |
      | Course activity  | Courses used                     | [data-region='report-table'] .reportbuilder-report |
      | Completion rates | Completions recorded             | [data-region='report-table'] .reportbuilder-report |
      | Inactive courses | Inactive but visible             | [data-region='report-table'] .reportbuilder-report |
      | Enrolment health | New in the last 30 days          | [data-region='report-table'] .reportbuilder-report |
      | Storage          | Size of all files                | [data-region='report-table'] .reportbuilder-report |
      | Plugin usage     | Installed but unused             | [data-region='report-table'] .reportbuilder-report |
      | SCORM overview   | Learners who failed              | [data-region='report-table'] .reportbuilder-report |
      | Logins           | Most logins in a day             | [data-region='report-table'] .reportbuilder-report |
      | Site load        | Task failures                    | [data-region='report-table'] .reportbuilder-report |

  Scenario: Pin a report, open it from Recently opened and sort the catalog
    Given I log in as "admin"
    And I run the scheduled task "\local_chronifycompliance\task\refresh_datasets"
    And I run the scheduled task "\local_chronifycompliance\task\report_summaries"
    When I visit "/local/chronifycompliance/reports.php"
    Then I should see "Course progress" in the "[data-region='catalog-pinned']" "css_element"
    And I should see "User access" in the "[data-region='catalog-pinned']" "css_element"
    And I should not see "Storage" in the "[data-region='catalog-pinned']" "css_element"
    When I click on "Pin Storage to the top of Reports" "button"
    Then I should see "Storage" in the "[data-region='catalog-pinned']" "css_element"
    When I click on "Storage" "link" in the "[data-region='catalog-pinned']" "css_element"
    Then I should see "Size of all files" in the "[data-region='report-headlines']" "css_element"
    When I click on "Reports" "link" in the ".lcc-breadcrumb" "css_element"
    Then I should see "Storage" in the ".lcc-catalog-recent" "css_element"
    When I click on "A to Z" "link" in the "[data-region='catalog-sort']" "css_element"
    Then I should see "A to Z" in the "[data-region='catalog-sort'] [aria-current]" "css_element"
    And I should see "Accessibility" in the "[data-region='catalog-grid'] [data-region='catalog-tile']:first-child" "css_element"

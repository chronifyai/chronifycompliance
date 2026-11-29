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
    Then I should see "Active users" in the "[data-region='report-list']" "css_element"
    And I should see "First load in progress."

  Scenario: Read the Active users report, filter the period and export it
    Given I log in as "admin"
    And I run the scheduled task "\local_chronifycompliance\task\refresh_datasets"
    When I visit "/local/chronifycompliance/reports.php?report=activeusers"
    Then I should see "Active in the last 7 days" in the "[data-region='report-headlines']" "css_element"
    And I should see "Failed logins" in the "[data-region='report-table']" "css_element"
    When I set the field "Period" to "Last 7 days"
    And I press "Apply"
    Then the field "Period" matches value "Last 7 days"
    And I set the field "Download table data as" to "Comma separated values (.csv)"
    And I press "Download"
    And I visit "/local/chronifycompliance/reports.php?report=activeusers"
    And I set the field "Download table data as" to "Portable Document Format (.pdf)"
    And I press "Download"

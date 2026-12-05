@local @local_chronifycompliance
Feature: Administrators follow learners' progress and save filters as templates
  In order to see who is likely to stall in which course
  As an administrator
  I need the Course progress report with profile field filters and my own filter templates

  Background:
    Given the following config values are set as admin:
      | config       | value | plugin                   |
      | refreshhours |       | local_chronifycompliance |
      | refreshpace  | 0     | local_chronifycompliance |
    And the following "courses" exist:
      | fullname        | shortname | enablecompletion |
      | Safeguarding    | SAFE      | 1                |
      | Fire safety     | FIRE      | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                 | city   |
      | anna     | Anna      | Becker   | anna@example.com      | Berlin |
      | ben      | Ben       | Adler    | ben@example.com       | Lyon   |
    And the following "course enrolments" exist:
      | user | course | role    |
      | anna | SAFE   | student |
      | ben  | SAFE   | student |
      | ben  | FIRE   | student |
    And I log in as "admin"
    And I run the scheduled task "\local_chronifycompliance\task\refresh_datasets"

  Scenario: Filter by a profile field, save the filters as a template, apply and delete it
    When I visit "/local/chronifycompliance/reports.php?report=courseprogress"
    Then I should see "3" in the "[data-region='report-headlines']" "css_element"
    And I should see "Anna Becker" in the "[data-region='report-table']" "css_element"
    And I should see "No templates yet."
    When I set the field "addfield" to "City/town"
    And I press "Add"
    And I set the field "City/town" to "Lyon"
    And I press "Run report"
    Then I should see "Ben Adler" in the "[data-region='report-table']" "css_element"
    And I should not see "Anna Becker" in the "[data-region='report-table']" "css_element"
    And I should see "Lyon" in the "[data-region='report-table']" "css_element"
    When I set the field "Template name" to "Lyon learners"
    And I press "Save template"
    Then I should see "Template saved."
    And I should see "Lyon learners" in the ".lcc-template.is-active" "css_element"
    When I visit "/local/chronifycompliance/reports.php?report=courseprogress"
    Then I should see "Anna Becker" in the "[data-region='report-table']" "css_element"
    When I click on "Lyon learners" "link" in the "[data-region='templates']" "css_element"
    Then I should not see "Anna Becker" in the "[data-region='report-table']" "css_element"
    When I click on "Delete template Lyon learners" "button"
    Then I should see "Delete the template Lyon learners?"
    When I press "Continue"
    Then I should see "Template deleted."
    And I should see "No templates yet."

  Scenario: Search and course filters, and the risk score
    When I visit "/local/chronifycompliance/reports.php?report=courseprogress"
    And I set the field "Search" to "ben"
    And I set the field "Courses" to "Fire safety"
    And I press "Run report"
    Then I should see "1" in the "[data-region='report-headlines']" "css_element"
    And I should see "Ben Adler" in the "[data-region='report-table']" "css_element"
    And I should see "Low" in the "[data-region='report-table']" "css_element"
    And following "Microsoft Excel (.xlsx)" should download between "1000" and "1000000" bytes

  Scenario: User access shows who is at risk and filters by status
    When I visit "/local/chronifycompliance/reports.php?report=useraccess"
    Then I should see "Never logged in" in the "[data-region='report-table']" "css_element"
    And I should see "At risk" in the "[data-region='report-table']" "css_element"
    When I set the field "Status" to "Not at risk"
    And I press "Run report"
    Then I should see "Admin User" in the "[data-region='report-table']" "css_element"
    And I should not see "Anna Becker" in the "[data-region='report-table']" "css_element"

  @javascript
  Scenario: Save as template keeps filters changed in the bar without running the report
    When I visit "/local/chronifycompliance/reports.php?report=useraccess"
    And I set the field "Search" to "ben"
    And I set the field "Status" to "At risk"
    And I click on "Save as template" "text" in the "[data-region='save-template']" "css_element"
    Then I should see "ben" in the ".modal .lcc-template-saved" "css_element"
    And I should see "At risk" in the ".modal .lcc-template-saved" "css_element"
    When I set the field "Template name" to "Ben at risk"
    And I click on "Save template" "button" in the ".modal-footer" "css_element"
    Then I should see "Template saved."
    And the field "Search" matches value "ben"
    When I visit "/local/chronifycompliance/reports.php?report=useraccess"
    And I click on "Ben at risk" "link" in the "[data-region='templates']" "css_element"
    Then the field "Search" matches value "ben"
    And the field "Status" matches value "At risk"

@local @local_chronifycompliance
Feature: Each section opens on its own dashboard with tabs to its pages
  In order to see one area of my Moodle at a time
  As an administrator
  I need a dashboard per section and tabs to the pages inside it

  Scenario: Move between the Completion dashboard and its pages
    Given the Chronify.Compliance demo course "nopassgrade" exists
    When I am on the "local_chronifycompliance > Completion dashboard" page logged in as "admin"
    Then I should see "Completion / 100" in the "[data-region='score']" "css_element"
    And I should see "Fix 1 completion critical"
    And I should see "Courses" in the "[data-region='section-tabs']" "css_element"
    When I click on "Courses" "link" in the "[data-region='section-tabs']" "css_element"
    Then I should see "Demo: Pass grade missing" in the "reportbuilder-table" "table"
    When I click on "Dashboard" "link" in the ".lcc-side" "css_element"
    Then I should see "Do these first"

  Scenario: Move between the Security and Compliance dashboard and its pages
    Given the Chronify.Compliance demo course "nopassgrade" exists
    And I log in as "admin"
    When I am on the "local_chronifycompliance > Security dashboard" page
    Then I should see "Security and site / 100"
    When I click on "Security checks" "link" in the "[data-region='section-tabs']" "css_element"
    Then I should see "Check again"
    When I click on "Frameworks" "link" in the ".lcc-side" "css_element"
    Then "[data-region='frameworks-view']" "css_element" should exist

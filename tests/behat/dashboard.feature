@local @local_chronifycompliance @javascript
Feature: Administrators see the health of their site on the main dashboard
  In order to know how healthy my Moodle is and what to do first
  As an administrator
  I need one score, a panel per section and the top actions

  Scenario: See the score, the sections and fix the top action
    Given the Chronify.Compliance demo course "nopassgrade" exists
    When I am on the "local_chronifycompliance > Dashboard" page logged in as "admin"
    Then I should see "Healthy" in the "[data-region='score']" "css_element"
    And I should see "1 course stops learners from completing" in the "[data-panel='completion']" "css_element"
    And I should see "requires a passing grade" in the "[data-region='top-actions']" "css_element"
    And I should see "Completion" in the "[data-region='top-actions'] .lcc-tag" "css_element"
    When I click on "Preview fix" "button" in the "[data-region='top-actions']" "css_element"
    And I click on "Apply fix" "button" in the "Preview fix" "dialogue"
    Then "[data-region='undo-toast']" "css_element" should be visible
    And I should not see "requires a passing grade" in the "[data-region='top-actions']" "css_element"

  Scenario: Fix all completion criticals from the Completion dashboard
    Given the Chronify.Compliance demo course "nopassgrade" exists
    When I am on the "local_chronifycompliance > Completion dashboard" page logged in as "admin"
    Then I should see "1 critical" in the "[data-pack='completion']" "css_element"
    And the "aria-haspopup" attribute of "Fix 1 completion critical" "button" should contain "dialog"

  Scenario: Paused scans and the panels link to the sections
    Given the following config values are set as admin:
      | config | value | plugin                   |
      | paused | 1     | local_chronifycompliance |
    And the Chronify.Compliance demo course "nopassgrade" exists
    When I am on the "local_chronifycompliance > Dashboard" page logged in as "admin"
    Then I should see "Scans are paused"
    When I click on "Open Completion" "link" in the "[data-panel='completion']" "css_element"
    And I click on "[data-pack='completion']" "css_element"
    Then I should see "Demo: Pass grade missing" in the "reportbuilder-table" "table"

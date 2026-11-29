@local @local_chronifycompliance @javascript
Feature: Fix it for me and Fix all criticals show where the expert service will be, and send nothing yet
  In order to know that expert help is coming
  As an administrator
  I need the buttons in their places, reachable with the keyboard, saying they are not available yet

  Background:
    Given the following config values are set as admin:
      | config               | value | plugin                   |
      | enabled_coresecurity | 0     | local_chronifycompliance |
    And the Chronify.Compliance demo site problem "exposedfiles" exists

  Scenario: Fix all criticals says it is coming and stays on the page
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/index.php"
    Then "Fix all criticals" "button" should exist in the "[data-region='top-actions']" "css_element"
    And the "aria-disabled" attribute of "Fix all criticals" "button" should contain "true"
    When I click on "Fix all criticals" "button"
    Then I should see "Coming soon: Sebale experts will apply these fixes for you." in the "[data-region='top-actions']" "css_element"
    And I should see "Top" in the "[data-region='top-actions']" "css_element"

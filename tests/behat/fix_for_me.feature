@local @local_chronifycompliance @javascript
Feature: Fix all criticals asks the experts about every critical problem
  In order to get help with all critical problems at once
  As an administrator
  I need an email to the experts that lists them, which I read and send myself

  Background:
    Given the following config values are set as admin:
      | config               | value | plugin                   |
      | enabled_coresecurity | 0     | local_chronifycompliance |
    And the Chronify.Compliance demo site problem "exposedfiles" exists

  Scenario: Fix all criticals opens Ask an expert with the critical problems ticked
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/index.php"
    Then "Fix all criticals" "button" should exist in the "[data-region='score']" "css_element"
    When I click on "Fix all criticals" "button"
    Then I should see "Ask ChronifyAI Experts to fix this" in the ".lcc-drawer" "css_element"
    And the field with xpath "//div[contains(@class,'lcc-drawer')]//input[@data-fh-problem]" matches value "1"
    And I should see "hello@chronifyai.com" in the ".lcc-drawer" "css_element"

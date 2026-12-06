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

  Scenario: Fix all criticals is one button on each section's dashboard, both to ChronifyAI Experts
    Given the Chronify.Compliance demo course "nocriteria" exists
    And I log in as "admin"
    When I visit "/local/chronifycompliance/completion.php"
    Then "button[data-team='chronify']" "css_element" should exist in the "[data-region='score']" "css_element"
    And "button[data-team='kanonik']" "css_element" should not exist
    When I visit "/local/chronifycompliance/security.php"
    Then I should see "security critical" in the "[data-region='score']" "css_element"
    And "button[data-team='kanonik']" "css_element" should not exist
    When I click on "[data-region='score'] button[data-team='chronify']" "css_element"
    Then I should see "Ask ChronifyAI Experts to fix the critical problems" in the ".lcc-drawer" "css_element"
    And the field with xpath "//div[contains(@class,'lcc-drawer')]//input[@data-fh-problem]" matches value "1"
    And I should see "hello@chronifyai.com" in the ".lcc-drawer" "css_element"
    And I should see "critical security and site problems" in the ".lcc-drawer" "css_element"

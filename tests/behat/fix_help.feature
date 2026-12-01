@local @local_chronifycompliance @javascript
Feature: Fix it for me opens a guided fix and Ask an expert
  In order to fix a problem the plugin cannot fix by itself
  As a site administrator
  I need steps for that problem, a check that confirms it worked, and an email to the experts that I send myself

  Scenario: Guided fix and Ask an expert for a SCORM package that sends no status
    Given the Chronify.Compliance demo course "scormnostatus" exists
    When I am on the "cd-demo-scormnostatus" "local_chronifycompliance > Course report" page logged in as "admin"
    And I click on "Fix it for me" "button" in the "//div[@data-region='finding'][contains(., 'SCORM package sends no status')]" "xpath_element"
    Then I should see "Guided fix" in the ".lcc-drawer" "css_element"
    And I should see "Reply within 24 hours" in the ".lcc-drawer" "css_element"
    When I click on "Show me how" "button" in the ".lcc-drawer" "css_element"
    Then I should see "Turn on reporting to Moodle™" in the ".lcc-drawer" "css_element"
    And I should see "Upload the new package" in the ".lcc-drawer" "css_element"
    When I click on "Check again" "button" in the ".lcc-drawer .modal-footer" "css_element"
    Then I should see "The problem is still there." in the ".lcc-drawer" "css_element"
    When I click on "Ask an expert" "button" in the ".lcc-drawer .modal-footer" "css_element"
    Then I should see "To: ChronifyAI Experts <hello@chronifyai.com>" in the ".lcc-drawer" "css_element"
    And I should see "found by Chronify.Compliance:" in the ".lcc-drawer" "css_element"
    And I should see "The plugin sends nothing." in the ".lcc-drawer" "css_element"

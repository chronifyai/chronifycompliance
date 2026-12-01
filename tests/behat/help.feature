@local @local_chronifycompliance
Feature: Help explains every screen and downloads as a PDF
  In order to understand what the plugin shows and what to do with it
  As a site administrator
  I need a Help page with every screen, a Help link on each screen, and the same Help as a PDF

  Scenario: Open Help from a screen, read a section and download the PDF
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/index.php"
    And I click on "[data-region='help-link']" "css_element"
    Then I should see "How Chronify.Compliance works"
    And I should see "Overview and health score" in the "[data-region='help']" "css_element"
    And I should see "Every check, A to Z" in the "[data-region='help']" "css_element"
    And I should see "Cron not running" in the "[data-region='help-checks']" "css_element"
    And I should see "is a trademark of Moodle Pty Ltd." in the ".lcc-help-trademark" "css_element"
    And "Help" "link" should exist in the ".lcc-side" "css_element"
    And following "Download as PDF" should download between "50000" and "10000000" bytes

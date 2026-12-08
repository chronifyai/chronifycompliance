@local @local_chronifycompliance
Feature: Site administrators learn once that time spent is measured
  In order to know that the plugin measures active time
  As an administrator
  I need a message the first time I open the plugin, which I can close

  Scenario: The first visit message shows once and closes with Got it
    Given the following config values are set as admin:
      | timetracking    | 1 | local_chronifycompliance |
      | behattimenotice | 1 | local_chronifycompliance |
    When I am on the "local_chronifycompliance > Reports" page logged in as "admin"
    Then I should see "Time spent is now measured"
    And I should see "Time tracking settings" in the "[data-region='time-notice']" "css_element"
    When I press "Got it"
    Then I should not see "Time spent is now measured"
    And I am on the "local_chronifycompliance > Data processing" page
    And I should not see "Time spent is now measured"

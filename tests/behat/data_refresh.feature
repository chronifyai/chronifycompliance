@local @local_chronifycompliance
Feature: Administrators see how fresh each dataset is and refresh, cancel or pause the data layer
  In order to trust the numbers on reports
  As an administrator
  I need to see every dataset's state and control its refreshes

  Background:
    Given the following config values are set as admin:
      | config      | value | plugin                   |
      | refreshpace | 0     | local_chronifycompliance |

  Scenario: Refresh a dataset now, then see it loaded
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/data.php"
    Then I should see "Not loaded yet" in the "[data-dataset='tasks']" "css_element"
    And I should see "Refresh settings" in the "[data-region='refresh-settings']" "css_element"
    When I click on "Refresh" "button" in the "[data-dataset='tasks']" "css_element"
    Then I should see "refresh queued"
    And I should see "Waiting for cron" in the "[data-dataset='tasks']" "css_element"
    When I run all adhoc tasks
    And I visit "/local/chronifycompliance/data.php"
    Then I should see "OK" in the "[data-dataset='tasks']" "css_element"

  Scenario: Cancel a refresh that waits for cron
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/data.php"
    And I click on "Refresh" "button" in the "[data-dataset='enrolments']" "css_element"
    And I click on "Cancel" "button" in the "[data-dataset='enrolments']" "css_element"
    Then I should see "refresh cancelled"
    And I should see "Not loaded yet" in the "[data-dataset='enrolments']" "css_element"

  Scenario: Refresh all, pause everything and resume
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/data.php"
    And I press "Refresh all now"
    Then I should see "Every dataset is queued"
    And I should see "Waiting for cron" in the "[data-dataset='storage']" "css_element"
    When I press "Pause all"
    Then I should see "Scans and refreshes are paused." in the "[data-region='data-paused']" "css_element"
    When I run all adhoc tasks
    And I visit "/local/chronifycompliance/data.php"
    Then I should not see "OK" in the "[data-dataset='storage']" "css_element"
    When I press "Resume"
    Then I should not see "Scans and refreshes are paused." in the "[data-region='data-view']" "css_element"

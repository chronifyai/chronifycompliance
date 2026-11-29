@local @local_chronifycompliance @javascript @accessibility
Feature: Every Chronify.Compliance screen is accessible and fits a phone
  In order to use the plugin with a keyboard, a screen reader or a phone
  As an administrator
  I need every screen to meet WCAG 2.1 AA and fit a 360 px wide screen

  Background:
    Given the Chronify.Compliance demo course "scormstatusmismatch" exists
    And the following config values are set as admin:
      | config               | value | plugin                   |
      | refreshhours         |       | local_chronifycompliance |
      | refreshpace          | 0     | local_chronifycompliance |
      | enabled_coresecurity | 0     | local_chronifycompliance |

  Scenario Outline: A site screen meets accessibility standards on a phone
    Given I change viewport size to "360x740"
    When I am on the "local_chronifycompliance > <page>" page logged in as "admin"
    Then the page should meet accessibility standards
    And the Chronify.Compliance page should fit the screen width

    Examples:
      | page             |
      | Setup            |
      | Dashboard        |
      | Completion       |
      | Security         |
      | Frameworks       |
      | Reports          |
      | Data and refresh |

  Scenario Outline: A course screen meets accessibility standards on a phone
    Given I change viewport size to "360x740"
    When I am on the "cd-demo-scormstatusmismatch" "local_chronifycompliance > <page>" page logged in as "admin"
    Then the page should meet accessibility standards
    And the Chronify.Compliance page should fit the screen width

    Examples:
      | page               |
      | Course report      |
      | Learner diagnostic |

  Scenario: The SCORM panel meets accessibility standards on a phone
    Given I change viewport size to "360x740"
    And I am on the "cd-demo-scormstatusmismatch" "local_chronifycompliance > Course report" page logged in as "admin"
    When I click on "More" "button" in the "//div[@data-region='finding'][contains(., 'SCORM settings cannot be met')]" "xpath_element"
    And I click on "SCORM analysis" "link"
    Then I should see "Recommended settings"
    And the page should meet accessibility standards
    And the Chronify.Compliance page should fit the screen width

  Scenario: The Security filters work with the keyboard alone
    Given the Chronify.Compliance demo site problem "webservices" exists
    And the Chronify.Compliance demo site problem "adminmfa" exists
    And I am on the "local_chronifycompliance > Security" page logged in as "admin"
    And I should see "Web services are on, but nothing uses them"
    When I set the focus on the "[data-filter='critical']" "css_element"
    And I press the enter key
    Then I should not see "Web services are on, but nothing uses them"
    And the "aria-current" attribute of "[data-filter='critical']" "css_element" should contain "true"

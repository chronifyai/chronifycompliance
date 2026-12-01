@local @local_chronifycompliance
Feature: Administrators see how their Moodle measures up against the frameworks they chose
  In order to prepare for an audit
  As an administrator
  I need each control of my frameworks with its status and the checks behind it

  Background:
    Given the following config values are set as admin:
      | config               | value         | plugin                   |
      | enabled_coresecurity | 0             | local_chronifycompliance |
      | frameworks           | nistcsf2,gdpr | local_chronifycompliance |
    And the Chronify.Compliance demo site problem "passwordstrength" exists

  Scenario: Read the controls of a framework and follow the evidence
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/security.php"
    And I click on "Frameworks" "link" in the "[data-region='security-view'] .nav-tabs" "css_element"
    Then I should see "NIST CSF 2.0" in the "[data-region='framework-tabs']" "css_element"
    And I should see "GDPR" in the "[data-region='framework-tabs']" "css_element"
    And I should not see "FERPA" in the "[data-region='framework-tabs']" "css_element"
    And I should see "It is not a statement that your organization is compliant." in the "[data-region='framework-scope']" "css_element"
    And I should see "problem found" in the "[data-control='PR.AA-03']" "css_element"
    And I should not see "Controls outside"
    And I should see "is one part of your compliance" in the "[data-region='invitation']" "css_element"
    And following "Export evidence (PDF)" should download between "20000" and "2000000" bytes
    And following "Export CSV" should download between "5000" and "500000" bytes
    When I click on "Weak password policy" "link" in the "[data-control='PR.AA-03']" "css_element"
    Then I should see "Passwords can be as short as 6 characters"

  Scenario: Switch framework and change the chosen frameworks
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/frameworks.php"
    And I click on "GDPR" "link" in the "[data-region='framework-tabs']" "css_element"
    Then I should see "Art. 32" in the "[data-region='framework-controls']" "css_element"
    When I click on "Choose frameworks" "link" in the "[data-region='frameworks-view'] .lcc-toolbar" "css_element"
    And I set the field "GDPR" to "0"
    And I set the field "FERPA" to "1"
    And I press "Save changes"
    Then I should see "FERPA" in the "[data-region='framework-tabs']" "css_element"
    And I should not see "GDPR" in the "[data-region='framework-tabs']" "css_element"

  Scenario: No framework chosen
    Given the following config values are set as admin:
      | config     | value | plugin                   |
      | frameworks | ,     | local_chronifycompliance |
    And I log in as "admin"
    When I visit "/local/chronifycompliance/frameworks.php"
    Then I should see "No framework is chosen yet."

  @javascript
  Scenario: Ask Kanonik Experts to help close a control that is not met
    Given I log in as "admin"
    When I visit "/local/chronifycompliance/frameworks.php"
    And I click on "Ask an expert" "button" in the "[data-control='PR.AA-03']" "css_element"
    Then I should see "Ask Kanonik Experts to help close PR" in the ".lcc-drawer" "css_element"
    And I should see "To: Kanonik Experts <hello@kanonik.ai>" in the ".lcc-drawer" "css_element"
    And I should see "Control: PR.AA-03" in the ".lcc-drawer" "css_element"
    And I should see "please help close this gap" in the ".lcc-drawer" "css_element"

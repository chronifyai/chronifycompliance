@local @local_chronifycompliance @javascript
Feature: Teachers fix and ignore completion problems in the course report
  In order to make sure learners can complete my course
  As a teacher
  I need to see completion problems, fix them with a preview, undo fixes and ignore findings

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
    And the Chronify.Compliance demo course "nopassgrade" exists
    And the Chronify.Compliance demo course "weakcondition" exists
    And the following "course enrolments" exist:
      | user     | course                | role           |
      | teacher1 | cd-demo-nopassgrade   | editingteacher |
      | teacher1 | cd-demo-weakcondition | editingteacher |
    And the following "permission overrides" exist:
      | capability                         | permission | role           | contextlevel | reference           |
      | local/chronifycompliance:applyfix    | Allow      | editingteacher | Course       | cd-demo-nopassgrade |
      | local/chronifycompliance:viewcoursereport | Allow | editingteacher | System       |                     |
      | local/chronifycompliance:ignorefinding    | Allow | editingteacher | System       |                     |

  Scenario: Preview, apply and undo a fix from the toast
    Given I am on the "cd-demo-nopassgrade" "local_chronifycompliance > Course report" page logged in as "teacher1"
    Then I should see "Pass grade missing"
    When I press "Preview fix"
    And I set the field "Grade to pass" to "60"
    And I click on "Update preview" "button" in the "Preview fix" "dialogue"
    Then I should see "60.00" in the "Preview fix" "dialogue"
    When I click on "Apply fix" "button" in the "Preview fix" "dialogue"
    Then I should see "No open problems."
    And "[data-region='undo-toast']" "css_element" should be visible
    When I click on "Undo fix" "button" in the "[data-region='undo-toast']" "css_element"
    Then I should see "Pass grade missing"
    And "[data-region='undo-toast']" "css_element" should not exist

  Scenario: Undo a fix later from the fixed list
    Given I am on the "cd-demo-nopassgrade" "local_chronifycompliance > Course report" page logged in as "teacher1"
    When I press "Preview fix"
    And I click on "Apply fix" "button" in the "Preview fix" "dialogue"
    Then I should see "No open problems."
    When I click on "[data-action='cc-toast-close']" "css_element"
    And I click on "Fixed (1)" "link"
    And I press "Undo fix"
    And I click on "Undo fix" "button" in the "Undo fix" "dialogue"
    Then I should see "Undone" in the "[data-region='fix-history']" "css_element"
    And "Undo fix" "button" should not exist in the "[data-region='fix-history']" "css_element"
    When I click on "Problems (1)" "link"
    Then I should see "Pass grade missing"
    And I should see "Preview fix"

  Scenario: Ignore a finding and reopen it
    Given I am on the "cd-demo-weakcondition" "local_chronifycompliance > Course report" page logged in as "teacher1"
    Then I should see "Weak completion condition"
    And I should not see "Preview fix"
    When I click on "More" "button" in the "Weak completion condition" "local_chronifycompliance > Finding"
    And I click on "Ignore" "link" in the "Weak completion condition" "local_chronifycompliance > Finding"
    And I set the field "Why is this not a problem?" to "Reading is enough for this page"
    And I click on "Ignore" "button" in the "Ignore" "dialogue"
    Then I should see "No open problems."
    And I should see "Ignored (1)"
    When I click on "Ignored (1)" "link"
    Then I should see "Ignored: Reading is enough for this page"
    When I press "Reopen"
    Then I should see "Weak completion condition"

  Scenario: Only teachers get the course report link
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course              | role    |
      | student1 | cd-demo-nopassgrade | student |
    When I am on the "cd-demo-nopassgrade" "Course" page logged in as "student1"
    Then "Completion health" "link" should not exist
    And I log out
    And I am on the "cd-demo-nopassgrade" "Course" page logged in as "teacher1"
    And I navigate to "Completion health" in current page administration
    And I should see "What to do next, most urgent first"
    And I click on "Health" "link" in the "[role=tablist]" "css_element"
    And I should see "Pass grade missing"

  Scenario: Teachers who may not apply fixes see where to set things up instead
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher2 | Tina      | Teacher  |
    And the following "course enrolments" exist:
      | user     | course              | role    |
      | teacher2 | cd-demo-nopassgrade | teacher |
    And the following "permission overrides" exist:
      | capability                                | permission | role    | contextlevel | reference |
      | local/chronifycompliance:viewcoursereport | Allow      | teacher | System       |           |
      | local/chronifycompliance:ignorefinding    | Allow      | teacher | System       |           |
    When I am on the "cd-demo-nopassgrade" "local_chronifycompliance > Course report" page logged in as "teacher2"
    Then I should see "Pass grade missing"
    And I should not see "Preview fix"
    And I should see "Set up" in the "Pass grade missing" "local_chronifycompliance > Finding"
    When I click on "More" "button" in the "Pass grade missing" "local_chronifycompliance > Finding"
    And I click on "Details" "link" in the "Pass grade missing" "local_chronifycompliance > Finding"
    Then I should see "A passing grade is required, but no pass grade is set." in the "Pass grade missing" "local_chronifycompliance > Finding"
    When I click on "Fixed (0)" "link"
    Then I should see "No fixes were applied in this course yet."

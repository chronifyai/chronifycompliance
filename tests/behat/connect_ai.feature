@local @local_chronifycompliance
Feature: Site administrators connect AI and see what was sent
  In order to let Chronify answer questions with AI
  As an administrator
  I need to connect AI, keep it off until I am ready, and see every request

  Scenario: AI stays off until a key is given and it is turned on
    Given I am on the "local_chronifycompliance > Connect AI" page logged in as "admin"
    Then I should see "Nothing leaves your site until you turn AI on."
    And I should see "Connect AI" in the "nav.lcc-ai-tabs" "css_element"
    When I press "Save and turn on AI"
    Then I should see "Add a key, or choose a Moodle™ AI provider, before turning AI on."
    And I should see "Nothing leaves your site until you turn AI on."
    When I set the field "aiapikey" to "sk-behat-key"
    And I press "Save and turn on AI"
    Then I should see "AI is on. Chronify can answer questions now."
    And I should see "A key is stored. Leave this empty to keep it."
    And I should not see "sk-behat-key"
    When I press "Turn off AI"
    Then I should see "AI is off. Nothing is sent."

  Scenario: What was sent starts empty
    Given I am on the "local_chronifycompliance > Connect AI" page logged in as "admin"
    When I follow "What was sent"
    Then I should see "Nothing was sent yet."
    And I should see "Tokens this month"

@mod @mod_choicegroup
Feature: Choose groups and manage responses in a group choice activity
  In order to organise students in groups
  As a student or a teacher
  I need to choose groups and manage the responses of a group choice activity

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Vinnie    | Student1 | student1@example.com |
      | teacher1 | Darrell   | Teacher1 | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "groups" exist:
      | name        | course | idnumber |
      | Group Alpha | C1     | C1G1     |
      | Group Bravo | C1     | C1G2     |

  Scenario: A student chooses a group in single choice mode
    Given the following "activities" exist:
      | activity    | name           | intro                      | course | idnumber     | groups    |
      | choicegroup | Group choice 1 | Group choice 1 for testing | C1     | choicegroup1 | C1G1,C1G2 |
    When I am on the "Group choice 1" "choicegroup activity" page logged in as student1
    And I set the field "Group Alpha" to "1"
    And I press "Save my choice"
    Then I should see "Group Alpha" in the "#yourselection" "css_element"
    And I should not see "Group Bravo" in the "#yourselection" "css_element"

  Scenario: A student cannot change their choice when updates are not allowed
    Given the following "activities" exist:
      | activity    | name           | intro                      | course | idnumber     | groups    | allowupdate |
      | choicegroup | Group choice 1 | Group choice 1 for testing | C1     | choicegroup1 | C1G1,C1G2 | 0           |
    And the following "group members" exist:
      | user     | group |
      | student1 | C1G1  |
    When I am on the "Group choice 1" "choicegroup activity" page logged in as student1
    Then I should see "Group Alpha" in the "#yourselection" "css_element"
    And "Save my choice" "button" should not exist

  Scenario: A student leaves one of their groups in multiple enrolment mode
    Given the following "activities" exist:
      | activity    | name           | intro                      | course | idnumber     | groups    | multipleenrollmentspossible | allowupdate |
      | choicegroup | Group choice 1 | Group choice 1 for testing | C1     | choicegroup1 | C1G1,C1G2 | 1                           | 1           |
    And the following "group members" exist:
      | user     | group |
      | student1 | C1G1  |
      | student1 | C1G2  |
    When I am on the "Group choice 1" "choicegroup activity" page logged in as student1
    And I set the field "Group Bravo" to "0"
    And I press "Save my choice"
    Then I should see "Group Alpha" in the "#yourselection" "css_element"
    And I should not see "Group Bravo" in the "#yourselection" "css_element"

  Scenario: A student cannot change their groups once the activity is closed
    Given the following "activities" exist:
      | activity    | name           | intro                      | course | idnumber     | groups    | multipleenrollmentspossible | allowupdate | timerestrict | timeopen      | timeclose     |
      | choicegroup | Group choice 1 | Group choice 1 for testing | C1     | choicegroup1 | C1G1,C1G2 | 1                           | 1           | 1            | ##-2 days##   | ##yesterday## |
    And the following "group members" exist:
      | user     | group |
      | student1 | C1G1  |
    When I am on the "Group choice 1" "choicegroup activity" page logged in as student1
    Then I should see "Sorry, this activity closed on"
    And "Save my choice" "button" should not exist
    And I should see "Group Alpha" in the "#yourselection" "css_element"

  @javascript
  Scenario: A teacher deletes a student's response from the report
    Given the following "activities" exist:
      | activity    | name           | intro                      | course | idnumber     | groups    |
      | choicegroup | Group choice 1 | Group choice 1 for testing | C1     | choicegroup1 | C1G1,C1G2 |
    And the following "group members" exist:
      | user     | group |
      | student1 | C1G1  |
    When I am on the "Group choice 1" "mod_choicegroup > report" page logged in as teacher1
    And I should see "Vinnie Student1"
    And I click on "input[name='grpsmemberid[]']" "css_element"
    And I set the field "action" to "Delete"
    Then I should not see "Vinnie Student1"
    And I am on the "Group choice 1" "choicegroup activity" page logged in as student1
    And "#yourselection" "css_element" should not exist

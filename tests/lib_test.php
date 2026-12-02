<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_choicegroup;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/choicegroup/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

#[CoversFunction('choicegroup_user_submit_response')]
#[CoversFunction('choicegroup_delete_responses')]
#[CoversFunction('choicegroup_get_option_groupids')]
#[CoversFunction('choicegroup_get_user_answer')]
#[CoversFunction('choicegroup_get_groups')]
#[CoversFunction('choicegroup_require_choice_editable')]
/**
 * Unit tests for mod_choicegroup lib.php.
 *
 * @package    mod_choicegroup
 * @category   test
 * @copyright  2026 Université de Lausanne
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers ::choicegroup_user_submit_response
 * @covers ::choicegroup_delete_responses
 * @covers ::choicegroup_get_option_groupids
 * @covers ::choicegroup_get_user_answer
 * @covers ::choicegroup_get_groups
 * @covers ::choicegroup_require_choice_editable
 */
final class lib_test extends \advanced_testcase {
    /**
     * Reset the database and the plugin request cache before each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        choicegroup_reset_request_cache();
    }

    /**
     * Create a choicegroup instance offering the given groups.
     *
     * @param \stdClass $course
     * @param array $groups Entries accepted by the generator ('groups' field), e.g. "12" or "12:1".
     * @param array $params Other instance fields.
     * @return array [choicegroup as loaded by choicegroup_get_choicegroup(), cm]
     */
    private function create_choicegroup(\stdClass $course, array $groups, array $params = []): array {
        $record = array_merge(['course' => $course->id, 'groups' => implode(',', $groups)], $params);
        $instance = $this->getDataGenerator()->create_module('choicegroup', $record);
        $cm = get_coursemodule_from_instance('choicegroup', $instance->id, $course->id, false, MUST_EXIST);

        return [choicegroup_get_choicegroup($instance->id), $cm];
    }

    /**
     * Get the option id of a group in a choicegroup instance.
     *
     * @param \stdClass $choicegroup
     * @param int $groupid
     * @return int
     */
    private function get_option_id(\stdClass $choicegroup, int $groupid): int {
        global $DB;

        return (int)$DB->get_field(
            'choicegroup_options',
            'id',
            ['choicegroupid' => $choicegroup->id, 'groupid' => $groupid],
            MUST_EXIST
        );
    }

    /**
     * Get the groups_members id of a membership.
     *
     * @param int $groupid
     * @param int $userid
     * @return int
     */
    private function get_membership_id(int $groupid, int $userid): int {
        global $DB;

        return (int)$DB->get_field('groups_members', 'id', ['groupid' => $groupid, 'userid' => $userid], MUST_EXIST);
    }

    /**
     * A student can choose a group offered by the activity.
     */
    public function test_submit_response_adds_member(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup, $cm] = $this->create_choicegroup($course, [$group->id]);

        choicegroup_user_submit_response($this->get_option_id($choicegroup, $group->id), $choicegroup, $student->id, $course, $cm);

        $this->assertTrue(groups_is_member($group->id, $student->id));
    }

    /**
     * An option of another activity is rejected and the user is not added to its group.
     */
    public function test_submit_response_rejects_option_of_another_activity(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup1, $cm1] = $this->create_choicegroup($course, [$group1->id]);
        [$choicegroup2] = $this->create_choicegroup($course, [$group2->id]);

        $foreignoptionid = $this->get_option_id($choicegroup2, $group2->id);
        try {
            choicegroup_user_submit_response($foreignoptionid, $choicegroup1, $student->id, $course, $cm1);
            $this->fail('An option of another choicegroup instance must be rejected.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertFalse(groups_is_member($group2->id, $student->id));
        }
    }

    /**
     * A non-existent option id is rejected with an exception (no null dereference).
     */
    public function test_submit_response_rejects_unknown_option(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup, $cm] = $this->create_choicegroup($course, [$group->id]);

        $this->expectException(\dml_missing_record_exception::class);
        choicegroup_user_submit_response(
            $this->get_option_id($choicegroup, $group->id) + 1000,
            $choicegroup,
            $student->id,
            $course,
            $cm
        );
    }

    /**
     * The group limit is enforced.
     */
    public function test_submit_response_respects_group_limit(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student1 = $generator->create_and_enrol($course, 'student');
        $student2 = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup, $cm] = $this->create_choicegroup($course, [$group->id . ':1'], ['limitanswers' => 1]);
        $optionid = $this->get_option_id($choicegroup, $group->id);

        choicegroup_user_submit_response($optionid, $choicegroup, $student1->id, $course, $cm);
        $this->assertTrue(groups_is_member($group->id, $student1->id));

        try {
            choicegroup_user_submit_response($optionid, $choicegroup, $student2->id, $course, $cm);
            $this->fail('The group is full, the second student must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('choicegroupfull', $e->errorcode);
            $this->assertFalse(groups_is_member($group->id, $student2->id));
        }
    }

    /**
     * A membership of a group offered by the activity can be deleted.
     */
    public function test_delete_responses_removes_membership(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup, $cm] = $this->create_choicegroup($course, [$group->id]);
        groups_add_member($group->id, $student->id);

        $result = choicegroup_delete_responses(
            [$this->get_membership_id($group->id, $student->id)],
            $choicegroup,
            $cm,
            $course
        );

        $this->assertTrue($result);
        $this->assertFalse(groups_is_member($group->id, $student->id));
    }

    /**
     * A membership of a group in another course is rejected and kept.
     */
    public function test_delete_responses_rejects_membership_in_another_course(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $victim = $generator->create_and_enrol($othercourse, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $othergroup = $generator->create_group(['courseid' => $othercourse->id]);
        [$choicegroup, $cm] = $this->create_choicegroup($course, [$group->id]);
        groups_add_member($othergroup->id, $victim->id);

        try {
            choicegroup_delete_responses(
                [$this->get_membership_id($othergroup->id, $victim->id)],
                $choicegroup,
                $cm,
                $course
            );
            $this->fail('A membership of a group outside the activity must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
            $this->assertTrue(groups_is_member($othergroup->id, $victim->id));
        }
    }

    /**
     * A request mixing a legitimate and a foreign membership is rejected as a whole: nothing is deleted.
     */
    public function test_delete_responses_is_all_or_nothing(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $victim = $generator->create_and_enrol($course, 'student');
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup1, $cm1] = $this->create_choicegroup($course, [$group1->id]);
        $this->create_choicegroup($course, [$group2->id]);
        groups_add_member($group1->id, $student->id);
        groups_add_member($group2->id, $victim->id);

        try {
            choicegroup_delete_responses(
                [$this->get_membership_id($group1->id, $student->id), $this->get_membership_id($group2->id, $victim->id)],
                $choicegroup1,
                $cm1,
                $course
            );
            $this->fail('The request contains a membership of another activity and must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
            $this->assertTrue(groups_is_member($group1->id, $student->id));
            $this->assertTrue(groups_is_member($group2->id, $victim->id));
        }
    }

    /**
     * Empty requests do nothing.
     */
    public function test_delete_responses_with_empty_ids(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup, $cm] = $this->create_choicegroup($course, [$group->id]);

        $this->assertFalse(choicegroup_delete_responses([], $choicegroup, $cm, $course));
        $this->assertFalse(choicegroup_delete_responses([0, ''], $choicegroup, $cm, $course));
    }

    /**
     * Only the groups of the given instance are returned.
     */
    public function test_get_option_groupids(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $group3 = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup1] = $this->create_choicegroup($course, [$group1->id, $group2->id]);
        [$choicegroup2] = $this->create_choicegroup($course, [$group3->id]);

        $this->assertEqualsCanonicalizing([(int)$group1->id, (int)$group2->id], choicegroup_get_option_groupids($choicegroup1->id));
        $this->assertSame([(int)$group3->id], choicegroup_get_option_groupids($choicegroup2->id));
    }

    /**
     * Groups and answers are cached per instance: several instances in the same request do not mix up.
     */
    public function test_groups_and_answers_are_per_instance(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        [$choicegroup1] = $this->create_choicegroup($course, [$group1->id]);
        [$choicegroup2] = $this->create_choicegroup($course, [$group2->id]);
        groups_add_member($group1->id, $student->id);

        $this->assertSame([(int)$group1->id], array_map('intval', array_keys(choicegroup_get_groups($choicegroup1))));
        $this->assertSame([(int)$group2->id], array_map('intval', array_keys(choicegroup_get_groups($choicegroup2))));

        $answer = choicegroup_get_user_answer($choicegroup1, $student->id);
        $this->assertNotFalse($answer);
        $this->assertEquals($group1->id, $answer->id);
        $this->assertFalse(choicegroup_get_user_answer($choicegroup2, $student->id));
    }

    /**
     * Data provider for test_require_choice_editable().
     *
     * @return array
     */
    public static function require_choice_editable_provider(): array {
        $cases = [
            'open, first choice, no update allowed' => [-3600, 3600, 0, false, null],
            'no dates, existing choice, update allowed' => [null, null, 1, true, null],
            'not open yet' => [3600, 7200, 1, false, 'notopenyet'],
            'closed' => [-7200, -3600, 1, false, 'expired'],
            'closed with existing choice' => [-7200, -3600, 1, true, 'expired'],
            'existing choice, update not allowed' => [null, null, 0, true, 'updatenotallowed'],
        ];

        // Each case applies to both modes.
        $data = [];
        foreach ($cases as $name => $case) {
            $data['Single choice: ' . $name] = array_merge($case, [0]);
            $data['Multiple enrolments: ' . $name] = array_merge($case, [1]);
        }

        return $data;
    }

    /**
     * Dates and the "allow update" setting are enforced.
     *
     * @dataProvider require_choice_editable_provider
     * @param int|null $openoffset Opening time relative to now (null: no time restriction).
     * @param int|null $closeoffset Closing time relative to now (null: no time restriction).
     * @param int $allowupdate
     * @param bool $hasanswer Whether the user has already chosen a group.
     * @param string|null $expectederror Expected error code, null if allowed.
     * @param int $multiple Value of multipleenrollmentspossible.
     */
    #[DataProvider('require_choice_editable_provider')]
    public function test_require_choice_editable(
        ?int $openoffset,
        ?int $closeoffset,
        int $allowupdate,
        bool $hasanswer,
        ?string $expectederror,
        int $multiple
    ): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);

        $params = ['allowupdate' => $allowupdate, 'multipleenrollmentspossible' => $multiple];
        if ($openoffset !== null) {
            $params['timerestrict'] = 1;
            $params['timeopen'] = time() + $openoffset;
            $params['timeclose'] = time() + $closeoffset;
        }
        [$choicegroup] = $this->create_choicegroup($course, [$group->id], $params);

        if ($hasanswer) {
            groups_add_member($group->id, $student->id);
        }

        try {
            choicegroup_require_choice_editable($choicegroup, $student->id);
            $this->assertNull($expectederror, 'An exception was expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame($expectederror, $e->errorcode);
        }
    }
}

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

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/choicegroup/lib.php');
require_once($CFG->dirroot . '/mod/choicegroup/classes/external.php');
require_once($CFG->dirroot . '/group/lib.php');

#[CoversClass(\mod_choicegroup_external::class)]
/**
 * Unit tests for the mod_choicegroup web services.
 *
 * @package    mod_choicegroup
 * @category   test
 * @copyright  2026 Université de Lausanne
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_choicegroup_external
 */
final class external_test extends \advanced_testcase {
    /**
     * Reset the database and the plugin request cache before each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        choicegroup_reset_request_cache();
    }

    /**
     * Create a course, a student, a group and a choicegroup instance offering it.
     *
     * @param array $params Instance fields.
     * @return array [course, student, group, choicegroup record, option id]
     */
    private function setup_activity(array $params = []): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $instance = $generator->create_module(
            'choicegroup',
            array_merge(['course' => $course->id, 'groups' => (string)$group->id], $params)
        );
        $optionid = (int)$DB->get_field(
            'choicegroup_options',
            'id',
            ['choicegroupid' => $instance->id, 'groupid' => $group->id],
            MUST_EXIST
        );

        return [$course, $student, $group, $instance, $optionid];
    }

    /**
     * The "expired" error of submit_choicegroup_response shows the closing date.
     */
    public function test_submit_response_expired_message(): void {
        $timeclose = time() - 3600;
        [, $student, , $instance, $optionid] = $this->setup_activity([
            'timerestrict' => 1,
            'timeopen' => time() - 7200,
            'timeclose' => $timeclose,
        ]);
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('expired', 'choicegroup', userdate($timeclose)));
        \mod_choicegroup_external::submit_choicegroup_response(
            $instance->id,
            [['name' => 'responses', 'value' => (string)$optionid]]
        );
    }

    /**
     * The "expired" error of delete_choicegroup_responses shows the closing date.
     */
    public function test_delete_responses_expired_message(): void {
        $timeclose = time() - 3600;
        [, $student, , $instance] = $this->setup_activity([
            'timerestrict' => 1,
            'timeopen' => time() - 7200,
            'timeclose' => $timeclose,
            'allowupdate' => 1,
        ]);
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('expired', 'choicegroup', userdate($timeclose)));
        \mod_choicegroup_external::delete_choicegroup_responses($instance->id);
    }

    /**
     * A student can choose a group through the web service.
     */
    public function test_submit_response(): void {
        [, $student, $group, $instance, $optionid] = $this->setup_activity();
        $this->setUser($student);

        $result = \mod_choicegroup_external::submit_choicegroup_response(
            $instance->id,
            [['name' => 'responses', 'value' => (string)$optionid]]
        );
        $result = \core_external\external_api::clean_returnvalue(
            \mod_choicegroup_external::submit_choicegroup_response_returns(),
            $result
        );

        $this->assertTrue($result['status']);
        $this->assertTrue(groups_is_member($group->id, $student->id));
    }

    /**
     * An option of another activity is rejected by the web service (single choice mode).
     */
    public function test_submit_response_rejects_option_of_another_activity(): void {
        global $DB;

        [$course, $student, , $instance] = $this->setup_activity();
        $othergroup = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $otherinstance = $this->getDataGenerator()->create_module(
            'choicegroup',
            ['course' => $course->id, 'groups' => (string)$othergroup->id]
        );
        $foreignoptionid = (int)$DB->get_field(
            'choicegroup_options',
            'id',
            ['choicegroupid' => $otherinstance->id, 'groupid' => $othergroup->id],
            MUST_EXIST
        );
        $this->setUser($student);

        try {
            \mod_choicegroup_external::submit_choicegroup_response(
                $instance->id,
                [['name' => 'responses', 'value' => (string)$foreignoptionid]]
            );
            $this->fail('An option of another choicegroup instance must be rejected.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertFalse(groups_is_member($othergroup->id, $student->id));
        }
    }

    /**
     * A student can delete their own choice through the web service when updates are allowed.
     */
    public function test_delete_responses(): void {
        [, $student, $group, $instance] = $this->setup_activity(['allowupdate' => 1]);
        groups_add_member($group->id, $student->id);
        $this->setUser($student);

        $result = \mod_choicegroup_external::delete_choicegroup_responses($instance->id);
        $result = \core_external\external_api::clean_returnvalue(
            \mod_choicegroup_external::delete_choicegroup_responses_returns(),
            $result
        );

        $this->assertTrue($result['status']);
        $this->assertFalse(groups_is_member($group->id, $student->id));
    }

    /**
     * Deleting a choice is refused when updates are not allowed.
     */
    public function test_delete_responses_update_not_allowed(): void {
        [, $student, $group, $instance] = $this->setup_activity(['allowupdate' => 0]);
        groups_add_member($group->id, $student->id);
        $this->setUser($student);

        try {
            \mod_choicegroup_external::delete_choicegroup_responses($instance->id);
            $this->fail('Deleting a choice must be refused when updates are not allowed.');
        } catch (\moodle_exception $e) {
            $this->assertTrue(groups_is_member($group->id, $student->id));
        }
    }
}

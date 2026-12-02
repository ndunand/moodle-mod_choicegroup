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

/**
 * Group choice data generator class
 *
 * @package    mod_choicegroup
 * @category   test
 * @copyright  2025 Luca Bösch <luca.boesch@bfh.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_choicegroup_generator extends testing_module_generator {
    /**
     * Create a new instance of the Group choice activity.
     *
     * Besides the usual fields, the record accepts 'groups': the groups offered by the activity,
     * as an array or a comma-separated string. Each entry is a group id or a group idnumber
     * (looked up in the activity course), optionally followed by ":<limit>" for the group limit,
     * e.g. "C1G1:2,C1G2".
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        global $DB;

        $record = (object)(array)$record;

        $groupids = [];
        if (!empty($record->groups)) {
            $entries = is_array($record->groups) ? $record->groups : explode(',', $record->groups);
            foreach ($entries as $entry) {
                $parts = explode(':', trim((string)$entry), 2);
                $reference = trim($parts[0]);
                if ($reference === '') {
                    continue;
                }

                if (ctype_digit($reference)) {
                    $groupid = (int)$reference;
                } else {
                    $groupid = (int)$DB->get_field(
                        'groups',
                        'id',
                        ['courseid' => $record->course, 'idnumber' => $reference],
                        MUST_EXIST
                    );
                }

                $groupids[] = $groupid;
                if (isset($parts[1]) && trim($parts[1]) !== '') {
                    $record->{'group_' . $groupid . '_limit'} = (int)trim($parts[1]);
                }
            }
        }
        unset($record->groups);

        if (!isset($record->serializedselectedgroups)) {
            $record->serializedselectedgroups = implode(';', $groupids);
        }

        return parent::create_instance($record, $options);
    }
}

// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Web service calls of Chronify.Compliance.
 *
 * @module     local_chronifycompliance/repository
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';

/**
 * Preview the fix of a finding.
 *
 * @param {Number} findingid
 * @param {Array} params List of {name, value}.
 * @returns {Promise}
 */
export const previewFix = (findingid, params = []) => fetchMany([{
    methodname: 'local_chronifycompliance_preview_fix',
    args: {findingid, params},
}])[0];

/**
 * Apply the fix of a finding.
 *
 * @param {Number} findingid
 * @param {Array} params List of {name, value}.
 * @returns {Promise}
 */
export const applyFix = (findingid, params = []) => fetchMany([{
    methodname: 'local_chronifycompliance_apply_fix',
    args: {findingid, params},
}])[0];

/**
 * Undo a fix.
 *
 * @param {Number} fixlogid
 * @returns {Promise}
 */
export const undoFix = (fixlogid) => fetchMany([{
    methodname: 'local_chronifycompliance_undo_fix',
    args: {fixlogid},
}])[0];

/**
 * Ignore a finding, or reopen it.
 *
 * @param {Number} findingid
 * @param {String} reason
 * @param {Boolean} ignore
 * @returns {Promise}
 */
export const ignoreFinding = (findingid, reason, ignore = true) => fetchMany([{
    methodname: 'local_chronifycompliance_ignore_finding',
    args: {findingid, reason, ignore},
}])[0];

/**
 * Progress of the latest site scan.
 *
 * @returns {Promise}
 */
export const getScanStatus = () => fetchMany([{
    methodname: 'local_chronifycompliance_get_scan_status',
    args: {},
}])[0];

/**
 * Whether a requested check of a course is still waiting.
 *
 * @param {Number} courseid
 * @returns {Promise}
 */
export const getCourseStatus = (courseid) => fetchMany([{
    methodname: 'local_chronifycompliance_get_course_status',
    args: {courseid},
}])[0];

/**
 * Queue a background refresh of a dataset (Refresh now).
 *
 * @param {String} dataset
 * @returns {Promise}
 */
export const requestRefresh = (dataset) => fetchMany([{
    methodname: 'local_chronifycompliance_request_refresh',
    args: {dataset},
}])[0];

/**
 * Combined preview of the one click fixes of many courses.
 *
 * @param {Number[]} courseids
 * @returns {Promise}
 */
export const previewBulkFix = (courseids) => fetchMany([{
    methodname: 'local_chronifycompliance_preview_bulk_fix',
    args: {courseids},
}])[0];

/**
 * Apply the previewed one click fixes.
 *
 * @param {Number[]} courseids
 * @param {Number[]} findingids
 * @returns {Promise}
 */
export const applyBulkFix = (courseids, findingids) => fetchMany([{
    methodname: 'local_chronifycompliance_apply_bulk_fix',
    args: {courseids, findingids},
}])[0];

/**
 * Save the guided fix steps the administrator ticked.
 *
 * @param {Number} findingid
 * @param {String[]} steps
 * @returns {Promise}
 */
export const saveFixProgress = (findingid, steps) => fetchMany([{
    methodname: 'local_chronifycompliance_save_fix_progress',
    args: {findingid, steps},
}])[0];

/**
 * Check again: run the check of one finding now.
 *
 * @param {Number} findingid
 * @returns {Promise}
 */
export const recheckFinding = (findingid) => fetchMany([{
    methodname: 'local_chronifycompliance_recheck_finding',
    args: {findingid},
}])[0];

/**
 * Record that the administrator sent a request to an expert team from their own mail app.
 *
 * @param {Number[]} findingids
 * @param {String} team The team written to (chronify or kanonik); empty for the team of each problem's check.
 * @returns {Promise}
 */
export const recordExpertRequest = (findingids, team = '') => fetchMany([{
    methodname: 'local_chronifycompliance_record_expert_request',
    args: {findingids, team},
}])[0];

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
 * Renewal periods: When can be chosen only while Reset when due is on for the course.
 *
 * @module     local_chronifycompliance/renewals
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Turn When on and off with Reset when due.
 *
 * @param {string} selector The page region.
 */
export const init = (selector) => {
    const region = document.querySelector(selector);
    if (!region) {
        return;
    }
    region.addEventListener('change', (e) => {
        const box = e.target.closest('[data-action="reset"]');
        if (!box) {
            return;
        }
        const when = box.closest('tr').querySelector('.lcc-rn-when');
        if (when) {
            when.disabled = !box.checked;
        }
    });
};

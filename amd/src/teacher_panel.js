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
 * Moves This course this week to the top of the main region, where the theme draws the course content.
 *
 * @module     local_chronifycompliance/teacher_panel
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Place the panel.
 */
export const init = () => {
    const panel = document.querySelector('[data-region="lcc-teacher-panel"]');
    if (!panel) {
        return;
    }
    const main = document.querySelector('#region-main [role="main"], #region-main, [role="main"]');
    if (main) {
        main.prepend(panel);
    }
    panel.hidden = false;
};

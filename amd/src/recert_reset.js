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
 * Course report, Training tab: Reset now counts the learners chosen, or everyone with Choose all.
 *
 * @module     local_chronifycompliance/recert_reset
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/**
 * Keep the count and the button in step with the boxes.
 *
 * @param {string} selector The form.
 */
export const init = (selector) => {
    const form = document.querySelector(selector);
    if (!form) {
        return;
    }
    const total = parseInt(form.dataset.total, 10) || 0;
    const all = form.querySelector('[data-region="ready-all"]');
    const button = form.querySelector('[data-region="ready-button"]');
    const chosen = form.querySelector('[data-region="ready-chosen"]');
    const boxes = () => Array.from(form.querySelectorAll('.lcc-cr-check'));

    const update = async() => {
        const count = all.value === '1' ? total : boxes().filter((b) => b.checked).length;
        button.disabled = count === 0;
        const [label, text] = await Promise.all([
            getString(count === 1 ? 'coursereport:tr:resetnow:one' : 'coursereport:tr:resetnow', 'local_chronifycompliance', count),
            getString('coursereport:tr:chosen', 'local_chronifycompliance', {chosen: count, total: total}),
        ]);
        button.textContent = label;
        if (chosen) {
            chosen.textContent = text;
        }
    };

    form.addEventListener('change', (e) => {
        if (e.target.classList.contains('lcc-cr-check')) {
            all.value = '0';
            update();
        }
    });
    form.addEventListener('click', (e) => {
        if (e.target.closest('[data-action="ready-all"]')) {
            e.preventDefault();
            all.value = '1';
            boxes().forEach((b) => {
                b.checked = true;
            });
            update();
        }
    });
    update();
};

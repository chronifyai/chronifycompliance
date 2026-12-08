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
 * The / key opens Ask from any page: it goes to the Ask field on the page, or to the Overview's.
 *
 * @module     local_chronifycompliance/ask_launch
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Whether the key was pressed while typing somewhere.
 *
 * @param {Element} target
 * @returns {boolean}
 */
const typing = (target) => !!target.closest('input, textarea, select, [contenteditable="true"], [contenteditable=""]');

/**
 * Listen for /.
 *
 * @param {string} url The Overview's Ask field.
 */
export const init = (url) => {
    if (window.lccAskLaunch) {
        return;
    }
    window.lccAskLaunch = true;
    document.addEventListener('keydown', (e) => {
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || typing(e.target)) {
            return;
        }
        e.preventDefault();
        const input = document.querySelector('[data-region="ask-hero"] [data-region="ask-input"]')
            || document.querySelector('[data-region="ask-input"]');
        if (input) {
            input.focus();
            input.select();
        } else {
            window.location.href = url;
        }
    });
    if (window.location.hash === '#ask') {
        const input = document.querySelector('[data-region="ask-hero"] [data-region="ask-input"]')
            || document.querySelector('[data-region="ask-input"]');
        if (input) {
            input.focus();
        }
    }
};

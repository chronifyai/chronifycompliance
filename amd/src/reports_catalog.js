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
 * Reports catalog: search the tiles by name, question and tag.
 *
 * @module     local_chronifycompliance/reports_catalog
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Show only the tiles that contain every word searched for, and hide the dividers and pinned row left empty.
 *
 * @param {HTMLElement} root
 * @param {String} query
 */
const search = (root, query) => {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    let shown = 0;
    root.querySelectorAll('[data-region="catalog-tile"]').forEach((tile) => {
        const text = (tile.dataset.search || '').toLowerCase();
        const match = words.every((word) => text.includes(word));
        tile.hidden = !match;
        shown += match ? 1 : 0;
    });
    root.querySelectorAll('.lcc-catalog-divider, .lcc-catalog-allhead, .lcc-catalog-recent').forEach((el) => {
        el.hidden = words.length > 0;
    });
    const empty = root.querySelector('[data-region="catalog-empty"]');
    if (empty) {
        empty.hidden = shown > 0;
    }
};

/**
 * Start the search box.
 */
export const init = () => {
    const root = document.querySelector('[data-region="reports-catalog"]');
    const input = root ? root.querySelector('[data-region="catalog-search"]') : null;
    if (!input || input.dataset.ready) {
        return;
    }
    input.dataset.ready = '1';
    input.addEventListener('input', () => search(root, input.value));
};

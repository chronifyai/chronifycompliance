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
 * Placeholder chips under a message: a chip puts its token where the cursor is, in the rich text editor when it is
 * there, else in the plain box.
 *
 * @module     local_chronifycompliance/token_chips
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Put a token in the plain box at the cursor.
 *
 * @param {string} id
 * @param {string} token
 */
const plain = (id, token) => {
    const box = document.getElementById(id);
    if (!box) {
        return;
    }
    const start = box.selectionStart ?? box.value.length;
    const end = box.selectionEnd ?? start;
    box.value = box.value.slice(0, start) + token + box.value.slice(end);
    box.focus();
};

export const init = () => {
    document.querySelectorAll('[data-region="nt-tokens"]').forEach((group) => {
        if (group.dataset.ready) {
            return;
        }
        group.dataset.ready = '1';
        group.addEventListener('click', (e) => {
            const chip = e.target.closest('[data-token]');
            if (!chip) {
                return;
            }
            const id = group.dataset.target;
            const token = chip.dataset.token;
            // The site's editor may be TinyMCE or another one: TinyMCE gets the token at its cursor.
            window.require(['editor_tiny/editor'], (tiny) => {
                const editor = tiny.getInstanceForElementId(id);
                if (editor) {
                    editor.insertContent(token);
                    editor.focus();
                } else {
                    plain(id, token);
                }
            }, () => plain(id, token));
        });
    });
};

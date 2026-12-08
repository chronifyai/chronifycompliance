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
 * Find a learner or a course on the Reports page: suggestions as you type, each person with where they stand and each
 * course with its category and learners.
 *
 * @module     local_chronifycompliance/learner_find
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const DELAY = 250;

/**
 * Text as safe HTML.
 *
 * @param {string} text
 * @returns {string}
 */
const esc = (text) => {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
};

/**
 * Start the suggestions.
 *
 * @param {string} selector The form.
 */
export const init = (selector) => {
    const form = document.querySelector(selector);
    if (!form) {
        return;
    }
    const input = form.querySelector('input[type="search"]');
    const list = form.querySelector('[data-region="learner-suggest"]');
    let timer = null;
    let last = '';
    let mode = 'learner';
    form.querySelectorAll('[data-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            mode = button.dataset.mode;
            form.querySelectorAll('[data-mode]').forEach((b) => {
                b.classList.toggle('is-active', b === button);
                b.setAttribute('aria-pressed', b === button ? 'true' : 'false');
            });
            form.action = form.dataset[mode + 'Action'];
            input.dataset.suggest = input.dataset[mode + 'Suggest'];
            input.placeholder = input.dataset[mode + 'Placeholder'];
            list.hidden = true;
            last = '';
            input.focus();
            input.dispatchEvent(new Event('input'));
        });
    });
    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) {
            list.hidden = true;
            return;
        }
        timer = setTimeout(() => {
            last = q;
            const url = new URL(input.dataset.suggest);
            url.searchParams.set('q', q);
            fetch(url.toString(), {credentials: 'same-origin'})
                .then((response) => response.json())
                .then((people) => {
                    if (q !== last) {
                        return null;
                    }
                    const tag = (p) => (p.status === 'teacher' ? '<span class="lcc-lr-role" data-role="teacher">'
                        : '<span class="lcc-lr-status" data-status="' + esc(p.status) + '">') + esc(p.label) + '</span>';
                    const item = (p) => (p.detail === undefined
                        ? '<span><b>' + esc(p.name) + '</b> <span class="lcc-lr-suggestemail">' + esc(p.email) + '</span></span>'
                            + tag(p)
                        : '<span><b>' + esc(p.name) + '</b> <span class="lcc-lr-suggestemail">' + esc(p.detail) + '</span></span>');
                    list.innerHTML = people.map((p) => '<a role="option" class="lcc-lr-suggestitem" href="' + esc(p.url) + '">'
                        + item(p) + '</a>').join('');
                    list.hidden = people.length === 0;
                    return people;
                })
                .catch(() => {
                    list.hidden = true;
                });
        }, DELAY);
    });
    document.addEventListener('click', (e) => {
        if (!form.contains(e.target)) {
            list.hidden = true;
        }
    });
};

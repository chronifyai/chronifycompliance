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
 * Ask: suggestions as you type. What was typed becomes the closest question with its details; arrows move, Enter
 * answers, Escape closes.
 *
 * @module     local_chronifycompliance/ask
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import Config from 'core/config';

/** @var {number} Wait after the last key before asking, in milliseconds. */
const WAIT = 150;

/**
 * Text as HTML.
 *
 * @param {string} value
 * @returns {string}
 */
const esc = (value) => {
    const div = document.createElement('div');
    div.textContent = value;
    return div.innerHTML;
};

/**
 * One Ask field.
 *
 * @param {HTMLFormElement} form
 * @param {string[]} words Best match, hints, move, answer, close, Ask Chronify, Enter.
 */
const attach = (form, words) => {
    const input = form.querySelector('[data-region="ask-input"]');
    const list = form.querySelector('[data-region="ask-list"]');
    if (!input || !list) {
        return;
    }
    let timer = null;
    let active = -1;
    let asked = '';
    let controller = null;

    const options = () => Array.from(list.querySelectorAll('[role="option"]'));
    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const mark = (index) => {
        const all = options();
        all.forEach((o, i) => {
            o.classList.toggle('is-active', i === index);
            o.setAttribute('aria-selected', i === index ? 'true' : 'false');
        });
        active = index;
        if (all[index]) {
            input.setAttribute('aria-activedescendant', all[index].id);
            all[index].scrollIntoView({block: 'nearest'});
        }
    };
    const render = (data) => {
        let html = '';
        if (data.ai) {
            html += '<a class="lcc-ask-ai" role="option" id="lcc-ask-opt-ai" href="' + esc(data.ai.url) + '">'
                + '<span class="lcc-ai-mark" aria-hidden="true">C<span>.</span></span>'
                + '<span><b>' + esc(words[5]) + '</b> ' + esc(data.ai.text) + '</span>'
                + '<span class="lcc-ask-aikey">' + esc(words[6]) + '</span></a>';
        }
        if (data.best) {
            html += '<a class="lcc-ask-best" role="option" id="lcc-ask-opt-0" href="' + esc(data.best.url) + '">'
                + '<span class="lcc-ask-bestkicker">' + esc(words[0]) + '</span>'
                + '<span class="lcc-ask-bestq">' + data.best.html + '</span>'
                + (data.best.understood ? '<span class="lcc-ask-bestwhy">' + data.best.understood + '</span>' : '')
                + '</a>';
        }
        data.items.forEach((item, i) => {
            html += '<a class="lcc-ask-item" role="option" id="lcc-ask-opt-' + (i + 1) + '" href="' + esc(item.url) + '">'
                + '<span class="lcc-ask-kind">' + esc(item.kind) + '</span><span class="lcc-ask-text">' + esc(item.text) + '</span>'
                + (item.meta ? '<span class="lcc-ask-meta">' + esc(item.meta) + '</span>' : '') + '</a>';
        });
        if (!html) {
            close();
            return;
        }
        html += '<div class="lcc-ask-hints"><span>' + esc(words[2]) + '</span><span>' + esc(words[3]) + '</span><span>'
            + esc(words[4]) + '</span></div>';
        list.innerHTML = html;
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
    };
    const ask = () => {
        const typed = input.value.trim();
        if (typed === asked) {
            return;
        }
        asked = typed;
        if (typed.length < 2) {
            close();
            return;
        }
        if (controller) {
            controller.abort();
        }
        controller = new AbortController();
        const url = new URL(form.action);
        url.searchParams.set('suggest', 1);
        url.searchParams.set('q', typed);
        url.searchParams.set('sesskey', Config.sesskey);
        fetch(url.toString(), {credentials: 'same-origin', signal: controller.signal})
            .then((response) => response.json())
            .then((data) => {
                if (input.value.trim() === typed) {
                    render(data);
                }
                return data;
            })
            .catch(() => null);
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(ask, WAIT);
    });
    input.addEventListener('keydown', (e) => {
        const all = options();
        if (e.key === 'ArrowDown' && !list.hidden) {
            e.preventDefault();
            mark(Math.min(all.length - 1, active + 1));
        } else if (e.key === 'ArrowUp' && !list.hidden) {
            e.preventDefault();
            mark(Math.max(0, active - 1));
        } else if (e.key === 'Escape') {
            close();
        } else if (e.key === 'Enter' && !list.hidden) {
            const choice = all[active >= 0 ? active : 0];
            if (choice && (active >= 0 || choice.classList.contains('lcc-ask-best') || choice.classList.contains('lcc-ask-ai'))) {
                e.preventDefault();
                window.location.href = choice.href;
            }
        }
    });
    input.addEventListener('blur', () => setTimeout(close, 200));
    input.addEventListener('focus', () => {
        if (list.innerHTML && input.value.trim() === asked && asked.length >= 2) {
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }
    });
};

/**
 * Attach Ask to the fields on the page.
 *
 * @param {string} selector
 */
export const init = (selector) => {
    getStrings([
        {key: 'ask:best', component: 'local_chronifycompliance'},
        {key: 'ask:hints', component: 'local_chronifycompliance'},
        {key: 'ask:hint:move', component: 'local_chronifycompliance'},
        {key: 'ask:hint:answer', component: 'local_chronifycompliance'},
        {key: 'ask:hint:close', component: 'local_chronifycompliance'},
        {key: 'ask:ai', component: 'local_chronifycompliance'},
        {key: 'ask:ai:enter', component: 'local_chronifycompliance'},
    ]).then((words) => {
        document.querySelectorAll(selector + ' form, ' + selector + '[role="search"]').forEach((form) => {
            if (!form.dataset.lccAsk) {
                form.dataset.lccAsk = 1;
                attach(form, words);
            }
        });
        return words;
    }).catch(() => null);
};

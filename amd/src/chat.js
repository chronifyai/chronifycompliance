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
 * Ask Chronify: the chat fills the screen under the site's header, only the messages scroll, Enter sends, and the
 * question shows at once with a line while Chronify reads the data.
 *
 * @module     local_chronifycompliance/chat
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {getString} from 'core/str';

/** @var {number} Least height of the chat, in pixels. */
const MIN_HEIGHT = 520;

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
 * Fit the chat to the window.
 *
 * @param {HTMLElement} root
 */
const fit = (root) => {
    const top = root.getBoundingClientRect().top + window.scrollY;
    root.style.height = Math.max(MIN_HEIGHT, window.innerHeight - top) + 'px';
};

/**
 * Start.
 *
 * @param {string} selector
 */
/**
 * Show what Chronify is doing and how long it has taken, until the answer replaces the page.
 *
 * @param {HTMLElement} root
 * @param {string} token
 */
const watch = (root, token) => {
    const start = Date.now();
    const url = Config.wwwroot + '/local/chronifycompliance/chat_progress.php?sesskey=' + Config.sesskey
        + '&progress=' + token;
    const tick = () => {
        const elapsed = root.querySelector('[data-region="chat-elapsed"]');
        if (elapsed) {
            const seconds = Math.round((Date.now() - start) / 1000);
            elapsed.textContent = seconds >= 5 ? '\u00b7 ' + seconds + ' s' : '';
        }
    };
    const ask = () => {
        fetch(url, {credentials: 'same-origin'})
            .then((response) => response.json())
            .then((progress) => {
                const line = root.querySelector('[data-region="chat-progress"]');
                if (progress && progress.text && line) {
                    line.textContent = progress.text;
                }
                return progress;
            })
            .catch(() => null);
    };
    setInterval(tick, 1000);
    setInterval(ask, 2500);
};

export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root) {
        return;
    }
    fit(root);
    window.addEventListener('resize', () => fit(root));
    const scroll = root.querySelector('[data-region="chat-scroll"]');
    if (scroll) {
        scroll.scrollTop = scroll.scrollHeight;
    }
    const form = root.querySelector('[data-region="chat-form"]');
    const input = root.querySelector('[data-region="chat-input"]');
    const list = root.querySelector('[data-region="chat-messages"]');
    const grow = () => {
        input.style.height = 'auto';
        input.style.height = Math.min(200, input.scrollHeight) + 'px';
    };
    if (input) {
        input.addEventListener('input', grow);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                if (input.value.trim() !== '') {
                    form.requestSubmit();
                }
            }
        });
        input.focus();
    }
    // Every form of the chat (the reply box and the suggested questions) shows the question at once.
    root.querySelectorAll('form').forEach((f) => {
        f.addEventListener('submit', (e) => {
            const asks = (e.submitter && e.submitter.name === 'q') || f.querySelector('[name="q"]');
            if (!asks) {
                // Other forms of the chat (Add to my plan, Save as dashboard) go as they are.
                return;
            }
            const question = e.submitter && e.submitter.name === 'q' ? e.submitter.value
                : f.querySelector('[name="q"]').value;
            if (f.dataset.sent || question.trim() === '') {
                e.preventDefault();
                return;
            }
            f.dataset.sent = 1;
            // A token for this question, so the page can show what Chronify is doing while it answers.
            const token = Math.random().toString(36).slice(2) + Date.now().toString(36);
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'progress';
            hidden.value = token;
            f.appendChild(hidden);
            watch(root, token);
            root.querySelectorAll('button').forEach((b) => {
                b.disabled = b !== e.submitter ? true : b.disabled;
            });
            getString('ai:chat:thinking', 'local_chronifycompliance').then((thinking) => {
                if (list) {
                    const empty = list.querySelector('.lcc-chat-empty');
                    if (empty) {
                        empty.remove();
                    }
                    list.insertAdjacentHTML('beforeend', '<div class="lcc-chat-you"><div class="lcc-chat-bubble">'
                        + esc(question) + '</div></div><div class="lcc-chat-ai"><div class="lcc-chat-body">'
                        + '<div class="lcc-chat-read is-thinking"><span aria-hidden="true"></span>'
                        + '<span data-region="chat-progress">' + esc(thinking) + '</span>'
                        + ' <span class="lcc-chat-elapsed" data-region="chat-elapsed"></span>'
                        + '</div></div></div>');
                    scroll.scrollTop = scroll.scrollHeight;
                }
                return thinking;
            }).catch(() => null);
        });
    });
    // Fix it for me of a fix plan: the same preview, confirm and undo as on the dashboards.
    root.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="cc-plan-bulk"]');
        if (!button) {
            return;
        }
        e.preventDefault();
        const ids = (value) => String(value || '').split(',').map(Number).filter((id) => id > 0);
        import('local_chronifycompliance/bulk_fix')
            .then((bulk) => bulk.previewFindings(ids(button.dataset.courses), ids(button.dataset.findings)))
            .catch(() => null);
    });
    const search = root.querySelector('[data-region="chat-search"]');
    if (search) {
        search.addEventListener('input', () => {
            const words = search.value.trim().toLowerCase();
            root.querySelectorAll('[data-region="chat-item"]').forEach((a) => {
                a.hidden = words !== '' && !a.textContent.toLowerCase().includes(words);
            });
        });
    }
};

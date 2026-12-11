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
/** @var {number} Seconds without a word from the server before the page says it has not begun. */
const NOT_STARTED = 20;
/** @var {number} Seconds after which the page stops waiting (an answer has two and a half minutes on the server). */
const GIVE_UP = 200;

/**
 * Open the chat again at its end, where the answer now is.
 */
const reopen = () => {
    window.location.hash = 'lcc-chat-end';
    window.location.reload();
};

/**
 * Ask for the answer of the question waiting at the end of the chat, in a request of its own, and show what Chronify is
 * doing and how long it has taken until the answer is there.
 *
 * @param {HTMLElement} pending
 */
const run = (pending) => {
    const token = pending.dataset.token;
    const line = pending.querySelector('[data-region="chat-pending-line"]');
    const again = pending.querySelector('[data-region="chat-pending-again"]');
    const why = pending.querySelector('[data-region="chat-pending-why"]');
    line.hidden = false;
    again.hidden = true;
    const progress = Math.random().toString(36).slice(2) + Date.now().toString(36);
    const start = Date.now();
    const base = Config.wwwroot + '/local/chronifycompliance/';
    let finished = false;
    let started = false;
    const timers = [];
    const controller = new AbortController();
    const stop = () => {
        finished = true;
        timers.forEach((t) => clearInterval(t));
    };
    timers.push(setInterval(() => {
        const elapsed = pending.querySelector('[data-region="chat-elapsed"]');
        const seconds = Math.round((Date.now() - start) / 1000);
        elapsed.textContent = seconds >= 5 ? '\u00b7 ' + seconds + ' s' : '';
        if (seconds === NOT_STARTED && !started) {
            // The server has not begun: say so, and keep waiting.
            getString('ai:chat:notstarted', 'local_chronifycompliance').then((text) => {
                if (!started && !finished) {
                    pending.querySelector('[data-region="chat-progress"]').textContent = text;
                }
                return text;
            }).catch(() => null);
        }
        if (seconds >= GIVE_UP) {
            controller.abort();
        }
    }, 1000));
    timers.push(setInterval(() => {
        fetch(base + 'chat_progress.php?token=' + encodeURIComponent(token) + '&progress=' + progress,
            {credentials: 'omit'})
            .then((response) => response.json())
            .then((now) => {
                if (finished || !now) {
                    return now;
                }
                if (now.done) {
                    stop();
                    reopen();
                } else if (now.text) {
                    started = true;
                    pending.querySelector('[data-region="chat-progress"]').textContent = now.text;
                }
                return now;
            })
            .catch(() => null);
    }, 2500));
    const body = new URLSearchParams({token: token, progress: progress});
    fetch(base + 'chat_run.php', {method: 'POST', credentials: 'omit', body: body, signal: controller.signal})
        .then((response) => {
            if (!response.ok) {
                throw new Error(response.status + ' ' + response.statusText);
            }
            return response.json();
        })
        .then((out) => {
            if (out && out.status === 'running') {
                // Another request is answering it: the progress check opens the chat when the answer is there.
                return out;
            }
            stop();
            reopen();
            return out;
        })
        .catch((error) => {
            if (finished) {
                return;
            }
            stop();
            const reason = controller.signal.aborted ? GIVE_UP + ' s' : String(error && error.message || error);
            getString('ai:chat:stopped', 'local_chronifycompliance', reason)
                .then((text) => {
                    why.textContent = text;
                    line.hidden = true;
                    again.hidden = false;
                    return text;
                })
                .catch(() => null);
        });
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
    const pending = root.querySelector('[data-region="chat-pending"]');
    if (pending) {
        if (pending.dataset.auto === '1') {
            run(pending);
        }
        const again = pending.querySelector('[data-action="chat-run"]');
        again.addEventListener('click', () => run(pending));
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

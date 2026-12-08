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
 * Contact Kanonik: keeps the email in step with the form, opens it in the administrator's own mail app or copies it.
 * The plugin sends nothing; it only remembers the day the email was prepared.
 *
 * @module     local_chronifycompliance/kanonik_contact
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_strings as getStrings} from 'core/str';
import Notification from 'core/notification';
import * as drawer from 'local_chronifycompliance/drawer';

/** @var {Object|null} Strings, loaded once. */
let strings = null;

/**
 * Load the strings the email is made of.
 *
 * @returns {Promise<Object>}
 */
const loadStrings = async() => {
    if (strings) {
        return strings;
    }
    const keys = ['fixhelp:email:to', 'fixhelp:email:subjectline', 'kanonik:email:subject', 'kanonik:email:hello',
        'kanonik:email:organization', 'kanonik:email:current', 'kanonik:email:when', 'fixhelp:email:contact',
        'fixhelp:email:note', 'kanonik:email:other', 'fixhelp:copied'];
    const values = await getStrings(keys.map((key) => ({key, component: 'local_chronifycompliance', param: '{a}'})));
    strings = {};
    keys.forEach((key, i) => {
        strings[key] = values[i];
    });
    return strings;
};

/**
 * Fill in a string's placeholder.
 *
 * @param {String} text
 * @param {String} value
 * @returns {String}
 */
const fill = (text, value) => text.replace('{a}', value);

/**
 * The email for the current answers.
 *
 * @param {HTMLElement} form
 * @returns {Object} subject and body (without To and Subject lines), and text (all of it).
 */
const build = (form) => {
    const value = (k) => (form.querySelector(`[data-k="${k}"]`)?.value || '').trim();
    const checked = (k) => form.querySelector(`[data-k="${k}"]`)?.checked;
    const wanted = Array.from(form.querySelectorAll('[data-k="framework"]:checked')).map((box) => box.value);
    if (checked('other')) {
        wanted.push(strings['kanonik:email:other']);
    }
    const subject = fill(strings['kanonik:email:subject'], wanted.join(', '));
    const lines = [strings['kanonik:email:hello'], ''];
    wanted.forEach((name) => lines.push(`- ${name}`));
    lines.push('');
    if (value('organization')) {
        lines.push(fill(strings['kanonik:email:organization'], value('organization')));
    }
    if (form.dataset.current) {
        lines.push(fill(strings['kanonik:email:current'], form.dataset.current));
    }
    if (value('when')) {
        lines.push(fill(strings['kanonik:email:when'], value('when')));
    }
    lines.push('');
    if (checked('includesite')) {
        lines.push(form.dataset.site);
    }
    const contact = [value('name'), value('email'), value('reach')].filter((v) => v !== '').join(', ');
    if (contact) {
        lines.push(fill(strings['fixhelp:email:contact'], contact));
    }
    if (value('note')) {
        lines.push(fill(strings['fixhelp:email:note'], value('note')));
    }
    const body = lines.join('\n').replace(/\n{3,}/g, '\n\n').trim();
    const text = [fill(strings['fixhelp:email:to'], form.dataset.to), fill(strings['fixhelp:email:subjectline'], subject),
        '', body].join('\n');
    return {subject, body, text};
};

/**
 * Remember the day the email was prepared, so the card shows Asked Kanonik.
 */
const recordAsked = () => {
    const card = document.querySelector('[data-region="kanonik-card"]');
    if (card?.dataset.askedurl) {
        fetch(card.dataset.askedurl, {method: 'POST', credentials: 'same-origin'}).catch(() => null);
    }
};

/**
 * Wire one form: the drawer or the copy shown in the page.
 *
 * @param {HTMLElement} root Element that holds the form and its footer.
 */
const wire = async(root) => {
    const form = root.querySelector('[data-region="kanonik-form"]');
    if (!form || form.dataset.wired) {
        return;
    }
    form.dataset.wired = '1';
    await loadStrings();
    const pre = form.querySelector('[data-region="kanonik-email"]');
    const open = root.querySelector('[data-action="kanonik-open"]');
    const update = () => {
        const email = build(form);
        pre.textContent = email.text;
        if (open) {
            open.href = `mailto:${form.dataset.address}?subject=${encodeURIComponent(email.subject)}`
                + `&body=${encodeURIComponent(email.body)}`;
        }
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    root.addEventListener('click', (e) => {
        if (e.target.closest('[data-action="kanonik-open"]')) {
            recordAsked();
            return;
        }
        const copy = e.target.closest('[data-action="kanonik-copy"]');
        if (copy) {
            e.preventDefault();
            navigator.clipboard.writeText(build(form).text).then(() => {
                const label = copy.textContent;
                copy.textContent = strings['fixhelp:copied'];
                setTimeout(() => {
                    copy.textContent = label;
                }, 2000);
                recordAsked();
                return null;
            }).catch(Notification.exception);
        }
    });
    update();
};

/**
 * Set up Contact Kanonik for a card.
 *
 * @param {String} templateid Id of the template element that holds the drawer.
 */
export const init = (templateid) => {
    drawer.init();
    drawer.onOpen(templateid, (root) => wire(root));
    const inline = document.querySelector('[data-region="kanonik-inline"]');
    if (inline) {
        wire(inline).catch(Notification.exception);
    }
};

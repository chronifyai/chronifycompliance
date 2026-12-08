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
 * Fix it for me: a side panel with a guided fix (steps, progress, Check again) and Ask an expert (an email the
 * administrator reads and sends from their own mail app; the plugin sends nothing).
 *
 * @module     local_chronifycompliance/fix_help
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Fragment from 'core/fragment';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {saveFixProgress, recheckFinding, recordExpertRequest} from 'local_chronifycompliance/repository';

/**
 * Copy text to the clipboard.
 *
 * @param {String} text
 * @returns {Promise}
 */
const copyText = async(text) => {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    area.remove();
    return Promise.resolve();
};

/**
 * Show that a copy worked, on the button itself.
 *
 * @param {HTMLElement} button
 */
const markCopied = async(button) => {
    const label = button.textContent;
    button.textContent = await getString('fixhelp:copied', 'local_chronifycompliance');
    setTimeout(() => {
        button.textContent = label;
    }, 2000);
};

/**
 * One open panel.
 */
class Panel {
    /**
     * Open the panel for a finding.
     *
     * @param {HTMLElement} button The Fix it for me button.
     */
    constructor(button) {
        this.findingid = parseInt(button.dataset.findingid, 10);
        this.contextid = parseInt(button.dataset.contextid, 10);
        this.scope = button.dataset.scope || '';
        this.team = button.dataset.team || '';
        this.section = button.dataset.section || '';
        this.framework = button.dataset.framework || '';
        this.control = button.dataset.control || '';
        this.opener = button;
        this.email = '';
        this.sentIds = [];
    }

    /**
     * Create the modal and show the first view.
     *
     * @param {String} view
     */
    async open(view) {
        this.modal = await Modal.create({
            title: getString('dashboard:fixforme', 'local_chronifycompliance'),
            body: '',
            large: true,
            removeOnClose: true,
        });
        this.root = this.modal.getRoot()[0];
        this.root.classList.add('lcc-drawer');
        this.root.addEventListener('click', (e) => this.click(e));
        this.root.addEventListener('change', (e) => this.change(e));
        this.root.addEventListener('input', (e) => this.input(e));
        this.modal.getRoot().on(ModalEvents.hidden, () => this.opener.focus());
        this.modal.show();
        await this.load(view);
    }

    /**
     * Show a view of the panel.
     *
     * @param {String} view
     * @param {Object} extra Arguments for the view.
     */
    async load(view, extra = {}) {
        const pending = new Pending('local_chronifycompliance/fix_help:load');
        try {
            const args = Object.assign({findingid: this.findingid, view, scope: this.scope, team: this.team,
                section: this.section, framework: this.framework, control: this.control}, extra);
            const html = await Fragment.loadFragment('local_chronifycompliance', 'fixhelp', this.contextid, args);
            await this.modal.setBody(html);
            await this.modal.getBodyPromise();
            const region = this.root.querySelector('[data-region="fix-help"]');
            this.setTitle(region.dataset.kicker, region.dataset.title);
            const footer = region.querySelector('[data-region="fh-footer"]');
            this.modal.setFooter(footer ? footer.innerHTML : '');
            footer?.remove();
            if (view === 'expert') {
                this.updateEmail();
            }
            const body = this.root.querySelector('.modal-body');
            body.scrollTop = 0;
            this.root.querySelector('.modal-title').focus();
        } catch (error) {
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Kicker and title in the panel head.
     *
     * @param {String} kicker
     * @param {String} title
     */
    setTitle(kicker, title) {
        const heading = this.root.querySelector('.modal-title');
        heading.textContent = '';
        const small = document.createElement('span');
        small.className = 'lcc-fh-kicker';
        small.textContent = kicker;
        heading.append(small, document.createTextNode(title));
        heading.setAttribute('tabindex', '-1');
    }

    /**
     * Clicks in the panel.
     *
     * @param {Event} e
     */
    click(e) {
        const view = e.target.closest('[data-fh-view]');
        if (view) {
            e.preventDefault();
            this.load(view.dataset.fhView);
            return;
        }
        const button = e.target.closest('[data-action^="fh-"]');
        if (!button || button.dataset.action === 'fh-tick') {
            return;
        }
        e.preventDefault();
        switch (button.dataset.action) {
            case 'fh-close':
                this.modal.hide();
                if (button.dataset.reload) {
                    window.location.reload();
                }
                break;
            case 'fh-copy':
                copyText(button.parentElement.querySelector('[data-region="fh-copytext"]').textContent)
                    .then(() => markCopied(button)).catch(Notification.exception);
                break;
            case 'fh-copysteps':
                copyText(this.stepsText()).then(() => markCopied(button)).catch(Notification.exception);
                break;
            case 'fh-copyemail':
                copyText(this.email).then(() => markCopied(button)).catch(Notification.exception);
                break;
            case 'fh-check':
                this.check(button);
                break;
            case 'fh-mail':
                this.mail();
                break;
            case 'fh-sent':
                this.sent(button);
                break;
        }
    }

    /**
     * A step ticked or unticked, or a problem chosen for the email.
     *
     * @param {Event} e
     */
    change(e) {
        if (e.target.matches('[data-action="fh-tick"]')) {
            this.tick();
        } else if (e.target.closest('[data-region="fh-expert"]')) {
            this.updateEmail();
        }
    }

    /**
     * Typing in the email form.
     *
     * @param {Event} e
     */
    input(e) {
        if (e.target.closest('[data-region="fh-expert"]')) {
            this.updateEmail();
        }
    }

    /**
     * Save the ticked steps and update the list and the progress.
     */
    async tick() {
        const boxes = [...this.root.querySelectorAll('[data-action="fh-tick"]')];
        const done = boxes.filter((b) => b.checked).map((b) => b.value);
        let current = false;
        this.root.querySelectorAll('[data-region="fh-steps"] > li').forEach((li) => {
            const box = li.querySelector('[data-action="fh-tick"]');
            const isdone = box ? box.checked : false;
            li.classList.toggle('lcc-fh-done', isdone);
            li.classList.toggle('lcc-fh-current', !isdone && !current);
            current = current || !isdone;
            const num = li.querySelector('.lcc-fh-num');
            num.textContent = isdone ? '\u2713' : li.dataset.number;
        });
        const steps = this.root.querySelectorAll('[data-region="fh-steps"] > li').length;
        const bar = this.root.querySelector('[data-region="fh-bar"]');
        bar.style.width = `${boxes.length ? Math.round(100 * done.length / boxes.length) : 0}%`;
        const progress = this.root.querySelector('[data-region="fh-progress"]');
        const saved = progress.textContent.split(' · ').slice(1).join(' · ');
        const label = await getString('fixhelp:progress', 'local_chronifycompliance', {done: done.length, total: steps});
        progress.textContent = saved ? `${label} · ${saved}` : label;
        saveFixProgress(this.findingid, done).catch(Notification.exception);
    }

    /**
     * The steps as plain text, to send to the course author or IT.
     *
     * @returns {String}
     */
    stepsText() {
        const title = this.root.querySelector('.modal-title').lastChild.textContent;
        const lines = [title, ''];
        this.root.querySelectorAll('[data-region="fh-steps"] > li').forEach((li, i) => {
            const head = li.querySelector('.lcc-fh-steptitle').textContent.trim();
            const who = li.querySelector('.lcc-fh-who').textContent.trim();
            lines.push(`${i + 1}. ${head} (${who})`);
            const text = li.querySelector('[data-region="fh-steptext"]');
            if (text) {
                lines.push(`   ${text.textContent.trim()}`);
            }
            li.querySelectorAll('.lcc-fh-values > div').forEach((row) => {
                const need = row.querySelector('dd b').textContent.trim();
                lines.push(`   ${row.querySelector('dt').textContent.trim()}: ${need}`);
            });
            const copy = li.querySelector('[data-region="fh-copytext"]');
            if (copy) {
                lines.push(`   ${copy.textContent.trim()}`);
            }
        });
        return lines.join('\n');
    }

    /**
     * Check again, then show the result.
     *
     * @param {HTMLElement} button
     */
    async check(button) {
        const pending = new Pending('local_chronifycompliance/fix_help:check');
        button.disabled = true;
        button.textContent = await getString('fixhelp:checking', 'local_chronifycompliance');
        try {
            const result = await recheckFinding(this.findingid);
            await this.load('result', {state: result.state, others: result.others});
        } catch (error) {
            button.disabled = false;
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Ids of the problems chosen for the email.
     *
     * @returns {Number[]}
     */
    chosen() {
        return [...this.root.querySelectorAll('[data-fh-problem]:checked')].map((b) => parseInt(b.value, 10));
    }

    /**
     * Write the email from the form, show it, and keep it for Copy text.
     */
    updateEmail() {
        const form = this.root.querySelector('[data-region="fh-expert"]');
        if (!form) {
            return;
        }
        const d = form.dataset;
        const body = [d.hello, ''];
        if (d.intro) {
            body.push(...d.intro.split('\n'));
        }
        let n = 0;
        form.querySelectorAll('[data-fh-problem]').forEach((box) => {
            if (!box.checked) {
                return;
            }
            n++;
            body.push(`${n}. ${box.dataset.message}`);
            if (box.dataset.where) {
                body.push(`   ${box.dataset.where}`);
            }
            if (box.dataset.steps) {
                body.push(`   ${box.dataset.steps}`);
            }
            if (box.dataset.counts) {
                body.push(`   ${box.dataset.counts}`);
            }
            body.push('');
        });
        if (form.elements.includesite.checked) {
            body.push(d.siteline);
        }
        const contact = [form.elements.name.value, form.elements.email.value, form.elements.when.value]
            .map((v) => v.trim()).filter((v) => v !== '').join(', ');
        if (contact) {
            body.push(d.contact.replace('%s', contact));
        }
        const note = form.elements.note.value.trim();
        if (note) {
            body.push(d.note.replace('%s', note));
        }
        this.subject = d.subject;
        this.body = body.join('\n');
        this.email = [d.to, d.subjectline.replace('%s', d.subject), '', this.body].join('\n');
        form.querySelector('[data-region="fh-email"]').textContent = this.email;
        form.querySelector('[data-region="fh-none"]').hidden = n > 0;
        this.address = d.address;
        this.sentTeam = d.team;
    }

    /**
     * Open the email in the administrator's own mail app, then ask whether they sent it.
     */
    mail() {
        this.updateEmail();
        const ids = this.chosen();
        if (!ids.length) {
            this.root.querySelector('[data-region="fh-none"]').hidden = false;
            return;
        }
        this.sentIds = ids;
        const href = `mailto:${this.address}?subject=${encodeURIComponent(this.subject)}`
            + `&body=${encodeURIComponent(this.body)}`;
        window.location.href = href;
        this.load('sent');
    }

    /**
     * The administrator sent the email: record it and show Expert asked on the problems.
     *
     * @param {HTMLElement} button
     */
    async sent(button) {
        const pending = new Pending('local_chronifycompliance/fix_help:sent');
        button.disabled = true;
        try {
            const result = await recordExpertRequest(this.sentIds, this.sentTeam || '');
            this.sentIds.forEach((id) => {
                const row = document.querySelector(`[data-region="finding"][data-findingid="${id}"]`);
                if (!row) {
                    return;
                }
                let badge = row.querySelector('[data-region="asked"]');
                if (!badge) {
                    badge = document.createElement('p');
                    badge.className = 'lcc-finding-asked lcc-mono';
                    badge.dataset.region = 'asked';
                    row.querySelector('.lcc-finding-where').after(badge);
                }
                badge.textContent = result.label;
            });
            this.modal.hide();
            addToast(await getString('fixhelp:recorded', 'local_chronifycompliance', result.label));
        } catch (error) {
            button.disabled = false;
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    }
}

/**
 * Listen to Fix it for me buttons. Safe to call more than once.
 */
export const init = () => {
    if (document.body.dataset.lccFixHelp) {
        return;
    }
    document.body.dataset.lccFixHelp = '1';
    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="cc-fixforme"]');
        if (!button) {
            return;
        }
        e.preventDefault();
        new Panel(button).open(button.dataset.view || 'choose').catch(Notification.exception);
    });
};

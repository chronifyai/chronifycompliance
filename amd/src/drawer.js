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
 * A side drawer whose content is already in the page, in a template element: Mark as reviewed and Contact Kanonik on
 * the Frameworks and Setup pages. Without JavaScript the same links open the form in the page.
 *
 * @module     local_chronifycompliance/drawer
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';

/** @var {Object} Handlers by drawer template id, called once the drawer is open. */
const handlers = {};

/**
 * Open a drawer from a template element.
 *
 * @param {HTMLElement} opener The link or button that opens it.
 */
const open = async(opener) => {
    const template = document.getElementById(opener.dataset.template);
    if (!template) {
        return;
    }
    const holder = document.createElement('div');
    holder.append(template.content.cloneNode(true));
    const region = holder.querySelector('[data-region="lcc-drawer"]');
    const footer = region.querySelector('[data-region="lcc-drawer-footer"]');
    footer?.remove();
    region.querySelector('.lcc-inline-title')?.remove();
    const modal = await Modal.create({title: region.dataset.title, body: holder.innerHTML, large: true, removeOnClose: true});
    const root = modal.getRoot()[0];
    root.classList.add('lcc-drawer');
    if (footer) {
        modal.setFooter(footer.innerHTML);
    }
    const heading = root.querySelector('.modal-title');
    heading.textContent = '';
    const kicker = document.createElement('span');
    kicker.className = 'lcc-fh-kicker';
    kicker.textContent = region.dataset.kicker || '';
    heading.append(kicker, document.createTextNode(region.dataset.title || ''));
    heading.setAttribute('tabindex', '-1');
    root.addEventListener('click', (e) => {
        if (e.target.closest('[data-action="lcc-drawer-close"]')) {
            e.preventDefault();
            modal.hide();
        }
    });
    modal.getRoot().on(ModalEvents.hidden, () => opener.focus());
    modal.show();
    await modal.getBodyPromise();
    heading.focus();
    if (handlers[opener.dataset.template]) {
        handlers[opener.dataset.template](root);
    }
};

/**
 * Run code in a drawer once it opens, for example to keep an email preview in step with the form.
 *
 * @param {String} templateid
 * @param {Function} handler Called with the drawer's root element.
 */
export const onOpen = (templateid, handler) => {
    handlers[templateid] = handler;
};

/**
 * Open drawers from their links, and show the list of changed controls on request.
 */
export const init = () => {
    if (document.body.dataset.lccDrawer) {
        return;
    }
    document.body.dataset.lccDrawer = '1';
    document.addEventListener('click', (e) => {
        const opener = e.target.closest('[data-action="lcc-drawer"]');
        if (opener) {
            e.preventDefault();
            open(opener);
            return;
        }
        const show = e.target.closest('[data-action="lcc-show-changed"]');
        if (show) {
            const list = show.closest('[data-region="framework-review"]')?.querySelector('[data-region="framework-changed"]');
            if (list) {
                list.hidden = !list.hidden;
            }
        }
    });
};

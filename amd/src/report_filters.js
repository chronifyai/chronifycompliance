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
 * Filter bar of the reports about people: searchable lists, show by course or category, adding a profile field,
 * and filter templates (save in a dialog, delete after a confirmation). Everything also works without JavaScript.
 *
 * @module     local_chronifycompliance/report_filters
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Autocomplete from 'core/form-autocomplete';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import {getString} from 'core/str';

/**
 * Searchable lists for every multiple choice list of the bar.
 *
 * @param {HTMLElement} root
 */
const enhanceLists = (root) => {
    root.querySelectorAll('select[data-lcc-autocomplete]').forEach((select) => {
        Autocomplete.enhance('#' + select.id, false, false, select.dataset.placeholder || '', false, true,
            select.dataset.placeholder || '');
    });
};

/**
 * Show the course list or the category list.
 *
 * @param {HTMLElement} root
 */
const showBy = (root) => {
    const courses = root.querySelector('[data-region="courses-list"]');
    const categories = root.querySelector('[data-region="categories-list"]');
    root.querySelectorAll('input[name="showby"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            const bycourse = radio.value === 'course' && radio.checked;
            if (courses && categories) {
                courses.hidden = !bycourse;
                categories.hidden = bycourse;
            }
        });
    });
};

/**
 * Adding a profile field reloads the bar with the field, keeping what is chosen.
 *
 * @param {HTMLElement} root
 */
const addField = (root) => {
    const select = root.querySelector('[data-action="lcc-addfield"]');
    const button = root.querySelector('[data-region="addfield-button"]');
    if (!select) {
        return;
    }
    if (button) {
        button.hidden = true;
    }
    select.addEventListener('change', () => {
        if (select.value) {
            select.form.submit();
        }
    });
};

/**
 * Deleting a template asks first.
 *
 * @param {HTMLElement} root
 */
const deleteTemplates = (root) => {
    root.querySelectorAll('form[data-action="lcc-delete-template"]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (form.querySelector('input[name="confirm"]')) {
                return;
            }
            e.preventDefault();
            Notification.saveCancelPromise(
                getString('templates:delete:title', 'local_chronifycompliance'),
                getString('templates:delete:question', 'local_chronifycompliance', form.dataset.name),
                getString('delete', 'core')
            ).then(() => {
                const confirm = document.createElement('input');
                confirm.type = 'hidden';
                confirm.name = 'confirm';
                confirm.value = '1';
                form.appendChild(confirm);
                form.submit();
                return null;
            }).catch(() => null);
        });
    });
};

/**
 * Save as template opens a dialog with the name and the filters it saves.
 *
 * @param {HTMLElement} root
 */
const saveTemplate = (root) => {
    const details = root.querySelector('[data-region="save-template"]');
    if (!details) {
        return;
    }
    const form = details.querySelector('form');
    const summary = details.querySelector('summary');
    summary.addEventListener('click', async(e) => {
        e.preventDefault();
        const modal = await ModalSaveCancel.create({
            title: getString('templates:save', 'local_chronifycompliance'),
            body: '',
            buttons: {save: getString('templates:savebutton', 'local_chronifycompliance')},
            removeOnClose: true,
        });
        form.querySelector('button[type="submit"]').hidden = true;
        modal.getBody()[0].appendChild(form);
        modal.getRoot().on(ModalEvents.save, (event) => {
            const name = form.querySelector('input[name="name"]');
            if (!name.value.trim()) {
                event.preventDefault();
                name.focus();
                name.reportValidity();
                return;
            }
            form.submit();
        });
        modal.getRoot().on(ModalEvents.hidden, () => {
            form.querySelector('button[type="submit"]').hidden = false;
            details.appendChild(form);
        });
        modal.getRoot().on(ModalEvents.shown, () => form.querySelector('input[name="name"]').focus());
        modal.show();
    });
};

/**
 * Set up the filter bar.
 */
export const init = () => {
    const root = document.querySelector('[data-region="people-filters"]');
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    enhanceLists(root);
    showBy(root);
    addField(root);
    deleteTemplates(root);
    saveTemplate(root);
};

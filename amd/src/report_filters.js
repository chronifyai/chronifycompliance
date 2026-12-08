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
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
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
        Autocomplete.enhance('#' + select.id, false, false, select.dataset.placeholder || '', false, true, '');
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
 * Copy the filters as they are in the filter bar now (run or not) into the save form, so the template keeps them.
 *
 * @param {HTMLFormElement} filterForm
 * @param {HTMLFormElement} saveForm
 */
const copyFilters = (filterForm, saveForm) => {
    saveForm.querySelectorAll('[data-copied]').forEach((input) => input.remove());
    const add = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        input.dataset.copied = '1';
        saveForm.appendChild(input);
    };
    new FormData(filterForm).forEach((value, name) => {
        if (name !== 'report' && name !== 'addfield') {
            add(name, value);
        }
    });
    add('current', '1');
};

/**
 * The text of a filter control's label.
 *
 * @param {HTMLElement} control
 * @returns {String}
 */
const labelOf = (control) => {
    // An autocomplete list moves its label to its own input, so fall back to the label inside the filter's box.
    const label = (control.id ? document.querySelector(`label[for="${control.id}"]`) : null)
        || control.closest('[data-region="profile-field"], .lcc-pfilters-list, .lcc-pfilters-search, div')
            ?.querySelector('.lcc-pfield-label, .lcc-filter-label');
    return label ? label.textContent.trim() : '';
};

/**
 * List the filters as they are in the filter bar now, for the dialog.
 *
 * @param {HTMLFormElement} filterForm
 * @param {HTMLElement} list The dl of the dialog.
 */
const listFilters = (filterForm, list) => {
    const rows = [];
    const showby = filterForm.querySelector('input[name="showby"]:checked');
    if (showby) {
        rows.push([filterForm.querySelector('.lcc-pfilters-showby legend').textContent.trim(), labelOf(showby)]);
    }
    const search = filterForm.querySelector('input[name="search"]');
    if (search && search.value.trim() !== '') {
        rows.push([labelOf(search), search.value.trim()]);
    }
    filterForm.querySelectorAll('select').forEach((select) => {
        if (select.name === 'addfield' || select.closest('[hidden]')) {
            return;
        }
        const chosen = [...select.selectedOptions].filter((o) => o.value !== '').map((o) => o.textContent.trim());
        const field = select.closest('[data-region="profile-field"]');
        if (chosen.length || field) {
            const any = select.dataset.placeholder || '';
            rows.push([labelOf(select), chosen.length ? chosen.join(', ') : any]);
        }
    });
    list.textContent = '';
    rows.forEach(([label, value]) => {
        const dt = document.createElement('dt');
        dt.textContent = label;
        const dd = document.createElement('dd');
        dd.textContent = value;
        list.append(dt, dd);
    });
};

/**
 * Save as template opens a dialog with the name and the filters it saves: the ones in the filter bar now.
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
    const filterForm = root.querySelector('#lcc-report-form');
    summary.addEventListener('click', async(e) => {
        e.preventDefault();
        if (filterForm) {
            copyFilters(filterForm, form);
            const list = form.querySelector('.lcc-template-saved dl');
            if (list) {
                listFilters(filterForm, list);
            }
        }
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

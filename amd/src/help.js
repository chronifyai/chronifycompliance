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
 * Help page: search the sections, filter the checks by pack, and open a check named in the address.
 *
 * @module     local_chronifycompliance/help
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Show only the sections, and the checks, that contain the words searched for.
 *
 * @param {HTMLElement} root
 * @param {String} query
 */
const search = (root, query) => {
    const words = query.toLowerCase().split(/\s+/).filter((w) => w !== '');
    const matches = (text) => words.every((w) => text.toLowerCase().includes(w));
    let shown = 0;
    root.querySelectorAll('[data-region="help-section"]').forEach((section) => {
        const checks = [...section.querySelectorAll('.lcc-help-check')];
        checks.forEach((check) => {
            check.hidden = words.length > 0 && !matches(check.textContent);
        });
        const visible = words.length === 0 || matches(section.textContent);
        section.hidden = !visible;
        shown += visible ? 1 : 0;
    });
    root.querySelector('[data-region="help-noresults"]').hidden = shown > 0;
};

/**
 * Filter the check catalogue by pack.
 *
 * @param {HTMLElement} root
 * @param {HTMLElement} button
 */
const filterPack = (root, button) => {
    const pack = button.dataset.pack;
    root.querySelectorAll('[data-pack]').forEach((b) => {
        if (b.tagName === 'BUTTON') {
            b.setAttribute('aria-pressed', b === button ? 'true' : 'false');
        }
    });
    root.querySelectorAll('.lcc-help-check').forEach((check) => {
        check.hidden = pack !== '' && check.dataset.pack !== pack;
    });
};

/**
 * Open a check named in the address (#check-cronstale), so a link to a check lands on its text.
 */
const openFromHash = () => {
    const target = window.location.hash ? document.getElementById(window.location.hash.substring(1)) : null;
    if (target && target.tagName === 'DETAILS') {
        target.open = true;
        target.scrollIntoView();
    }
};

/**
 * Mark the section being read in the contents, and show its sub-sections there.
 *
 * @param {HTMLElement} root
 */
const followSections = (root) => {
    const links = new Map();
    root.querySelectorAll('[data-region="help-toc"] a[data-section]').forEach((a) => links.set(a.dataset.section, a.closest('li')));
    const mark = (id) => {
        links.forEach((li, key) => li.classList.toggle('is-current', key === id));
    };
    if (!('IntersectionObserver' in window)) {
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        const visible = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible.length) {
            mark(visible[0].target.id);
        }
    }, {rootMargin: '0px 0px -70% 0px'});
    root.querySelectorAll('[data-region="help-section"]').forEach((section) => observer.observe(section));
    mark(root.querySelector('[data-region="help-section"]')?.id);
};

/**
 * Set up the Help page.
 */
export const init = () => {
    const root = document.querySelector('[data-region="help"]');
    if (!root || root.dataset.ready) {
        return;
    }
    root.dataset.ready = '1';
    const input = root.querySelector('[data-region="help-search"]');
    input?.addEventListener('input', () => search(root, input.value));
    root.addEventListener('click', (e) => {
        const button = e.target.closest('button[data-pack]');
        if (button) {
            filterPack(root, button);
        }
    });
    window.addEventListener('hashchange', openFromHash);
    openFromHash();
    followSections(root);
};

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
 * Time tracking: count the seconds a page is in front of someone who is using it, and send them to the site.
 *
 * Time counts while the tab is visible and there was a click, key press, scroll or touch in the last 60 seconds, or
 * video or audio is playing. Every 60 seconds of active time, and when the page is hidden or left, one beat goes to
 * the plugin's beat.php on the same site with the seconds and the page token. Nothing about the page itself is sent.
 *
 * @module     local_chronifycompliance/timetrack
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const TICK = 5;
const EVENTS = ['mousedown', 'keydown', 'scroll', 'touchstart', 'wheel', 'pointermove'];

let started = false;

/**
 * Whether any video or audio on the page is playing.
 *
 * @returns {boolean}
 */
const mediaPlaying = () => Array.from(document.querySelectorAll('video, audio')).some(
    (media) => !media.paused && !media.ended && media.readyState > 2
);

/**
 * Start counting.
 *
 * @param {string} url The beat endpoint.
 * @param {string} token Signed page token.
 * @param {number} idle Seconds without activity after which time pauses.
 * @param {number} max Seconds in a beat.
 */
export const init = (url, token, idle, max) => {
    if (started) {
        return;
    }
    started = true;
    let lastActivity = Date.now();
    let seconds = 0;
    let lastMove = 0;

    const send = () => {
        if (seconds <= 0) {
            return;
        }
        const data = new FormData();
        data.append('token', token);
        data.append('seconds', String(Math.round(seconds)));
        data.append('focus', document.hasFocus() ? '1' : '0');
        seconds = 0;
        if (navigator.sendBeacon && navigator.sendBeacon(url, data)) {
            return;
        }
        fetch(url, {method: 'POST', body: data, keepalive: true, credentials: 'omit'}).catch(() => null);
    };

    const active = (e) => {
        // Moving the pointer counts at most every few seconds, so a busy page stays light.
        if (e && e.type === 'pointermove') {
            const now = Date.now();
            if (now - lastMove < 3000) {
                return;
            }
            lastMove = now;
        }
        lastActivity = Date.now();
    };
    EVENTS.forEach((name) => window.addEventListener(name, active, {passive: true, capture: true}));

    window.setInterval(() => {
        const visible = document.visibilityState === 'visible';
        if (visible && (Date.now() - lastActivity < idle * 1000 || mediaPlaying())) {
            seconds += TICK;
        }
        if (seconds >= max) {
            send();
        }
    }, TICK * 1000);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            send();
        } else {
            lastActivity = Date.now();
        }
    });
    window.addEventListener('pagehide', send);
};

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
 * Match my theme: read the theme's main colour in the browser and set the plugin's accent from it.
 *
 * Used when the theme has no brand colour setting the server can read. The steps are the same as
 * \local_chronifycompliance\local\palette::from_hex().
 *
 * @module     local_chronifycompliance/colors
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const INK = [13, 17, 23];
const WHITE = [255, 255, 255];
const TEXT_CONTRAST = 4.5;
const CRIT = [194, 48, 15];
const MARK_CONTRAST = 3;

/**
 * Read rgb(), rgba() or #hex.
 *
 * @param {string} value
 * @returns {number[]|null}
 */
export const parse = (value) => {
    value = (value || '').trim();
    let match = value.match(/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)(?:[\s,/]+([\d.]+%?))?\s*\)$/i);
    if (match) {
        if (match[4] !== undefined && parseFloat(match[4]) === 0) {
            return null;
        }
        return [Number(match[1]), Number(match[2]), Number(match[3])];
    }
    match = value.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if (match) {
        let hex = match[1];
        if (hex.length === 3) {
            hex = hex.split('').map((c) => c + c).join('');
        }
        return [0, 2, 4].map((i) => parseInt(hex.substr(i, 2), 16));
    }
    return null;
};

const luminance = (rgb) => {
    const channel = (value) => {
        const v = value / 255;
        return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * channel(rgb[0]) + 0.7152 * channel(rgb[1]) + 0.0722 * channel(rgb[2]);
};

const contrast = (a, b) => {
    const la = luminance(a);
    const lb = luminance(b);
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
};

const mix = (a, b, amount) => a.map((x, i) => Math.round(x + (b[i] - x) * amount));

const hex = (rgb) => '#' + rgb.map((v) => v.toString(16).padStart(2, '0')).join('');

const readsAsWarning = (rgb) => {
    const [r, g, b] = rgb.map((v) => v / 255);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const delta = max - min;
    const light = (max + min) / 2;
    if (delta < 0.0001 || light < 0.12 || light > 0.92) {
        return false;
    }
    const saturation = delta / (1 - Math.abs(2 * light - 1));
    let hue;
    if (max === r) {
        hue = 60 * ((((g - b) / delta) % 6 + 6) % 6);
    } else if (max === g) {
        hue = 60 * ((b - r) / delta + 2);
    } else {
        hue = 60 * ((r - g) / delta + 4);
    }
    return saturation > 0.35 && (hue >= 340 || hue <= 40);
};

/**
 * Accent variables from one colour.
 *
 * @param {number[]} rgb
 * @returns {Object}
 */
export const fromRgb = (rgb) => {
    if (readsAsWarning(rgb)) {
        return {'--lcc-lime': hex(INK), '--lcc-lime-on': '#ffffff', '--lcc-lime-dot': hex(INK), '--lcc-lime-soft': '#eceef1',
            '--lcc-lime-tint': '#f4f5f7'};
    }
    const on = contrast(rgb, WHITE) >= contrast(rgb, INK) ? WHITE : INK;
    for (let i = 0; i < 20 && contrast(rgb, on) < TEXT_CONTRAST; i++) {
        rgb = mix(rgb, on === WHITE ? [0, 0, 0] : WHITE, 0.08);
    }
    let soft = mix(WHITE, rgb, 0.16);
    for (let i = 0; i < 10 && contrast(soft, CRIT) < TEXT_CONTRAST; i++) {
        soft = mix(soft, WHITE, 0.2);
    }
    let dot = rgb;
    for (let i = 0; i < 20 && contrast(dot, WHITE) < MARK_CONTRAST; i++) {
        dot = mix(dot, [0, 0, 0], 0.08);
    }
    return {
        '--lcc-lime': hex(rgb),
        '--lcc-lime-on': hex(on),
        '--lcc-lime-dot': hex(dot),
        '--lcc-lime-soft': hex(soft),
        '--lcc-lime-tint': hex(mix(WHITE, rgb, 0.08)),
    };
};

/**
 * The theme's main colour: its primary button, else its CSS variables.
 *
 * @returns {number[]|null}
 */
const themeColour = () => {
    const probe = document.createElement('button');
    probe.className = 'btn btn-primary';
    probe.setAttribute('aria-hidden', 'true');
    probe.tabIndex = -1;
    probe.style.cssText = 'position:absolute;left:-9999px;top:0;';
    document.body.appendChild(probe);
    const colour = parse(getComputedStyle(probe).backgroundColor);
    probe.remove();
    if (colour) {
        return colour;
    }
    const root = getComputedStyle(document.documentElement);
    return parse(root.getPropertyValue('--bs-primary')) || parse(root.getPropertyValue('--primary'));
};

/**
 * Set the accent on the plugin frame.
 */
export const init = () => {
    const frame = document.querySelector('[data-region="lcc-app"].lcc-colors-detect');
    if (!frame) {
        return;
    }
    const colour = themeColour();
    if (colour) {
        Object.entries(fromRgb(colour)).forEach(([name, value]) => frame.style.setProperty(name, value));
    }
    frame.classList.remove('lcc-colors-detect');
};

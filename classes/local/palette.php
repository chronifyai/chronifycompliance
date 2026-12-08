<?php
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

namespace local_chronifycompliance\local;

/**
 * The plugin's accent colour: Chronify lime, the theme's main colour or one the administrator chose.
 *
 * Only the accent follows the choice. Ink, greys and the red, amber and green that carry meaning stay fixed.
 * The same steps run in amd/src/colors.js for themes whose colour is known only in the browser.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class palette {
    /** @var string Chronify lime, the default. */
    public const MODE_CHRONIFY = 'chronify';
    /** @var string Follow the theme's main colour. */
    public const MODE_THEME = 'theme';
    /** @var string A colour chosen in the settings. */
    public const MODE_CUSTOM = 'custom';
    /** @var string Ink, used as the accent when a colour would read as a warning. */
    public const INK = '#0d1117';
    /** @var array Ink accent, the same as the stylesheet's state while the browser reads the theme. */
    public const NEUTRAL = [
        '--lcc-lime' => self::INK,
        '--lcc-lime-on' => '#ffffff',
        '--lcc-lime-dot' => self::INK,
        '--lcc-lime-soft' => '#eceef1',
        '--lcc-lime-tint' => '#f4f5f7',
        '--lcc-chart' => self::INK,
    ];
    /** @var float Contrast a mark such as the logo dot needs on white (WCAG non-text). */
    public const MARK_CONTRAST = 3.0;
    /** @var string Critical red, the darkest text that sits on the soft shade. */
    public const CRIT = '#c2300f';
    /** @var float Text contrast the accent must give its label (WCAG AA). */
    public const TEXT_CONTRAST = 4.5;

    /**
     * Colour mode from the settings.
     *
     * @return string
     */
    public static function get_mode(): string {
        $mode = (string) get_config('local_chronifycompliance', 'colors');
        return in_array($mode, [self::MODE_THEME, self::MODE_CUSTOM], true) ? $mode : self::MODE_CHRONIFY;
    }

    /**
     * Accent variables for the page, or null when the stylesheet's own (lime) apply or the browser must find them.
     *
     * @param \theme_config|null $theme
     * @return array|null CSS custom property => value.
     */
    public static function for_page(?\theme_config $theme = null): ?array {
        global $PAGE;
        $mode = self::get_mode();
        if ($mode === self::MODE_CUSTOM) {
            return self::from_hex((string) get_config('local_chronifycompliance', 'customcolor'));
        }
        if ($mode === self::MODE_THEME) {
            $theme ??= $PAGE->theme;
            $brand = $theme->settings->brandcolor ?? '';
            return $brand ? self::from_hex((string) $brand) : null;
        }
        return null;
    }

    /** @var string Chart accent in the Chronify colors: the lime of the bars, dark enough for lines on white. */
    public const CHART_ACCENT = '#8db600';
    /** @var string Light grey for the last chart series. */
    public const CHART_GREY = '#b9bec5';

    /**
     * Chart colours in the plugin's colors: the accent first, then ink, red and grey. The accent follows the Plugin
     * colors setting (Chronify lime, the theme's brand color, or the custom color), darkened until it shows on white.
     * When the theme gives no brand color the browser finds it later, so charts use ink and greys then.
     *
     * @param \theme_config|null $theme
     * @return string[]
     */
    public static function chart_colours(?\theme_config $theme = null): array {
        if (self::get_mode() === self::MODE_CHRONIFY) {
            return [self::CHART_ACCENT, self::INK, self::CRIT, self::CHART_GREY];
        }
        $vars = self::for_page($theme);
        if (!$vars || $vars === self::NEUTRAL) {
            return [self::INK, '#6b7079', self::CRIT, self::CHART_GREY];
        }
        return [$vars['--lcc-lime-dot'], self::INK, self::CRIT, self::CHART_GREY];
    }

    /**
     * Inline style for the plugin frame.
     *
     * @param array|null $vars
     * @return string|null
     */
    public static function style(?array $vars): ?string {
        if (!$vars) {
            return null;
        }
        $parts = [];
        foreach ($vars as $name => $value) {
            $parts[] = $name . ': ' . $value;
        }
        return implode('; ', $parts) . ';';
    }

    /**
     * Accent, label colour on it, and two pale shades, from one colour.
     *
     * @param string $hex #rgb or #rrggbb.
     * @return array|null CSS custom property => value, null if the colour cannot be read.
     */
    public static function from_hex(string $hex): ?array {
        $rgb = self::parse($hex);
        if (!$rgb) {
            return null;
        }
        if (self::reads_as_warning($rgb)) {
            return self::NEUTRAL;
        }
        $white = [255, 255, 255];
        $ink = self::parse(self::INK);
        $on = self::contrast($rgb, $white) >= self::contrast($rgb, $ink) ? $white : $ink;
        // Darken or lighten in small steps until the label reads well on the accent.
        for ($i = 0; $i < 20 && self::contrast($rgb, $on) < self::TEXT_CONTRAST; $i++) {
            $rgb = self::mix($rgb, $on === $white ? [0, 0, 0] : $white, 0.08);
        }
        // The soft shade sits behind active rows, where red counts must still read.
        $soft = self::mix($white, $rgb, 0.16);
        for ($i = 0; $i < 10 && self::contrast($soft, self::parse(self::CRIT)) < self::TEXT_CONTRAST; $i++) {
            $soft = self::mix($soft, $white, 0.2);
        }
        // The dot in the logo is a period in the accent, darkened until it shows on white.
        $dot = $rgb;
        for ($i = 0; $i < 20 && self::contrast($dot, $white) < self::MARK_CONTRAST; $i++) {
            $dot = self::mix($dot, [0, 0, 0], 0.08);
        }
        return [
            '--lcc-lime' => self::hex($rgb),
            '--lcc-lime-on' => self::hex($on),
            '--lcc-lime-dot' => self::hex($dot),
            '--lcc-lime-soft' => self::hex($soft),
            '--lcc-lime-tint' => self::hex(self::mix($white, $rgb, 0.08)),
            '--lcc-chart' => self::hex($dot),
        ];
    }

    /**
     * Whether a colour sits with the reds and oranges that mean critical or warning.
     *
     * @param int[] $rgb
     * @return bool
     */
    public static function reads_as_warning(array $rgb): bool {
        [$r, $g, $b] = array_map(fn($v) => $v / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        $light = ($max + $min) / 2;
        if ($delta < 0.0001 || $light < 0.12 || $light > 0.92) {
            return false;
        }
        $saturation = $delta / (1 - abs(2 * $light - 1));
        if ($max === $r) {
            $hue = 60 * fmod(($g - $b) / $delta + 6, 6);
        } else if ($max === $g) {
            $hue = 60 * (($b - $r) / $delta + 2);
        } else {
            $hue = 60 * (($r - $g) / $delta + 4);
        }
        return $saturation > 0.35 && ($hue >= 340 || $hue <= 40);
    }

    /**
     * WCAG contrast ratio of two colours.
     *
     * @param int[] $a
     * @param int[] $b
     * @return float
     */
    public static function contrast(array $a, array $b): float {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * Relative luminance.
     *
     * @param int[] $rgb
     * @return float
     */
    private static function luminance(array $rgb): float {
        $channel = function (int $value): float {
            $v = $value / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
    }

    /**
     * Mix: $amount of $b into $a.
     *
     * @param int[] $a
     * @param int[] $b
     * @param float $amount 0 to 1.
     * @return int[]
     */
    private static function mix(array $a, array $b, float $amount): array {
        return array_map(fn($x, $y) => (int) round($x + ($y - $x) * $amount), $a, $b);
    }

    /**
     * Read #rgb or #rrggbb.
     *
     * @param string $hex
     * @return int[]|null
     */
    public static function parse(string $hex): ?array {
        $hex = ltrim(trim($hex), '#');
        if (preg_match('/^[0-9a-f]{3}$/i', $hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return null;
        }
        return array_map('hexdec', str_split($hex, 2));
    }

    /**
     * Write #rrggbb.
     *
     * @param int[] $rgb
     * @return string
     */
    private static function hex(array $rgb): string {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }
}

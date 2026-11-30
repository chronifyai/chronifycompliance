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

#[\PHPUnit\Framework\Attributes\CoversClass(palette::class)]
/**
 * Plugin colours: Chronify, the theme's or a custom one, always readable and never mistaken for a warning.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\local\palette
 */
final class palette_test extends \advanced_testcase {
    /**
     * Colours are read, the label colour is the readable one, and the shades are pale.
     */
    public function test_from_hex(): void {
        $blue = palette::from_hex('#0f6cbf');
        $this->assertSame('#0f6cbf', $blue['--lcc-lime']);
        $this->assertSame('#ffffff', $blue['--lcc-lime-on'], 'White text on Boost blue');
        $soft = palette::parse($blue['--lcc-lime-soft']);
        $this->assertGreaterThanOrEqual(
            palette::TEXT_CONTRAST,
            palette::contrast($soft, palette::parse(palette::CRIT)),
            'Red counts stay readable on the active row'
        );

        $lime = palette::from_hex('#C6F432');
        $this->assertSame('#c6f432', $lime['--lcc-lime']);
        $this->assertSame('#0d1117', $lime['--lcc-lime-on'], 'Ink text on lime');
        $this->assertSame('#79941e', $lime['--lcc-lime-dot'], 'The logo dot, darkened to show on white, as in the stylesheet');

        $this->assertNull(palette::from_hex('blue'));
        $this->assertSame(palette::from_hex('#fe6'), palette::from_hex('#ffee66'));
    }

    /**
     * A middle grey gives no readable label either way, so it is darkened until white text reads.
     */
    public function test_contrast_is_kept(): void {
        $vars = palette::from_hex('#7a7a7a');
        $accent = palette::parse($vars['--lcc-lime']);
        $on = palette::parse($vars['--lcc-lime-on']);
        $this->assertGreaterThanOrEqual(palette::TEXT_CONTRAST, palette::contrast($accent, $on));
        $this->assertNotSame('#7a7a7a', $vars['--lcc-lime']);
    }

    /**
     * Reds and oranges would read as critical or warning: ink is used instead. Pinks, greens and dark browns are kept.
     */
    public function test_warning_colours(): void {
        foreach (['#d9381e', '#e67e22', '#c0392b', '#ff5733'] as $hex) {
            $this->assertSame(palette::NEUTRAL, palette::from_hex($hex), $hex);
        }
        foreach (['#0f6cbf', '#2e7d32', '#6f42c1', '#e83e8c', '#3d2b1f'] as $hex) {
            $this->assertNotSame(palette::NEUTRAL, palette::from_hex($hex), $hex);
        }
    }

    /**
     * Each mode: Chronify leaves the stylesheet alone, custom uses the setting, theme reads the brand colour.
     */
    public function test_modes(): void {
        $this->resetAfterTest();
        $this->assertSame(palette::MODE_CHRONIFY, palette::get_mode());
        $this->assertNull(palette::for_page());

        set_config('colors', palette::MODE_CUSTOM, 'local_chronifycompliance');
        set_config('customcolor', '#6f42c1', 'local_chronifycompliance');
        $this->assertSame('#6f42c1', palette::for_page()['--lcc-lime']);

        set_config('colors', palette::MODE_THEME, 'local_chronifycompliance');
        set_config('brandcolor', '#2e7d32', 'theme_boost');
        $this->assertSame('#2e7d32', palette::for_page(\theme_config::load('boost'))['--lcc-lime']);
        set_config('brandcolor', '', 'theme_boost');
        $this->assertNull(palette::for_page(\theme_config::load('boost')), 'Found in the browser instead');
        $this->assertSame('--lcc-lime: #000;', palette::style(['--lcc-lime' => '#000']));

        set_config('colors', 'other', 'local_chronifycompliance');
        $this->assertSame(palette::MODE_CHRONIFY, palette::get_mode());
    }
}

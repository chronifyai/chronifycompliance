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

namespace local_chronifycompliance;

/**
 * Every string the plugin's code and templates name literally exists in the language file, and every screen has its
 * template, so no screen shows an invalid identifier or a missing template.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class strings_test extends \advanced_testcase {
    public function test_named_strings_exist(): void {
        global $CFG;
        $root = $CFG->dirroot . '/local/chronifycompliance';
        $manager = get_string_manager();
        $component = "(?:self::C|static::C|self::COMPONENT|\$component|\$c|'local_chronifycompliance')(?![\w])";
        $patterns = [
            "/get_string\(\s*'([^']+)'\s*,\s*{$component}/",
            "/\{\{#str\}\}\s*([^,\s]+)\s*,\s*local_chronifycompliance/",
            "/new\s+\\?lang_string\(\s*'([^']+)'\s*,\s*'local_chronifycompliance'/",
        ];
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (!preg_match('/\.(php|mustache)$/', $path) || preg_match('#^(dev|tests|companion|vendor)/#', $path)) {
                continue;
            }
            $text = file_get_contents($file->getPathname());
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $text, $matches);
                foreach ($matches[1] as $id) {
                    if (!$manager->string_exists($id, 'local_chronifycompliance')) {
                        $missing[] = $id . ' in ' . $path;
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_screens_have_templates(): void {
        global $CFG;
        $root = $CFG->dirroot . '/local/chronifycompliance';
        $missing = [];
        foreach (glob($root . '/classes/output/*.php') as $file) {
            $text = file_get_contents($file);
            $name = basename($file, '.php');
            if (preg_match('/implements[^{]*\\templatable/', $text) && !str_contains($text, 'named_templatable')) {
                if (!file_exists($root . '/templates/' . $name . '.mustache')) {
                    $missing[] = $name;
                }
            }
            preg_match_all("/return 'local_chronifycompliance\/([a-z0-9_]+)'/", $text, $matches);
            foreach ($matches[1] as $template) {
                if (!file_exists($root . '/templates/' . $template . '.mustache')) {
                    $missing[] = $template . ' in ' . $name;
                }
            }
        }
        $this->assertSame([], $missing);
    }
}

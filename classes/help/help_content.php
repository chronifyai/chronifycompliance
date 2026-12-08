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

namespace local_chronifycompliance\help;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\guided_fix;
use local_chronifycompliance\check\scorm_check;

/**
 * The Help content: one JSON file per section in help/<lang>/, read for the current language with English as the
 * fallback. Blocks are paragraphs (p), headings (h3), figures (screenshot, markers, numbered legend), tips, term
 * lists (dl), bullet lists (ul), related links and the check catalogue. The page and the PDF are both built from it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class help_content {
    /** @var string Folder of the content, inside the plugin. */
    public const FOLDER = '/help';
    /** @var string Folder of the screenshots, inside the plugin. */
    public const PIX = '/pix/help';

    /**
     * The sections, in order.
     *
     * @param string|null $lang Defaults to the current language.
     * @return array[] Each: id, number, title, subs, blocks.
     */
    public static function get_sections(?string $lang = null): array {
        $dir = self::folder($lang ?? current_language());
        $sections = [];
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            $section = json_decode((string) file_get_contents($file), true);
            if (is_array($section) && !empty($section['id'])) {
                $section['subs'] = $section['subs'] ?? [];
                $sections[] = $section;
            }
        }
        usort($sections, fn($a, $b) => ($a['number'] ?? 0) <=> ($b['number'] ?? 0));
        return $sections;
    }

    /**
     * Folder of a language, or English when the language has no Help yet. Regional languages fall back to their
     * parent (pt_br to pt) before English.
     *
     * @param string $lang
     * @return string
     */
    public static function folder(string $lang): string {
        $base = dirname(__DIR__, 2) . self::FOLDER;
        foreach ([$lang, strtok($lang, '_'), 'en'] as $candidate) {
            if ($candidate && preg_match('/^[a-z_]+$/', $candidate) && is_dir($base . '/' . $candidate)) {
                return $base . '/' . $candidate;
            }
        }
        return $base . '/en';
    }

    /**
     * File and size of a screenshot.
     *
     * @param string $name Image name in pix/help, without .png.
     * @return array|null Keys path, width, height; null when the image is missing.
     */
    public static function image(string $name): ?array {
        $path = dirname(__DIR__, 2) . self::PIX . '/' . clean_param($name, PARAM_ALPHANUMEXT) . '.png';
        if (!is_readable($path)) {
            return null;
        }
        [$width, $height] = getimagesize($path);
        return ['path' => $path, 'width' => (int) $width, 'height' => (int) $height];
    }

    /**
     * Every check, sorted by name: what it looks for, its pack and level, how it is fixed, and whether it is on.
     *
     * @return array[]
     */
    public static function get_checks(): array {
        $component = 'local_chronifycompliance';
        $levels = [base_check::SEVERITY_CRITICAL => 'critical', base_check::SEVERITY_WARNING => 'warning',
            base_check::SEVERITY_INFO => 'info'];
        $checks = [];
        foreach (check_registry::get_checks() as $check) {
            $level = $levels[$check->get_severity()] ?? 'info';
            $checks[] = [
                'id' => $check->get_id(),
                'name' => $check->get_name(),
                'description' => $check->get_description(),
                'pack' => $check->get_pack(),
                'packname' => base_check::get_pack_name($check->get_pack()),
                'level' => $level,
                'levelname' => get_string('severity:' . $level, $component),
                'fix' => get_string('help:fix:' . self::fix_type($check), $component),
                'expert' => \local_chronifycompliance\fixhelp\expert::name(
                    \local_chronifycompliance\fixhelp\expert::team_for_check($check->get_id())
                ),
                'enabled' => $check->is_enabled(),
                'counts' => \local_chronifycompliance\framework\counts_toward::line(
                    $check->get_id(),
                    array_keys(\local_chronifycompliance\framework\loader::get_all())
                ),
            ];
        }
        usort($checks, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $checks;
    }

    /**
     * How a check's problems are fixed: Start setup (a guided security setup), Preview fix (the plugin changes the
     * setting, with undo) or Guided fix (steps in Fix it for me).
     *
     * @param base_check $check
     * @return string setup, preview or guided.
     */
    public static function fix_type(base_check $check): string {
        if ($check instanceof guided_fix) {
            return 'setup';
        }
        if ($check instanceof scorm_check) {
            $own = (new \ReflectionMethod($check, 'preview_fix'))->getDeclaringClass()->getName() !== scorm_check::class;
            return $own || $check->recommends_settings() ? 'preview' : 'guided';
        }
        $method = new \ReflectionMethod($check, 'preview_fix');
        return $method->getDeclaringClass()->getName() !== base_check::class ? 'preview' : 'guided';
    }

    /**
     * Number of checks per pack, for the filter buttons.
     *
     * @param array[] $checks From get_checks().
     * @return array[] Each: pack, name, count; the first is All.
     */
    public static function get_pack_counts(array $checks): array {
        $out = [['pack' => '', 'name' => get_string('help:checks:all', 'local_chronifycompliance'), 'count' => count($checks)]];
        foreach (base_check::get_packs() as $pack) {
            $count = count(array_filter($checks, fn($c) => $c['pack'] === $pack));
            if ($count) {
                $out[] = ['pack' => $pack, 'name' => base_check::get_pack_name($pack), 'count' => $count];
            }
        }
        return $out;
    }

    /**
     * Section of the Help that each screen's Help link opens.
     *
     * @param string $active Key of the screen, as given to page::open().
     * @return string Anchor in help.php.
     */
    public static function anchor_for(string $active): string {
        return [
            'dashboard' => 'overview', 'completion' => 'completion', 'security' => 'security', 'reports' => 'reports',
            'data' => 'data', '' => 'start',
        ][$active] ?? $active;
    }
}

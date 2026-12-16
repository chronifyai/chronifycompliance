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

namespace local_chronifycompliance\ai;

/**
 * One read-only tool Chronify can call to answer a question.
 *
 * A tool reads the plugin's own tables through the classes the pages use, within the asker's scope. It never writes.
 * Its description and parameters are written for the model, in English, and versioned with the code.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class tool {
    /** @var string Parameter type: whole number. */
    public const INT = 'integer';
    /** @var string Parameter type: text. */
    public const TEXT = 'string';
    /** @var string Parameter type: true or false. */
    public const BOOL = 'boolean';

    /** @var string Area: the whole site (site administrators only). */
    public const AREA_SITE = 'site';
    /** @var string Area: courses. */
    public const AREA_COURSES = 'courses';
    /** @var string Area: people. */
    public const AREA_PEOPLE = 'people';
    /** @var string Area: reports. */
    public const AREA_REPORTS = 'reports';
    /** @var string Area: compliance. */
    public const AREA_COMPLIANCE = 'compliance';
    /** @var string Area: problems the checks found. */
    public const AREA_PROBLEMS = 'problems';
    /** @var string Area: messages and notifications. */
    public const AREA_MESSAGES = 'messages';
    /** @var string Area: the plugin's own Help and the question pool. */
    public const AREA_KNOWLEDGE = 'knowledge';

    /**
     * Name the model calls the tool by.
     *
     * @return string
     */
    abstract public function name(): string;

    /**
     * What the tool returns and when to use it, for the model.
     *
     * @return string
     */
    abstract public function description(): string;

    /**
     * Area of the tool.
     *
     * @return string One of the AREA_ constants.
     */
    abstract public function area(): string;

    /**
     * Read.
     *
     * @param array $args Checked arguments, see parameters().
     * @param context $context The asker.
     * @return result
     */
    abstract public function run(array $args, context $context): result;

    /**
     * Parameters.
     *
     * @return array Name => [type, description, required (bool), enum (values, optional), min, max (optional)].
     */
    public function parameters(): array {
        return [];
    }

    /**
     * Whether only people who see the whole site may call it (site figures, site checks, plugins).
     *
     * @return bool
     */
    public function site_only(): bool {
        return false;
    }

    /**
     * Whether the person may call this tool.
     *
     * @param context $context
     * @return bool
     */
    public function allowed(context $context): bool {
        return $context->scope->any() && (!$this->site_only() || $context->scope->site);
    }

    /**
     * Definition for the model: name, description and a JSON schema of the parameters.
     *
     * @return array
     */
    public function definition(): array {
        $properties = [];
        $required = [];
        foreach ($this->parameters() as $name => $p) {
            $prop = ['type' => $p[0], 'description' => $p[1]];
            if (!empty($p['enum'])) {
                $prop['enum'] = array_values($p['enum']);
            }
            foreach (['min' => 'minimum', 'max' => 'maximum'] as $key => $json) {
                if (isset($p[$key])) {
                    $prop[$json] = $p[$key];
                }
            }
            $properties[$name] = $prop;
            if (!empty($p[2])) {
                $required[] = $name;
            }
        }
        $schema = ['type' => 'object', 'properties' => (object) $properties];
        if ($required) {
            $schema['required'] = $required;
        }
        return ['name' => $this->name(), 'description' => $this->description(), 'input_schema' => $schema];
    }

    /**
     * Severity in words.
     *
     * @param int $severity One of the base_check::SEVERITY_ constants.
     * @return string critical, warning or info.
     */
    protected static function severity(int $severity): string {
        return [3 => 'critical', 2 => 'warning'][$severity] ?? 'info';
    }

    /**
     * A day in words, null for none.
     *
     * @param int $time
     * @return string|null
     */
    protected static function day(int $time): ?string {
        return $time > 0 ? userdate($time, '%d %b %Y') : null;
    }

    /**
     * The course parameter.
     *
     * @return array
     */
    protected static function course_param(): array {
        return ['course' => [self::INT, 'Course id, from find_course or another tool.', true, 'min' => 1]];
    }

    /**
     * The parameters of a tool that lists rows: page and limit.
     *
     * @return array
     */
    protected static function paging(): array {
        return [
            'page' => [self::INT, 'Page of rows, from 1.', false, 'min' => 1],
            'limit' => [self::INT, 'Rows per page, at most ' . result::MAX_ROWS . '. Default ' . result::PER_PAGE . '.', false,
                'min' => 1, 'max' => result::MAX_ROWS],
        ];
    }
}

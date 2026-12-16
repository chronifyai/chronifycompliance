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
 * The tools Chronify may call: which the asker gets, their definitions for the model, and calling one safely.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class toolbox {
    /** @var string[] Tool classes, in the order the model sees them. */
    private const TOOLS = [
        tools\site_overview::class,
        tools\score_history::class,
        tools\do_these_first::class,
        tools\courses_need_look::class,
        tools\find_course::class,
        tools\course_summary::class,
        tools\course_learners::class,
        tools\course_activities::class,
        tools\course_assessment::class,
        tools\course_engagement_time::class,
        tools\course_training::class,
        tools\course_compare::class,
        tools\course_timeline::class,
        tools\find_person::class,
        tools\person_summary::class,
        tools\list_reports::class,
        tools\run_report::class,
        tools\frameworks::class,
        tools\required_training::class,
        tools\renewals::class,
        tools\list_findings::class,
        tools\finding_detail::class,
        tools\plugins_upgrades::class,
        tools\fix_history::class,
        tools\messages_sent::class,
        tools\search_help::class,
        tools\ask_pool::class,
        tools\prepared_read::class,
        tools\propose_query::class,
    ];

    /**
     * Every tool.
     *
     * @return tool[] Name => tool.
     */
    public static function all(): array {
        $out = [];
        foreach (self::TOOLS as $class) {
            $tool = new $class();
            $out[$tool->name()] = $tool;
        }
        return $out;
    }

    /**
     * The tools the asker may call.
     *
     * @param context $context
     * @return tool[] Name => tool.
     */
    public static function for_context(context $context): array {
        // Only tools that read sections and features in use.
        return array_filter(
            self::all(),
            fn(tool $t) => \local_chronifycompliance\local\features::tool_on($t->name()) && $t->allowed($context)
        );
    }

    /**
     * Definitions of the asker's tools, for the model.
     *
     * @param context $context
     * @return array[]
     */
    public static function definitions(context $context): array {
        return array_values(array_map(fn(tool $t) => $t->definition(), self::for_context($context)));
    }

    /**
     * Call a tool. Never throws: a wrong call, or something the asker may not see, comes back as a result.
     *
     * @param string $name
     * @param array $args As the model sent them.
     * @param context $context
     * @return result
     */
    public static function call(string $name, array $args, context $context): result {
        $tool = self::all()[$name] ?? null;
        if (!$tool) {
            return result::error('No tool is called ' . $name . '.');
        }
        if (!\local_chronifycompliance\local\features::tool_on($name) || !$tool->allowed($context)) {
            return result::unavailable();
        }
        $clean = self::clean($tool, $args);
        if (is_string($clean)) {
            return result::error($clean);
        }
        try {
            return $tool->run($clean, $context);
        } catch (unavailable $e) {
            return result::unavailable();
        } catch (\Throwable $e) {
            debugging('Chronify tool ' . $name . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            return result::error('The tool could not read this. Try other arguments or another tool.');
        }
    }

    /**
     * Check and convert arguments against the tool's parameters; others are dropped.
     *
     * @param tool $tool
     * @param array $args
     * @return array|string The arguments, or what is wrong with them.
     */
    public static function clean(tool $tool, array $args): array|string {
        $out = [];
        foreach ($tool->parameters() as $name => $p) {
            if (!array_key_exists($name, $args) || $args[$name] === null || $args[$name] === '') {
                if (!empty($p[2])) {
                    return 'Missing ' . $name . '.';
                }
                continue;
            }
            $value = $args[$name];
            switch ($p[0]) {
                case tool::INT:
                    if (!is_numeric($value) || (int) $value != $value) {
                        return $name . ' must be a whole number.';
                    }
                    $value = (int) $value;
                    if (isset($p['min']) && $value < $p['min'] || isset($p['max']) && $value > $p['max']) {
                        return $name . ' is out of range.';
                    }
                    break;
                case tool::BOOL:
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($value === null) {
                        return $name . ' must be true or false.';
                    }
                    break;
                default:
                    if (!is_scalar($value)) {
                        return $name . ' must be text.';
                    }
                    $value = \core_text::substr(trim(clean_param((string) $value, PARAM_TEXT)), 0, 200);
            }
            if (!empty($p['enum']) && !in_array($value, $p['enum'], true)) {
                return $name . ' must be one of: ' . implode(', ', $p['enum']) . '.';
            }
            $out[$name] = $value;
        }
        return $out;
    }
}

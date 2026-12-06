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

/**
 * Library callbacks for Chronify.Compliance.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Site checks of the given pack as core checks, without the ones that read core's own checks (that would
 * run them in a loop).
 *
 * @param string $pack
 * @return \core\check\check[]
 */
function local_chronifycompliance_core_checks(string $pack): array {
    $checks = [];
    $sitechecks = \local_chronifycompliance\check\check_registry::get_checks(
        [\local_chronifycompliance\check\base_check::SCOPE_SITE],
        false,
        [$pack]
    );
    foreach ($sitechecks as $check) {
        if ($check instanceof \local_chronifycompliance\check\core_import_check) {
            continue;
        }
        $checks[] = new \local_chronifycompliance\check\core_check_adapter($check);
    }
    return $checks;
}

/**
 * Site and performance checks shown on Site administration > Reports > System status.
 *
 * @return \core\check\check[]
 */
function local_chronifycompliance_status_checks(): array {
    return local_chronifycompliance_core_checks(\local_chronifycompliance\check\base_check::PACK_SITE);
}

/**
 * Security checks shown on Site administration > Reports > Security checks.
 *
 * @return \core\check\check[]
 */
function local_chronifycompliance_security_checks(): array {
    return local_chronifycompliance_core_checks(\local_chronifycompliance\check\base_check::PACK_SECURITY);
}

/**
 * Add "Course report" to the course navigation (the "More" menu in Boost).
 *
 * @param navigation_node $navigation Course administration node.
 * @param stdClass $course
 * @param context $context
 */
function local_chronifycompliance_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (
        (int) $course->id === (int) SITEID || !has_any_capability(['local/chronifycompliance:viewcoursereport',
        'local/chronifycompliance:viewcategoryreport'], $context)
    ) {
        return;
    }
    $navigation->add(
        get_string('report:navigation', 'local_chronifycompliance'),
        new moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id, 'from' => 'course']),
        navigation_node::TYPE_SETTING,
        null,
        'local_chronifycompliance_report',
        new pix_icon('i/report', '')
    );
}

/**
 * The Ask button in the top bar, for people who can see the plugin: it opens Ask from any page of the site.
 *
 * @param renderer_base $renderer
 * @return string
 */
function local_chronifycompliance_render_navbar_output(renderer_base $renderer): string {
    if (!\local_chronifycompliance\local\page::show_primary_item()) {
        return '';
    }
    return $renderer->render_from_template('local_chronifycompliance/ask_topbar', [
        'url' => (new moodle_url('/local/chronifycompliance/index.php', null, 'ask'))->out(false),
    ]);
}

/**
 * User preferences of the plugin: when each invitation was dismissed.
 *
 * @return array
 */
function local_chronifycompliance_user_preferences(): array {
    $preferences = [];
    foreach (\local_chronifycompliance\output\invitation::KEYS as $key) {
        $preferences[\local_chronifycompliance\output\invitation::preference($key)] = [
            'type' => PARAM_INT,
            'null' => NULL_NOT_ALLOWED,
            'default' => 0,
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ];
    }
    $preferences[\local_chronifycompliance\ask\recent::PREFERENCE] = [
        'type' => PARAM_RAW,
        'null' => NULL_ALLOWED,
        'default' => null,
        'permissioncallback' => [core_user::class, 'is_current_user'],
    ];
    return $preferences;
}

/**
 * The Fix it for me panel, one view at a time (core/fragment).
 *
 * @param array $args Keys findingid, view, for the result view state and others, for the email scope (criticals or
 *     control), team and section (criticals), framework and control (control).
 * @return string HTML
 */
function local_chronifycompliance_output_fragment_fixhelp(array $args): string {
    global $OUTPUT;
    $finding = \local_chronifycompliance\local\finding_store::get((int) ($args['findingid'] ?? 0));
    \local_chronifycompliance\local\access::require_finding_capability($finding, 'viewcoursereport');
    $view = clean_param($args['view'] ?? 'choose', PARAM_ALPHA);
    $extra = [
        'state' => clean_param($args['state'] ?? '', PARAM_ALPHA),
        'others' => clean_param($args['others'] ?? 0, PARAM_INT),
        'scope' => clean_param($args['scope'] ?? '', PARAM_ALPHA),
        'team' => clean_param($args['team'] ?? '', PARAM_ALPHA),
        'section' => clean_param($args['section'] ?? '', PARAM_ALPHA),
        'framework' => clean_param($args['framework'] ?? '', PARAM_ALPHANUMEXT),
        'control' => clean_param($args['control'] ?? '', PARAM_TEXT),
    ];
    return $OUTPUT->render_from_template(
        'local_chronifycompliance/fix_help',
        \local_chronifycompliance\output\fix_help::export($finding, $view, $extra)
    );
}

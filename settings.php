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
 * Admin settings for Chronify.Compliance.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_dashboard',
    new lang_string('dashboard:title', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/index.php'),
    'local/chronifycompliance:viewsitereport'
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_completion',
    new lang_string('nav:completion', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/completion.php'),
    'local/chronifycompliance:viewsitereport',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_security',
    new lang_string('nav:security', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/security.php'),
    'local/chronifycompliance:viewsitereport',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_reports',
    new lang_string('nav:reports', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/reports.php'),
    'local/chronifycompliance:viewsitereport',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_askwords',
    new lang_string('ask:words:title', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/askwords.php'),
    'local/chronifycompliance:viewsitereport',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_data',
    new lang_string('nav:data', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/data.php'),
    'local/chronifycompliance:viewsitereport',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_help',
    new lang_string('nav:help', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/help.php'),
    'local/chronifycompliance:viewsitereport',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_setup',
    new lang_string('setup', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/setup.php'),
    'local/chronifycompliance:runscan',
    true
));
$ADMIN->add('reports', new admin_externalpage(
    'local_chronifycompliance_components',
    new lang_string('components', 'local_chronifycompliance'),
    new moodle_url('/local/chronifycompliance/components.php'),
    'moodle/site:config',
    true
));

if ($hassiteconfig) {
    $component = 'local_chronifycompliance';
    $ADMIN->add('localplugins', new admin_category(
        'local_chronifycompliance_category',
        new lang_string('pluginname', $component)
    ));
    $ADMIN->add('local_chronifycompliance_category', new admin_externalpage(
        'local_chronifycompliance_renewals',
        new lang_string('renewals:title', $component),
        new moodle_url('/local/chronifycompliance/renewals.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('local_chronifycompliance_category', new admin_externalpage(
        'local_chronifycompliance_terms',
        new lang_string('terms:title', $component),
        new moodle_url('/local/chronifycompliance/terms.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('local_chronifycompliance_category', new admin_externalpage(
        'local_chronifycompliance_required',
        new lang_string('required:title', $component),
        new moodle_url('/local/chronifycompliance/required.php'),
        'moodle/site:config'
    ));

    // General settings.
    $settings = new admin_settingpage('local_chronifycompliance', new lang_string('settings:general', $component));
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            "{$component}/colorsheading",
            new lang_string('settings:colors', $component),
            ''
        ));
        $settings->add(new admin_setting_configselect(
            "{$component}/colors",
            new lang_string('settings:colors:mode', $component),
            new lang_string('settings:colors:mode_desc', $component),
            \local_chronifycompliance\local\palette::MODE_CHRONIFY,
            [
                \local_chronifycompliance\local\palette::MODE_CHRONIFY => new lang_string('settings:colors:chronify', $component),
                \local_chronifycompliance\local\palette::MODE_THEME => new lang_string('settings:colors:theme', $component),
                \local_chronifycompliance\local\palette::MODE_CUSTOM => new lang_string('settings:colors:custom', $component),
            ]
        ));
        $settings->add(new admin_setting_configcolourpicker(
            "{$component}/customcolor",
            new lang_string('settings:colors:customcolor', $component),
            new lang_string('settings:colors:customcolor_desc', $component),
            '#c6f432'
        ));
        $settings->hide_if(
            "{$component}/customcolor",
            "{$component}/colors",
            'neq',
            \local_chronifycompliance\local\palette::MODE_CUSTOM
        );

        // Access: advisor cohorts, for advisors who are not given the mentor role person by person.
        $settings->add(new admin_setting_heading(
            "{$component}/accessheading",
            new lang_string('settings:access', $component),
            new lang_string('settings:access_desc', $component)
        ));
        $cohorts = [];
        foreach ($DB->get_records('cohort', null, 'name', 'id, name, contextid') as $cohort) {
            $cohorts[$cohort->id] = format_string($cohort->name, true, ['context' => context::instance_by_id($cohort->contextid)]);
        }
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/" . \local_chronifycompliance\teacher\block::SETTING,
            new lang_string('settings:teacherpanel', $component),
            new lang_string('settings:teacherpanel_desc', $component),
            0
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/" . \local_chronifycompliance\teacher\block::SETTING_MY,
            new lang_string('settings:teacherpanelmy', $component),
            new lang_string('settings:teacherpanelmy_desc', $component),
            0
        ));
        $settings->add(new admin_setting_configmultiselect(
            "{$component}/" . \local_chronifycompliance\local\scope::COHORT_SETTING,
            new lang_string('settings:advisorcohorts', $component),
            new lang_string('settings:advisorcohorts_desc', $component),
            [],
            $cohorts
        ));

        $settings->add(new admin_setting_heading(
            "{$component}/scanheading",
            new lang_string('settings:scanning', $component),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/autoreaudit",
            new lang_string('settings:autoreaudit', $component),
            new lang_string('settings:autoreaudit_desc', $component),
            0
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/scanbatchsize",
            new lang_string('settings:scanbatchsize', $component),
            new lang_string('settings:scanbatchsize_desc', $component),
            20,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            "{$component}/loadheading",
            new lang_string('settings:load', $component),
            new lang_string('settings:load_desc', $component)
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/paused",
            new lang_string('settings:paused', $component),
            new lang_string('settings:paused_desc', $component),
            0
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/scanpace",
            new lang_string('settings:scanpace', $component),
            new lang_string('settings:scanpace_desc', $component),
            30,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/inlineanalysismb",
            new lang_string('settings:inlineanalysismb', $component),
            new lang_string('settings:inlineanalysismb_desc', $component),
            10,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/packagesperrun",
            new lang_string('settings:packagesperrun', $component),
            new lang_string('settings:packagesperrun_desc', $component),
            10,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/packagehours",
            new lang_string('settings:packagehours', $component),
            new lang_string('settings:packagehours_desc', $component),
            '',
            '/^(\s*\d{1,2}\s*-\s*\d{1,2}\s*)?$/'
        ));

        // Data layer refresh.
        $settings->add(new admin_setting_heading(
            "{$component}/refreshheading",
            new lang_string('settings:refresh', $component),
            new lang_string('settings:refresh_desc', $component)
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/refreshhours",
            new lang_string('settings:refreshhours', $component),
            new lang_string('settings:refreshhours_desc', $component),
            \local_chronifycompliance\data\refresher::DEFAULT_HOURS,
            '/^(\s*\d{1,2}\s*-\s*\d{1,2}\s*)?$/'
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/refreshbatch",
            new lang_string('settings:refreshbatch', $component),
            new lang_string('settings:refreshbatch_desc', $component),
            \local_chronifycompliance\data\refresher::DEFAULT_BATCH,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/refreshpace",
            new lang_string('settings:refreshpace', $component),
            new lang_string('settings:refreshpace_desc', $component),
            \local_chronifycompliance\data\refresher::DEFAULT_PACE,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/refreshfirstload",
            new lang_string('settings:refreshfirstload', $component),
            new lang_string('settings:refreshfirstload_desc', $component),
            \local_chronifycompliance\data\datasets\activity::DEFAULT_FIRSTLOAD,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/refreshkeep",
            new lang_string('settings:refreshkeep', $component),
            new lang_string('settings:refreshkeep_desc', $component),
            \local_chronifycompliance\data\datasets\activity::DEFAULT_KEEP,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/sessiongap",
            new lang_string('settings:sessiongap', $component),
            new lang_string('settings:sessiongap_desc', $component),
            \local_chronifycompliance\data\datasets\sessions::DEFAULT_GAP,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/attendancethreshold",
            new lang_string('settings:attendancethreshold', $component),
            new lang_string('settings:attendancethreshold_desc', $component),
            \local_chronifycompliance\data\datasets\attendance::DEFAULT_THRESHOLD,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/refreshbudget",
            new lang_string('settings:refreshbudget', $component),
            new lang_string('settings:refreshbudget_desc', $component),
            \local_chronifycompliance\data\refresher::DEFAULT_BUDGET,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            "{$component}/siteheading",
            new lang_string('settings:sitechecks', $component),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/completiontaskmaxage",
            new lang_string('settings:completiontaskmaxage', $component),
            new lang_string('settings:completiontaskmaxage_desc', $component),
            60,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/cronmaxage",
            new lang_string('settings:cronmaxage', $component),
            new lang_string('settings:cronmaxage_desc', $component),
            15,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            "{$component}/scormheading",
            new lang_string('settings:scorm', $component),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/maxpackagesize",
            new lang_string('settings:maxpackagesize', $component),
            new lang_string('settings:maxpackagesize_desc', $component),
            2048,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/evidencesample",
            new lang_string('settings:evidencesample', $component),
            new lang_string('settings:evidencesample_desc', $component),
            200,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/popupfulltab",
            new lang_string('settings:popupfulltab', $component),
            new lang_string('settings:popupfulltab_desc', $component),
            0
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/targetstartup",
            new lang_string('settings:targetstartup', $component),
            new lang_string('settings:targetstartup_desc', $component),
            5,
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/targetslide",
            new lang_string('settings:targetslide', $component),
            new lang_string('settings:targetslide_desc', $component),
            2,
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/videoheadroom",
            new lang_string('settings:videoheadroom', $component),
            new lang_string('settings:videoheadroom_desc', $component),
            1.5,
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/heavythreshold",
            new lang_string('settings:heavythreshold', $component),
            new lang_string('settings:heavythreshold_desc', $component),
            10,
            PARAM_FLOAT
        ));

        $settings->add(new admin_setting_heading(
            "{$component}/linksheading",
            new lang_string('settings:links', $component),
            new lang_string('settings:links_desc', $component)
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/linkcheck",
            new lang_string('settings:linkcheck', $component),
            new lang_string('settings:linkcheck_desc', $component),
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/linkautonew",
            new lang_string('settings:linkautonew', $component),
            new lang_string('settings:linkautonew_desc', $component),
            0
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/linkautodays",
            new lang_string('settings:linkautodays', $component),
            new lang_string('settings:linkautodays_desc', $component),
            30,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/linkmaxurls",
            new lang_string('settings:linkmaxurls', $component),
            new lang_string('settings:linkmaxurls_desc', $component),
            500,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/linktimeout",
            new lang_string('settings:linktimeout', $component),
            new lang_string('settings:linktimeout_desc', $component),
            8,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/linkcachehours",
            new lang_string('settings:linkcachehours', $component),
            new lang_string('settings:linkcachehours_desc', $component),
            24,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            "{$component}/linkmaxfilemb",
            new lang_string('settings:linkmaxfilemb', $component),
            new lang_string('settings:linkmaxfilemb_desc', $component),
            20,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            "{$component}/notifyheading",
            new lang_string('settings:display', $component),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/showbanner",
            new lang_string('settings:showbanner', $component),
            new lang_string('settings:showbanner_desc', $component),
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/notifyteachers",
            new lang_string('settings:notifyteachers', $component),
            new lang_string('settings:notifyteachers_desc', $component),
            0
        ));
        $managerfields = ['' => new lang_string('settings:managerfield_none', $component)];
        if (!during_initial_install()) {
            foreach ($DB->get_records('user_info_field', ['datatype' => 'text'], 'sortorder', 'shortname, name') as $field) {
                $managerfields[$field->shortname] = format_string($field->name);
            }
        }
        $settings->add(new admin_setting_configselect(
            "{$component}/" . \local_chronifycompliance\course\message::MANAGER_SETTING,
            new lang_string('settings:managerfield', $component),
            new lang_string('settings:managerfield_desc', $component),
            '',
            $managerfields
        ));
        $settings->add(new admin_setting_configcheckbox(
            "{$component}/invitations",
            new lang_string('settings:invitations', $component),
            new lang_string('settings:invitations_desc', $component),
            1
        ));
    }
    $ADMIN->add('local_chronifycompliance_category', $settings);

    // Risk score of the Course progress report, and when someone is at risk in the User access report.
    $riskpage = new admin_settingpage('local_chronifycompliance_risk', new lang_string('settings:risk', $component));
    if ($ADMIN->fulltree) {
        $defaults = \local_chronifycompliance\report\risk_score::DEFAULTS;
        $groups = [
            'riskparts' => ['risk_missed_points', 'risk_missed_count', 'risk_access_points', 'risk_access_days',
                'risk_quiz_points', 'risk_quiz_gap', 'risk_pace_points', 'risk_pace_gap', 'risk_notstarted_points',
                'risk_quiet_points', 'risk_quiet_days', 'risk_weekone_points', 'risk_weekone_days'],
            'riskbands' => ['risk_band_medium', 'risk_band_high'],
            'riskaccess' => ['access_risk_days'],
        ];
        foreach ($groups as $heading => $names) {
            $riskpage->add(new admin_setting_heading(
                "{$component}/{$heading}",
                new lang_string('settings:' . $heading, $component),
                new lang_string('settings:' . $heading . '_desc', $component)
            ));
            foreach ($names as $name) {
                $riskpage->add(new admin_setting_configtext(
                    "{$component}/{$name}",
                    new lang_string('settings:' . $name, $component),
                    new lang_string('settings:' . $name . '_desc', $component),
                    $defaults[$name],
                    PARAM_INT,
                    6
                ));
            }
        }
    }
    $ADMIN->add('local_chronifycompliance_category', $riskpage);

    // Time tracking.
    $timepage = new admin_settingpage('local_chronifycompliance_timetracking', new lang_string('settings:time', $component));
    if ($ADMIN->fulltree) {
        $timepage->add(new admin_setting_heading(
            "{$component}/timeheading",
            '',
            new lang_string('settings:time_desc', $component)
        ));
        $timepage->add(new admin_setting_configcheckbox(
            "{$component}/timetracking",
            new lang_string('settings:timetracking', $component),
            new lang_string('settings:timetracking_desc', $component),
            1
        ));
        $timepage->add(new admin_setting_configcheckbox(
            "{$component}/timetrackingadmins",
            new lang_string('settings:timetrackingadmins', $component),
            new lang_string('settings:timetrackingadmins_desc', $component),
            0
        ));
        $choices = [];
        foreach (\local_chronifycompliance\local\timetrack::RETENTION_CHOICES as $days) {
            $choices[$days] = new lang_string('settings:timeretention:years', $component, $days / 365);
        }
        $timepage->add(new admin_setting_configselect(
            "{$component}/timeretention",
            new lang_string('settings:timeretention', $component),
            new lang_string('settings:timeretention_desc', $component),
            \local_chronifycompliance\local\timetrack::DEFAULT_RETENTION,
            $choices
        ));
    }
    $ADMIN->add('local_chronifycompliance_category', $timepage);

    // Per-check settings.
    $checkspage = new admin_settingpage('local_chronifycompliance_checks', new lang_string('settings:checks', $component));
    if ($ADMIN->fulltree) {
        $checksbypack = \local_chronifycompliance\check\check_registry::get_checks_by_pack();
        $checks = array_merge(...array_values($checksbypack));
        if (!$checks) {
            $checkspage->add(new admin_setting_heading(
                "{$component}/nochecks",
                '',
                new lang_string('settings:nochecks', $component)
            ));
        }
        $severities = [
            0 => new lang_string('settings:severitydefault', $component),
            \local_chronifycompliance\check\base_check::SEVERITY_INFO => new lang_string('severity:info', $component),
            \local_chronifycompliance\check\base_check::SEVERITY_WARNING => new lang_string('severity:warning', $component),
            \local_chronifycompliance\check\base_check::SEVERITY_CRITICAL => new lang_string('severity:critical', $component),
        ];
        foreach ($checksbypack as $pack => $packchecks) {
            if (!$packchecks) {
                continue;
            }
            $checkspage->add(new admin_setting_heading(
                "{$component}/packheading_{$pack}",
                \local_chronifycompliance\check\base_check::get_pack_name($pack),
                new lang_string('settings:packchecks', $component, count($packchecks))
            ));
            foreach ($packchecks as $id => $check) {
                $checkspage->add(new admin_setting_heading(
                    "{$component}/checkheading_{$id}",
                    $check->get_name(),
                    $check->get_description()
                ));
                // Changes apply to the stored findings at once, not only after the next audit of each course.
                $enabled = new admin_setting_configcheckbox(
                    "{$component}/enabled_{$id}",
                    new lang_string('settings:checkenabled', $component),
                    '',
                    1
                );
                $enabled->set_updatedcallback('local_chronifycompliance\\local\\finding_store::setting_changed');
                $checkspage->add($enabled);
                $severity = new admin_setting_configselect(
                    "{$component}/severity_{$id}",
                    new lang_string('settings:checkseverity', $component),
                    new lang_string(
                        'settings:checkseverity_desc',
                        $component,
                        $severities[$check->get_default_severity()]->out()
                    ),
                    0,
                    $severities
                );
                $severity->set_updatedcallback('local_chronifycompliance\\local\\finding_store::setting_changed');
                $checkspage->add($severity);
            }
        }
    }
    $ADMIN->add('local_chronifycompliance_category', $checkspage);
}

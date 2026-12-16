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
 * Notifications: what the plugin tells administrators, teachers, learners, managers and the compliance contact, and
 * when. Each one is off until turned on here, except the two critical alerts for administrators.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login(null, false);

use local_chronifycompliance\notify\notification;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;
use local_chronifycompliance\output\notifications_view;

$component = 'local_chronifycompliance';
$filter = optional_param('f', 'all', PARAM_ALPHA);
if (!in_array($filter, array_merge(['all', 'on'], notification::AUDIENCES), true)) {
    $filter = 'all';
}
$tab = optional_param('tab', 'dashboard', PARAM_ALPHA);
if (!in_array($tab, notifications_view::TABS, true)) {
    $tab = 'dashboard';
}
$edit = optional_param('edit', '', PARAM_ALPHANUMEXT);
$options = [
    'preview' => optional_param('preview', 0, PARAM_INT),
    'choose' => optional_param('choose', 0, PARAM_BOOL),
    'text' => optional_param('text', 0, PARAM_BOOL),
    'courses' => optional_param('courses', 0, PARAM_BOOL),
];
$context = \local_chronifycompliance\local\page::setup_site(
    notifications_view::url(['tab' => $tab, 'f' => $filter, 'edit' => $edit] + $options),
    get_string('notify:title', $component),
    notifications_view::CAPABILITY
);
\local_chronifycompliance\local\features::require('notifications');
if ($tab === 'sequences') {
    \local_chronifycompliance\local\features::require('sequences');
}
$back = notifications_view::url(['f' => $filter]);

$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'contacts' && confirm_sesskey()) {
    $found = \local_chronifycompliance\output\notifications_coverage::save_contacts(
        optional_param_array('contacts', [], PARAM_INT),
        optional_param('email', '', PARAM_RAW_TRIMMED)
    );
    redirect(notifications_view::url(['tab' => 'coverage']), get_string(
        $found ? 'notify:cov:saved' : 'notify:cov:noemail',
        $component
    ), null, $found ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING);
}
if ($action === 'pause' && confirm_sesskey()) {
    set_config(registry::PAUSED, registry::paused() ? 0 : 1, $component);
    \local_chronifycompliance\notify\dashboard::needs_look();
    redirect(notifications_view::url(['tab' => 'dashboard']), get_string(registry::paused() ? 'notify:dash:pausedon'
        : 'notify:dash:pausedoff', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'skip' && confirm_sesskey()) {
    $n = registry::get(required_param('id', PARAM_ALPHANUMEXT));
    if ($n && notifications_view::can_switch($n)) {
        registry::save($n, ['settings' => ['skip' => required_param('time', PARAM_INT)]]);
    }
    redirect(notifications_view::url(['tab' => 'dashboard']));
}
if (str_starts_with($action, 'seq') && confirm_sesskey()) {
    $here = \local_chronifycompliance\output\notifications_sequences::class;
    if ($action === 'seqsite') {
        if (!$here::can_switch()) {
            throw new required_capability_exception($context, notifications_view::LEARNER_CAPABILITY, 'nopermissions', '');
        }
        $on = !\local_chronifycompliance\notify\sequences\sequence::site_on();
        set_config(\local_chronifycompliance\notify\sequences\sequence::SITE_SETTING, (int) $on, $component);
        redirect(
            $here::url(),
            get_string($on ? 'seq:siteturnedon' : 'seq:siteturnedoff', $component),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $id = required_param('id', PARAM_ALPHANUMEXT);
    $s = \local_chronifycompliance\notify\sequences\membership::get(preg_replace('/^seq/', '', $id));
    if (!$s) {
        throw new moodle_exception('invalidparameter');
    }
    if ($action === 'seqtoggle') {
        if (!$here::can_switch()) {
            throw new required_capability_exception($context, notifications_view::LEARNER_CAPABILITY, 'nopermissions', '');
        }
        registry::save($s, ['enabled' => !registry::rule($s)->enabled]);
        redirect($here::url());
    }
    $step = optional_param('step', 1, PARAM_INT);
    $posted = [
        'wait' => optional_param('wait', null, PARAM_INT),
        'to' => optional_param('to', '', PARAM_ALPHA),
        'usual' => optional_param('usual', 0, PARAM_BOOL),
        'noweekends' => optional_param('noweekends', 0, PARAM_BOOL),
        'enabled' => optional_param('enabled', 0, PARAM_BOOL),
    ];
    $message = optional_param('message', null, PARAM_RAW);
    if ($message !== null) {
        $posted['message'] = $message;
        $posted['subject'] = optional_param('subject', '', PARAM_TEXT);
    }
    if (optional_param('chosecourses', 0, PARAM_BOOL)) {
        $posted['courseids'] = optional_param_array('courseids', [], PARAM_INT);
    }
    $previewuser = optional_param('previewuser', 0, PARAM_INT);
    if ($action === 'seqaddstep') {
        $here::save($s, $step, $posted);
        $new = $here::add_step($s);
        redirect($here::url(['edit' => $s->get_key(), 'step' => $new, 'preview' => $previewuser]));
    }
    if ($action === 'seqtest') {
        $settings = $here::save($s, $step, $posted);
        $user = $DB->get_record('user', ['id' => $previewuser, 'deleted' => 0]) ?: $USER;
        $item = $s->sample($user);
        $item->a['step'] = max(1, $step);
        $item->level = max(1, $step);
        $sent = sender::send($s, $item, $USER, $settings, true);
        redirect(
            $here::url(['edit' => $s->get_key(), 'step' => $step, 'preview' => $previewuser]),
            get_string($sent ? 'notify:edit:testsent' : 'notify:edit:testfailed', $component),
            null,
            $sent ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
        );
    }
    if ($action === 'seqsave') {
        $here::save($s, $step, $posted);
        redirect(
            $here::url(),
            get_string('notify:edit:saved', $component, $s->get_name()),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}
if ($tab === 'log' && optional_param('export', 0, PARAM_BOOL)) {
    (new \local_chronifycompliance\output\notifications_log(optional_param('days', 30, PARAM_INT)))->download();
    die();
}
if ($action !== '' && confirm_sesskey()) {
    $n = registry::get(required_param('id', PARAM_ALPHANUMEXT));
    if (!$n) {
        throw new moodle_exception('invalidparameter');
    }
    $rule = registry::rule($n);
    if ($action === 'toggle') {
        if (!notifications_view::can_switch($n)) {
            throw new required_capability_exception($context, notifications_view::LEARNER_CAPABILITY, 'nopermissions', '');
        }
        registry::save($n, ['enabled' => !$rule->enabled]);
        redirect($back);
    }
    // The settings in the panel, saved or not.
    $settings = $rule->settings;
    $settings['hour'] = min(23, max(0, optional_param('hour', $settings['hour'], PARAM_INT)));
    $settings['weekday'] = min(7, max(1, optional_param('weekday', $settings['weekday'], PARAM_INT)));
    $limit = optional_param('limit', $settings['limit'], PARAM_INT);
    $settings['limit'] = in_array($limit, $n->get_limit_choices(), true) ? $limit : $settings['limit'];
    $settings['weekends'] = !optional_param('noweekends', 0, PARAM_BOOL);
    $settings['stop'] = optional_param('stop', 0, PARAM_BOOL);
    foreach (array_keys($n->get_options()) as $key) {
        $settings[$key] = optional_param('opt_' . $key, 0, PARAM_BOOL);
    }
    $text = optional_param('message', null, PARAM_RAW);
    if ($text !== null) {
        // From the rich text editor: cleaned before it is kept (and again whenever it is sent or previewed).
        $text = \local_chronifycompliance\local\richtext::clean(core_text::substr($text, 0, 20000));
        $standard = \local_chronifycompliance\local\richtext::from_plain($n->get_standard_text());
        $settings['text'] = $text === $standard ? '' : $text;
        $settings['textformat'] = 'html';
    }
    if (optional_param('chosecourses', 0, PARAM_BOOL)) {
        $settings['courses'] = array_values(array_filter(optional_param_array('courseids', [], PARAM_INT)));
    }
    $previewuser = optional_param('previewuser', 0, PARAM_INT);
    $here = notifications_view::url(['f' => $filter, 'edit' => $n->get_id(), 'preview' => $previewuser]);
    if ($action === 'test') {
        registry::save($n, ['settings' => $settings]);
        [, $item] = notifications_view::preview_for($n, $settings, $previewuser);
        $sent = sender::send($n, $item, $USER, $settings, true);
        redirect(
            $here,
            get_string($sent ? 'notify:edit:testsent' : 'notify:edit:testfailed', $component),
            null,
            $sent ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
        );
    }
    if ($action === 'save') {
        $changes = ['settings' => $settings];
        if (notifications_view::can_switch($n)) {
            $changes['enabled'] = optional_param('enabled', 0, PARAM_BOOL);
        }
        registry::save($n, $changes);
        redirect(
            $back,
            get_string('notify:edit:saved', $component, $n->get_name()),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

if ($edit !== '' && !registry::get($edit) && $tab !== 'sequences') {
    $edit = '';
}
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('notifications');
echo match ($tab) {
    'dashboard' => $OUTPUT->render(new \local_chronifycompliance\output\notifications_dashboard()),
    'sequences' => $OUTPUT->render(new \local_chronifycompliance\output\notifications_sequences(
        optional_param('edit', '', PARAM_ALPHA),
        ['step' => optional_param('step', 1, PARAM_INT)] + $options
    )),
    'log' => $OUTPUT->render(new \local_chronifycompliance\output\notifications_log(optional_param('days', 30, PARAM_INT))),
    'coverage' => $OUTPUT->render(new \local_chronifycompliance\output\notifications_coverage(
        optional_param('who', '', PARAM_ALPHA),
        optional_param('contacts', 0, PARAM_BOOL)
    )),
    default => $OUTPUT->render(new notifications_view($filter, $edit, $options)),
};
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();

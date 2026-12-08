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
 * Development tool: load test of notifications on a large site.
 *
 * Sends one notification to the given number of learners through the ad hoc task send_notification, as a scheduled
 * notification does, and reports the time and the messages a second. Then removes everything it wrote: the sent
 * log row, what was told to whom, and the notifications in Moodle itself.
 * Not part of the plugin release.
 *
 * Usage, from the Moodle directory:
 *   php local/chronifycompliance/dev/measure-notify.php --users=10000
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;

[$options] = cli_get_params(['users' => 10000, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "php local/chronifycompliance/dev/measure-notify.php --users=10000\n";
    exit(0);
}
\core\session\manager::set_user(get_admin());
$userids = array_map('intval', array_keys($DB->get_records_select(
    'user',
    'deleted = 0 AND suspended = 0 AND id > 2',
    [],
    'id',
    'id',
    0,
    (int) $options['users']
)));

/**
 * The notification used for the test: one item per learner, through the provider of Required training due soon.
 */
class measure_notification extends notification {
    /** @var int[] */
    public static array $users = [];

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'loadtest';
    }

    /**
     * Learners.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::LEARNER;
    }

    /**
     * Scheduled.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Provider.
     *
     * @return string
     */
    public function get_provider(): string {
        return 'nduesoon';
    }

    /**
     * One item per learner.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $url = new moodle_url('/my/');
        return array_map(fn($id) => new item('load' . $id, [$id], ['course' => 'Load test', 'duedate' => 'today',
            'duein' => 'today', 'progress' => 0], $url), self::$users);
    }

    /**
     * Words without language strings of their own.
     *
     * @param item $item
     * @param stdClass $user
     * @param array $settings
     * @return array
     */
    public function compose(item $item, stdClass $user, array $settings): array {
        return ['subject' => 'Load test', 'text' => 'Hi ' . $user->firstname . ', this is a load test.', 'url' => $item->url,
            'html' => null];
    }

    /**
     * Sample.
     *
     * @param stdClass $user
     * @return item
     */
    public function sample(stdClass $user): item {
        return new item('sample', [(int) $user->id], [], new moodle_url('/my/'));
    }
}

measure_notification::$users = $userids;
$n = new measure_notification();
registry::set_extra([$n]);
$start = time();
registry::save($n, ['enabled' => true, 'settings' => ['weekends' => true]]);
cli_writeln('Sending to ' . count($userids) . ' people through the ad hoc task...');
$t = microtime(true);
$task = new \local_chronifycompliance\task\send_notification();
$task->set_custom_data(['id' => 'loadtest', 'force' => 1]);
ob_start();
$task->execute();
ob_end_clean();
$seconds = microtime(true) - $t;
$log = $DB->get_record_sql(
    'SELECT * FROM {' . sender::TABLE_LOG . "} WHERE notification = 'loadtest' ORDER BY id DESC",
    [],
    IGNORE_MULTIPLE
);
$sent = $log ? (int) $log->sent : 0;
cli_writeln(sprintf(
    'Sent %d, skipped %d in %.1f s: %.0f a second.',
    $sent,
    $log ? (int) $log->skipped : 0,
    $seconds,
    $sent / max(0.001, $seconds)
));

// Clean up.
$DB->delete_records(sender::TABLE_LOG, ['notification' => 'loadtest']);
$DB->delete_records(sender::TABLE_SENT, ['notification' => 'loadtest']);
$DB->delete_records(registry::TABLE, ['notification' => 'loadtest']);
$DB->delete_records_select('notifications', "component = 'local_chronifycompliance' AND eventtype = 'nduesoon'
    AND subject = 'Load test' AND timecreated >= :start", ['start' => $start]);
cli_writeln('Removed what the test wrote.');

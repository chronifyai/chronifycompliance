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

namespace local_chronifycompliance\output;

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\local\scan_manager;
use moodle_url;
use renderer_base;

/**
 * Data processing: every dataset the plugin keeps, how fresh it is, its state, and Refresh or Cancel; Refresh all
 * now and Pause all; the refresh settings.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_view implements \core\output\named_templatable, \renderable {
    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/data_view';
    }

    /**
     * State of one dataset for the table.
     *
     * @param \local_chronifycompliance\data\dataset $dataset
     * @return array
     */
    public static function export_dataset(\local_chronifycompliance\data\dataset $dataset): array {
        $component = 'local_chronifycompliance';
        $id = $dataset->get_id();
        $state = refresher::get_state($id);
        $requested = refresher::is_requested($id);
        $status = $state->status ?? 'never';
        $firstload = $state && !(int) $state->timefinished;
        if ($requested && $status !== refresher::STATUS_RUNNING) {
            $key = 'requested';
        } else if ($status === refresher::STATUS_RUNNING) {
            $key = 'running';
        } else if ($status === refresher::STATUS_FAILED) {
            $key = 'failed';
        } else if ($status === refresher::STATUS_QUEUED) {
            $key = $firstload ? 'firstload' : 'queued';
        } else if (!$state || $firstload) {
            $key = 'never';
        } else {
            $key = 'ok';
        }
        $progress = in_array($key, ['running', 'firstload', 'queued'], true) ? refresher::get_progress($dataset) : null;
        $pills = ['ok' => 'lcd-pill-ok', 'failed' => 'lcd-pill-critical', 'running' => 'lcd-pill-info',
            'requested' => 'lcd-pill-info', 'queued' => 'lcd-pill-warning', 'firstload' => 'lcd-pill-warning',
            'never' => 'lcd-pill-zero'];
        return [
            'id' => $id,
            'name' => $dataset->get_name(),
            'last' => $state && (int) $state->timefinished ? data_age::format_time((int) $state->timefinished) : '',
            'rows' => $state ? base_report::number($state->rowsread) : '',
            'runtime' => $state && (int) $state->runtime ? format_time((int) $state->runtime) : '',
            'status' => $key,
            'statuslabel' => get_string('data:status:' . $key, $component),
            'pillclass' => 'lcd-pill ' . $pills[$key],
            'hasprogress' => $progress !== null,
            'progress' => (int) $progress,
            'error' => $key === 'failed' ? get_string('data:error', $component, s((string) $state->lasterror)) : '',
            'cancancel' => in_array($key, ['running', 'requested', 'queued', 'firstload'], true),
            'canrefresh' => in_array($key, ['ok', 'failed', 'never'], true),
        ];
    }

    /**
     * When the next scheduled refresh can run: the task's next run inside the refresh window, otherwise the start of
     * the next window.
     *
     * @param int|null $now
     * @return int
     */
    public static function get_next_refresh(?int $now = null): int {
        $now ??= time();
        $task = \core\task\manager::get_scheduled_task(\local_chronifycompliance\task\refresh_datasets::class);
        $taskrun = $task ? max($now, (int) $task->get_next_run_time()) : $now;
        $timezone = \core_date::get_server_timezone_object();
        for ($offset = 0; $offset < 48; $offset++) {
            $time = $offset ? $now + $offset * HOURSECS : $taskrun;
            $hour = (int) (new \DateTime('@' . $time))->setTimezone($timezone)->format('G');
            if (refresher::within_window($hour)) {
                if (!$offset) {
                    return $time;
                }
                $start = (new \DateTime('@' . $time))->setTimezone($timezone)->setTime($hour, 0);
                return max($taskrun, $start->getTimestamp());
            }
        }
        return $taskrun;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_chronifycompliance';
        $url = new moodle_url('/local/chronifycompliance/data.php');
        $datasets = array_map([self::class, 'export_dataset'], array_values(dataset_registry::get_datasets()));

        $hours = get_config($component, 'refreshhours');
        $hours = $hours === false ? refresher::DEFAULT_HOURS : trim((string) $hours);
        $next = self::get_next_refresh();
        $keep = (int) get_config($component, 'refreshkeep') ?: activity::DEFAULT_KEEP;
        $firstload = (int) get_config($component, 'refreshfirstload') ?: activity::DEFAULT_FIRSTLOAD;
        $settings = [
            get_string('data:setting:window', $component, $hours === '' ? get_string('data:anytime', $component) : $hours),
            get_string('data:setting:batch', $component, (object) ['rows' => base_report::number(refresher::get_batch_size()),
                'pace' => refresher::get_pace()]),
            get_string('data:setting:budget', $component, (int) (refresher::get_budget() / MINSECS)),
            get_string('data:setting:firstload', $component, $firstload),
            get_string(refresher::uses_replica() ? 'data:setting:replica' : 'data:setting:noreplica', $component),
            get_string('data:setting:keep', $component, $keep),
        ];
        $timezone = \core_date::get_server_timezone_object();
        $clock = new \DateTime('now', $timezone);
        $nowhour = (int) $clock->format('G');
        $hoursrow = [];
        foreach (range(0, 23) as $hour) {
            $hoursrow[] = ['in' => refresher::within_window($hour), 'label' => $hour % 6 === 0 ? sprintf('%02d', $hour) : '',
                'now' => $hour === $nowhour];
        }
        $current = count(array_filter($datasets, fn($d) => $d['status'] === 'ok'));
        $failed = count(array_filter($datasets, fn($d) => $d['status'] === 'failed'));
        $headline = get_string('data:headline', $component, ['current' => $current, 'total' => count($datasets)]);
        if ($failed) {
            $headline .= ' ' . get_string($failed === 1 ? 'data:headline:failedone' : 'data:headline:failed', $component, $failed);
        }
        return [
            'headline' => $headline,
            'kicker' => get_string('data:kicker', $component, count($datasets)),
            'nextin' => $next ? data_age::format_time($next) : null,
            'hours' => $hoursrow,
            'nowlabel' => get_string('data:now', $component, $clock->format('H:i')),
            'windowlabel' => get_string('data:window', $component, $hours === '' ? get_string('data:anytime', $component) : $hours),
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'canmanage' => has_capability('local/chronifycompliance:runscan', \context_system::instance()),
            'paused' => scan_manager::is_paused(),
            'next' => $next ? get_string('data:next', $component, (object) ['time' => data_age::format_time($next),
                'window' => $hours === '' ? get_string('data:anytime', $component) : $hours]) : '',
            'datasets' => $datasets,
            'settings' => array_map(fn($text) => ['text' => $text], $settings),
            'settingsurl' => (new moodle_url(
                '/admin/settings.php',
                ['section' => 'local_chronifycompliance'],
                'admin-refreshheading'
            ))->out(false),
        ];
    }
}

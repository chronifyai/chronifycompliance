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

namespace local_chronifycompliance\report\reports;

use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Logins: successful and failed logins per day.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class logins extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'logins';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 90;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_SECURITY;
    }

    /**
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 1, 'bad' => 'up'];
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'activity';
    }

    /**
     * Filters offered.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period'];
    }
    /**
     * Logins, failed logins, failure share, busiest day.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $t = $DB->get_record_sql('SELECT COALESCE(SUM(logins), 0) AS logins, COALESCE(SUM(failedlogins), 0) AS failed,
                                         COALESCE(MAX(logins), 0) AS peak
                                    FROM {' . activity::TABLE_SITEDAY . '} WHERE day >= :day', ['day' => $filters->get_from_day()]);
        $attempts = (int) $t->logins + (int) $t->failed;
        return [
            ['label' => get_string('report:logins:logins', $component), 'value' => self::number($t->logins)],
            ['label' => get_string('report:logins:failed', $component), 'value' => self::number($t->failed)],
            ['label' => get_string('report:logins:failedshare', $component),
                'value' => ($attempts ? round(100 * (int) $t->failed / $attempts) : 0) . '%'],
            ['label' => get_string('report:logins:peak', $component), 'value' => self::number($t->peak)],
        ];
    }

    /**
     * Logins and failed logins per day.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        $rows = $DB->get_records_select(
            activity::TABLE_SITEDAY,
            'day >= :day',
            ['day' => $filters->get_from_day()],
            'day',
            'day, logins, failedlogins'
        );
        if (!$rows) {
            return null;
        }
        $component = 'local_chronifycompliance';
        $chart = new \core\chart_line();
        $chart->set_title(get_string('report:logins:chart', $component));
        $chart->add_series(new \core\chart_series(
            get_string('report:logins:col:logins', $component),
            array_map(fn($r) => (int) $r->logins, array_values($rows))
        ));
        $failed = new \core\chart_series(
            get_string('report:logins:col:failedlogins', $component),
            array_map(fn($r) => (int) $r->failedlogins, array_values($rows))
        );
        // Failures read as a problem: red, whatever the plugin colors.
        $failed->set_color(\local_chronifycompliance\local\palette::CRIT);
        $chart->add_series($failed);
        $chart->set_labels(array_map(fn($day) => self::day_label((int) $day), array_keys($rows)));
        return $chart;
    }

    /**
     * One row per day.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $c = fn(string $name, string $type) => ['name' => $name, 'field' => '{alias}.' . $name, 'type' => $type,
            'title' => new \lang_string('report:logins:col:' . $name, 'local_chronifycompliance')];
        return [
            'table' => activity::TABLE_SITEDAY,
            'where' => '{alias}.day >= :from',
            'params' => ['from' => $filters->get_from_day()],
            'columns' => [$c('day', self::DAY), $c('logins', self::INT), $c('activeusers', self::INT),
                ['name' => 'session', 'title' => new \lang_string('report:logins:col:session', 'local_chronifycompliance'),
                    'type' => self::INT, 'field' => self::site_day_sql('mediansession'),
                    'format' => fn($v) => (int) $v > 0 ? self::active_time((int) $v) : ''],
                $c('failedlogins', self::INT)],
            'sort' => ['day', SORT_DESC],
        ];
    }

    /**
     * A figure of the day from the sitetime dataset.
     *
     * @param string $column seconds or mediansession.
     * @return string
     */
    private static function site_day_sql(string $column): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('sitetime');
        return "(SELECT st.{$column} FROM {" . \local_chronifycompliance\data\datasets\sitetime::TABLE . "} st
                  WHERE st.pass = {$pass} AND st.day = {alias}.day)";
    }

    /**
     * Reports about the whole site are for leaders only.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [];
    }
}

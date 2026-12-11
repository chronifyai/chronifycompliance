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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\certifications as certs;
use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\profile_fields;

/**
 * Certifications and renewals: whose completion or certificate expires soon, and who has already lapsed. Built from
 * the RepCertifications design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certifications extends designed_report {
    /** @var int Days before expiry from which a certification shows as soon to expire in the table. */
    public const SOON_DAYS = 60;
    /** @var string Profile field shown by default. */
    public const DEFAULT_FIELD = 'department';
    /** @var int Values offered in the Profile field dropdown. */
    private const MAX_VALUES = 100;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'certifications';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 34;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'certifications';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepCertifications';
    }

    /**
     * The catalog watches lapsed certifications.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Expiry is about today: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Profile field shown in the dropdown and the table.
     *
     * @return array|null The field from profile_fields::get_fields().
     */
    public static function field(): ?array {
        $fields = profile_fields::get_fields();
        $key = (string) get_config('local_chronifycompliance', 'certfield') ?: self::DEFAULT_FIELD;
        return $fields[$key] ?? null;
    }

    /**
     * Certification and profile field value.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $certs = $DB->get_records_sql_menu(
            "SELECT certkey, MAX(name) FROM {" . certs::TABLE . "} WHERE pass = :pass AND expires > 0 GROUP BY certkey",
            ['pass' => $this->pass()]
        );
        \core_collator::asort($certs);
        $options = [['value' => '', 'label' => get_string('report:certifications:allcerts', $component)]];
        foreach ($certs as $key => $name) {
            $options[] = ['value' => (string) $key, 'label' => self::course_text($name)];
        }
        $selects = [['name' => 'cert', 'label' => get_string('report:certifications:cert', $component),
            'options' => design::mark($options, self::extra($filters, 'cert'))]];
        if ($field = self::field()) {
            $a = ['field' => $field['label']];
            $values = [['value' => '', 'label' => get_string('report:certifications:fieldall', $component, $a)]];
            $list = profile_fields::get_values($field['key'], dataset::get_complete_pass('people'));
            $list = array_slice($list, 0, self::MAX_VALUES, true);
            foreach ($list as $value => $label) {
                $values[] = ['value' => (string) $value, 'label' => get_string(
                    'report:certifications:fieldvalue',
                    $component,
                    $a + ['value' => html_entity_decode(strip_tags($label), ENT_QUOTES)]
                )];
            }
            $selects[] = ['name' => 'field', 'label' => get_string('report:certifications:field', $component),
                'options' => design::mark($values, self::extra($filters, 'field'))];
        }
        return $selects;
    }

    /**
     * Condition for the filters.
     *
     * @param filters $filters
     * @param string $alias Alias of the certifications table.
     * @param bool $pass Whether to limit to the current pass (the renewal wave adds its own).
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias, bool $pass = true): array {
        [$scopesql, $params] = self::scope_where($alias);
        // Renewals only: certificates that never expire show on the learner report, not here.
        $where = "{$alias}.expires > 0 AND {$scopesql}";
        if ($pass) {
            $where = "{$alias}.pass = :pass AND {$alias}.expires > 0 AND {$scopesql}";
            $params['pass'] = $this->pass();
        }
        if ($cert = self::extra($filters, 'cert')) {
            $where .= " AND {$alias}.certkey = :cert";
            $params['cert'] = $cert;
        }
        $value = self::extra($filters, 'field');
        if ($value !== '' && ($field = self::field())) {
            $where .= " AND EXISTS (SELECT 1 FROM {" . people::TABLE_FIELDS . "} pf
                                   WHERE pf.pass = :ppass AND pf.userid = {$alias}.userid AND pf.field = :pfield
                                     AND pf.value = :pvalue)";
            $params += ['ppass' => dataset::get_complete_pass('people'), 'pfield' => $field['key'], 'pvalue' => $value];
        }
        return [$where, $params];
    }

    /**
     * Figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function figures(filters $filters): \stdClass {
        return $this->once('figures', $filters, fn() => $this->compute_figures($filters));
    }

    /**
     * Work out the figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function compute_figures(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $this->where($filters, 'c');
        $now = time();
        $f = $DB->get_record_sql(
            "SELECT COALESCE(SUM(CASE WHEN c.expires > :now1 THEN 1 ELSE 0 END), 0) AS valid,
                    COALESCE(SUM(CASE WHEN c.expires > :now2 AND c.expires <= :d30 THEN 1 ELSE 0 END), 0) AS soon,
                    COALESCE(SUM(CASE WHEN c.expires > :now3 AND c.expires <= :d90 THEN 1 ELSE 0 END), 0) AS later,
                    COALESCE(SUM(CASE WHEN c.expires <= :now4 THEN 1 ELSE 0 END), 0) AS lapsed
               FROM {" . certs::TABLE . "} c WHERE {$where}",
            $params + ['now1' => $now, 'now2' => $now, 'now3' => $now, 'now4' => $now,
                'd30' => $now + 30 * DAYSECS, 'd90' => $now + 90 * DAYSECS]
        );
        $tz = \core_date::get_server_timezone_object();
        $month = (new \DateTime('@' . $now))->setTimezone($tz)->modify('first day of this month midnight');
        $f->months = [];
        for ($i = 0; $i < 12; $i++) {
            $start = (clone $month)->modify("+{$i} months");
            $end = (clone $month)->modify('+' . ($i + 1) . ' months');
            $f->months[] = [
                self::month_label($start->getTimestamp()),
                $DB->count_records_sql(
                    "SELECT COUNT(1) FROM {" . certs::TABLE . "} c
                      WHERE {$where} AND c.expires > :from AND c.expires >= :start AND c.expires < :end",
                    $params + ['from' => $now, 'start' => $start->getTimestamp(), 'end' => $end->getTimestamp()]
                ),
                userdate($start->getTimestamp(), '%B'),
            ];
        }
        return $f;
    }

    /**
     * Headline: what expires soon and what has lapsed.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->valid && !(int) $f->lapsed) {
            return get_string('report:certifications:headline:none', $component);
        }
        return get_string('report:certifications:headline', $component, ['soon' => self::number($f->soon),
            'lapsed' => self::number($f->lapsed)]);
    }

    /**
     * Valid, expire in 30 days, expire in 90 days, lapsed.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:certifications:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $held = (int) $f->valid + (int) $f->lapsed;
        return [
            ['label' => $s('valid'), 'value' => self::number($f->valid),
                'sub' => $held ? $s('valid:share', (int) round($f->valid / $held * 100)) : '', 'tone' => 'ok'],
            ['label' => $s('soon'), 'value' => self::number($f->soon), 'sub' => (int) $f->soon ? $s('soon:sub') : '',
                'tone' => 'warn'],
            ['label' => $s('later'), 'value' => self::number($f->later), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('lapsed'), 'value' => self::number($f->lapsed), 'sub' => $s('lapsed:sub'), 'tone' => 'crit'],
        ];
    }

    /**
     * Expiring by month.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:certifications:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $counts = array_column($f->months, 1);
        $average = array_sum($counts) / 12;
        $cols = [];
        $busy = [];
        foreach ($f->months as $i => [$label, $count, $name]) {
            $isbusy = $i > 0 && $count > 0 && $count >= 1.6 * $average;
            $cols[] = [$label, $count, $i === 0 ? 'warn' : ($isbusy ? 'accent' : 'ink')];
            if ($isbusy) {
                $busy[] = $name;
            }
        }
        $note = '';
        if (count($busy) === 1) {
            $note = $s('card:months:busyone', $busy[0]);
        } else if ($busy) {
            $last = array_pop($busy);
            $note = $s('card:months:busy', ['months' => implode(', ', $busy), 'last' => $last]);
        }
        return [[
            'ratio' => null,
            'cards' => [[
                'title' => $s('card:months'),
                'sub' => $s('card:months:sub'),
                'note' => $note,
                'chart' => design::columns($cols, 180),
            ]],
        ]];
    }

    /**
     * The renewal wave above the cards, for the chosen certification and profile field value.
     *
     * @param filters $filters
     * @return array|null [template, context]
     */
    public function get_lead_panel(filters $filters): ?array {
        $wave = \local_chronifycompliance\recert\wave::export(
            \local_chronifycompliance\recert\wave::get(time(), $this->where($filters, 'c', false))
        );
        return $wave ? ['local_chronifycompliance/renewal_wave', $wave + ['panel' => false]] : null;
    }

    /**
     * Whole days left before an expiry, at least 1.
     *
     * @param int $expires
     * @param int $now
     * @return int
     */
    public static function days_left(int $expires, int $now): int {
        return max(1, (int) ceil(($expires - $now) / DAYSECS));
    }

    /**
     * One row per person and certification.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:certifications:col:' . $name, $component);
        $now = time();
        $soon = $now + self::SOON_DAYS * DAYSECS;
        $field = self::field();
        $columns = [
            ['name' => 'person', 'title' => $title('person'), 'type' => self::TEXT, 'field' => 'lccu.lastname',
                'link' => ['url' => '/local/chronifycompliance/person.php', 'param' => 'id', 'field' => 'lccu.id'],
                'extra' => ['pfirstname' => 'lccu.firstname'],
                'format' => fn($v, $row) => self::person_name((object) ['firstname' => $row->pfirstname ?? '', 'lastname' => $v])],
            ['name' => 'cert', 'title' => $title('cert'), 'type' => self::TEXT, 'field' => '{alias}.name',
                'format' => fn($v) => self::course_text($v)],
            ['name' => 'completed', 'title' => $title('completed'), 'type' => self::INT, 'right' => true,
                'field' => '{alias}.timecompleted', 'format' => fn($v) => self::short_date((int) $v)],
            self::person_time_column('report:certifications:col:time', '{alias}.userid', '{alias}.courseid'),
            ['name' => 'expires', 'title' => $title('expires'), 'type' => self::INT, 'right' => true,
                'field' => '{alias}.expires', 'format' => fn($v) => self::short_date((int) $v)],
        ];
        if ($field) {
            $pass = dataset::get_complete_pass('people');
            $key = $field['key'];
            $columns[] = ['name' => 'field', 'title' => new \lang_string('reports:col:profile', $component, $field['label']),
                'type' => self::TEXT,
                'field' => "(SELECT MAX(lccpf.value) FROM {" . people::TABLE_FIELDS . "} lccpf
                              WHERE lccpf.pass = {$pass} AND lccpf.userid = {alias}.userid AND lccpf.field = '{$key}')",
                'format' => fn($v) => html_entity_decode(strip_tags(profile_fields::label_value($key, $v)), ENT_QUOTES)];
        }
        $columns[] = ['name' => 'status', 'title' => $title('status'), 'type' => self::TEXT, 'right' => false,
            'field' => "CASE WHEN {alias}.expires <= {$now} THEN 'lapsed'
                             WHEN {alias}.expires <= {$soon} THEN 'soon' ELSE 'valid' END",
            'extra' => ['statusexpires' => '{alias}.expires'],
            'tones' => ['lapsed' => 'crit', 'soon' => 'warn', 'valid' => 'ok'],
            'format' => fn($v, $row) => $v === 'soon'
                ? get_string('report:certifications:daysleft', $component, self::days_left((int) $row->statusexpires, $now))
                : get_string('report:certifications:status:' . $v, $component)];
        return [
            'table' => certs::TABLE,
            'joins' => ['JOIN {user} lccu ON lccu.id = {alias}.userid'],
            'where' => $where,
            'params' => $params,
            'columns' => $columns,
            'sort' => ['expires', SORT_ASC],
        ];
    }

    /**
     * Program managers, teachers and advisors, each cut to what they cover.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [\local_chronifycompliance\local\scope::COURSES, \local_chronifycompliance\local\scope::PEOPLE];
    }
}

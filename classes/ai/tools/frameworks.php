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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\framework\evaluator;
use local_chronifycompliance\framework\loader;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\framework\review_store;

/**
 * Tool: the compliance frameworks and their controls: met, partly met, not met.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class frameworks extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'frameworks';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'The compliance frameworks on this site (such as NIST CSF 2.0, GDPR, FERPA): controls met, partly  ' .
            'met, not met, not checked and outside what the plugin can judge, when they were evaluated, and  ' .
            'whether the organization reviewed the mapping. Give a framework id for its controls, with the checks  ' .
            'that failed for each. The plugin\'s mappings were prepared by Kanonik and are reviewed by each  ' .
            'organization; they are evidence, not certification.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COMPLIANCE;
    }

    /**
     * Site figures are for people who see the whole site.
     *
     * @return bool
     */
    public function site_only(): bool {
        return true;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return [
            'framework' => [self::TEXT, 'Framework id for its controls. Empty lists the frameworks.', false],
            'status' => [self::TEXT, 'Only controls with this status.', false, 'enum' => evaluator::STATUSES],
        ] + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $all = loader::get_all();
        $r = new result();
        if (!empty($args['framework'])) {
            $fw = $all[$args['framework']] ?? null;
            if (!$fw) {
                return result::error('No framework ' . $args['framework'] . '. Ids: ' . implode(', ', array_keys($all)) . '.');
            }
            $results = result_store::get($fw->id);
            $rows = [];
            foreach ($fw->controls as $control) {
                $res = $results[$control->id] ?? null;
                if (!empty($args['status']) && ($res['status'] ?? evaluator::NOT_CHECKED) !== $args['status']) {
                    continue;
                }
                $failed = [];
                foreach ((array) ($res['checks'] ?? []) as $checkid => $state) {
                    if ($state === 'fail' && ($check = check_registry::get_check($checkid))) {
                        $failed[] = $check->get_name();
                    }
                }
                $rows[] = ['control' => $control->id, 'title' => $control->title, 'group' => $fw->groups[$control->group] ?? '',
                    'status' => $res['status'] ?? evaluator::NOT_CHECKED, 'failed_checks' => $failed];
            }
            $r->page($rows, $args);
            $summary = result_store::get_summary($fw->id);
            $review = review_store::state($fw);
            $r->figures = ['framework' => $fw->name, 'version' => $fw->version] + $summary['counts']
                + ['reviewed' => $review['state'], 'controls_changed_since_review' => count($review['changed'])];
            $r->dataof = $summary['timeevaluated'];
        } else {
            $rows = [];
            foreach ($all as $fw) {
                $summary = result_store::get_summary($fw->id);
                $rows[] = ['framework_id' => $fw->id, 'framework' => $fw->name, 'version' => $fw->version] + $summary['counts']
                    + ['reviewed' => review_store::state($fw)['state'], 'evaluated' => self::day((int) $summary['timeevaluated'])];
                $r->dataof = max((int) $r->dataof, (int) $summary['timeevaluated']) ?: null;
            }
            $r->page($rows, ['limit' => result::MAX_ROWS]);
            $r->figures = ['frameworks' => count($rows)];
        }
        $r->source(
            get_string('section:tab:frameworks', 'local_chronifycompliance'),
            context::url('security.php', ['tab' => 'frameworks'])
        );
        return $r;
    }
}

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

namespace local_chronifycompliance\framework;

/**
 * A compliance framework as shipped in data/frameworks: its controls in groups, and who prepared the mapping.
 *
 * The wording of controls is kept in the JSON file, in English, so each file can be reviewed as one document.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class framework {
    /**
     * Constructor.
     *
     * @param string $id Framework id, also the file name, for example nistcsf2.
     * @param string $name Display name.
     * @param string $version Version of the framework the file maps, for example 2.0.
     * @param string $revision Revision of the mapping file itself, raised on every change.
     * @param string $source Where the official text is published.
     * @param string $scope What part of the framework the plugin checks, shown on every view and export.
     * @param array $prepared Who prepared the mapping and when: by and date (Y-m-d).
     * @param array $groups Group id => name, in order.
     * @param control[] $controls Control id => control, in order.
     * @param array $changes Revision => ids of the controls that revision changed.
     * @param string $clauseprefix Shown before a control id in links to its clause, for example the section sign.
     */
    public function __construct(
        /** @var string Id. */
        public readonly string $id,
        /** @var string Display name. */
        public readonly string $name,
        /** @var string Framework version. */
        public readonly string $version,
        /** @var string Mapping revision. */
        public readonly string $revision,
        /** @var string Official source. */
        public readonly string $source,
        /** @var string Scope line. */
        public readonly string $scope,
        /** @var array Who prepared it and when. */
        public readonly array $prepared,
        /** @var array Group id => name. */
        public readonly array $groups,
        /** @var control[] Controls by id. */
        public readonly array $controls,
        /** @var array Revision => changed control ids. */
        public readonly array $changes = [],
        /** @var string Prefix of clause labels. */
        public readonly string $clauseprefix = '',
    ) {
    }

    /**
     * Build from the decoded JSON of a valid file.
     *
     * @param array $data
     * @return self
     */
    public static function from_array(array $data): self {
        $groups = [];
        foreach ($data['groups'] ?? [] as $group) {
            $groups[$group['id']] = $group['name'];
        }
        $controls = [];
        foreach ($data['controls'] as $c) {
            $controls[$c['id']] = new control(
                $c['id'],
                $c['group'] ?? '',
                $c['title'],
                $c['text'] ?? '',
                array_values($c['checks'] ?? []),
                $c['rule'] ?? control::RULE_ALL,
                $c['outside'] ?? '',
                $c['note'] ?? '',
                $c['clause'] ?? '',
            );
        }
        return new self(
            $data['id'],
            $data['name'],
            $data['version'],
            (string) $data['revision'],
            $data['source'] ?? '',
            $data['scope'] ?? '',
            $data['prepared'] ?? [],
            $groups,
            $controls,
            array_map(fn($ids) => array_values($ids), $data['changes'] ?? []),
            (string) ($data['clauseprefix'] ?? '')
        );
    }

    /**
     * Controls changed by the revisions after one, in file order.
     *
     * @param string $since Revision a site reviewed.
     * @return string[] Control ids.
     */
    public function changed_since(string $since): array {
        $ids = [];
        foreach ($this->changes as $revision => $changed) {
            if ((int) $revision > (int) $since && (int) $revision <= (int) $this->revision) {
                $ids = array_merge($ids, $changed);
            }
        }
        return array_values(array_intersect(array_keys($this->controls), $ids));
    }

    /**
     * When the mapping was prepared, as month and year.
     *
     * @return string
     */
    public function prepared_month(): string {
        $time = strtotime(($this->prepared['date'] ?? '') . ' 12:00:00 UTC');
        return $time ? userdate($time, get_string('strftimemonthyear', 'langconfig'), 'UTC') : '';
    }

    /**
     * Ids of every check the framework links to.
     *
     * @return string[]
     */
    public function get_check_ids(): array {
        $ids = [];
        foreach ($this->controls as $control) {
            $ids = array_merge($ids, $control->checks);
        }
        return array_values(array_unique($ids));
    }
}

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
 * One control of a framework: what it asks for, and either the checks that give evidence for it or why it is outside
 * Moodle.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class control {
    /** @var string Met when every linked check passes, Partly met when some do. */
    public const RULE_ALL = 'all';
    /** @var string Met when at least one linked check passes (checks that each cover the control on their own). */
    public const RULE_ANY = 'any';

    /**
     * Constructor.
     *
     * @param string $id Control id as the framework writes it, for example PR.AA-01.
     * @param string $group Group id the control belongs to.
     * @param string $title Short wording of the control.
     * @param string $text What the control asks for, in the framework's words or a close summary.
     * @param string[] $checks Ids of the checks that give evidence for the control.
     * @param string $rule How the checks combine: all or any.
     * @param string $outside Why the plugin cannot judge the control (empty when checks are linked).
     * @param string $note What the linked checks cover of the control, for the evidence export.
     * @param string $clause Link to the clause in the official text.
     */
    public function __construct(
        /** @var string Control id. */
        public readonly string $id,
        /** @var string Group id. */
        public readonly string $group,
        /** @var string Short wording. */
        public readonly string $title,
        /** @var string What the control asks for. */
        public readonly string $text,
        /** @var string[] Linked check ids. */
        public readonly array $checks,
        /** @var string all or any. */
        public readonly string $rule,
        /** @var string Why it is outside Moodle. */
        public readonly string $outside,
        /** @var string What the checks cover. */
        public readonly string $note,
        /** @var string Link to the clause in the official text. */
        public readonly string $clause = '',
    ) {
    }

    /**
     * Whether the plugin cannot judge this control.
     *
     * @return bool
     */
    public function is_outside(): bool {
        return $this->outside !== '';
    }
}

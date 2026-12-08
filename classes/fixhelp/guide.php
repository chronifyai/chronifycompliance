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

namespace local_chronifycompliance\fixhelp;

/**
 * A guided fix: the steps to fix one finding by hand.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide {
    /** @var step[] */
    private array $steps = [];

    /**
     * A guide.
     *
     * @param string $title What the steps achieve, as a heading.
     * @param int $minutes Rough time for all steps.
     * @param string|null $note Where the steps come from, for example the detected authoring tool.
     */
    public function __construct(
        /** @var string What the steps achieve. */
        public readonly string $title,
        /** @var int Rough time for all steps. */
        public readonly int $minutes,
        /** @var string|null Where the steps come from. */
        public readonly ?string $note = null
    ) {
    }

    /**
     * Add a step.
     *
     * @param step $step
     * @return step The step, to add values or a link.
     */
    public function add(step $step): step {
        $this->steps[] = $step;
        return $step;
    }

    /**
     * The steps.
     *
     * @return step[]
     */
    public function get_steps(): array {
        return $this->steps;
    }

    /**
     * Who does the steps, for the summary line.
     *
     * @return string[] WHO_* constants, in step order, without repeats.
     */
    public function get_who(): array {
        return array_values(array_unique(array_map(fn(step $s) => $s->who, $this->steps)));
    }

    /**
     * Data for the template.
     *
     * @param string[] $done Ids of the steps the administrator ticked.
     * @return array
     */
    public function export(array $done): array {
        $steps = [];
        $ticked = 0;
        $tickable = 0;
        $current = null;
        foreach ($this->steps as $i => $step) {
            $item = $step->export($i + 1, in_array($step->id, $done, true));
            if ($item['tick']) {
                $tickable++;
                $ticked += $item['done'] ? 1 : 0;
            }
            $item['current'] = false;
            if ($current === null && !$item['done']) {
                $current = $i;
                $item['current'] = true;
            }
            $steps[] = $item;
        }
        $component = 'local_chronifycompliance';
        return [
            'title' => $this->title,
            'note' => $this->note,
            'minutes' => $this->minutes,
            'steps' => $steps,
            'stepcount' => count($steps),
            'done' => $ticked,
            'percent' => $tickable ? (int) round(100 * $ticked / $tickable) : 0,
            'progress' => get_string('fixhelp:progress', $component, ['done' => $ticked, 'total' => count($steps)]),
            'who' => implode(' + ', array_map(fn($w) => get_string('fixhelp:who:' . $w, $component), $this->get_who())),
        ];
    }
}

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

namespace local_chronifycompliance\ai;

/**
 * What a tool gives back: totals first, then rows (capped, with paging), where they come from and how fresh they are.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class result {
    /** @var int Most rows in one result. */
    public const MAX_ROWS = 200;
    /** @var int Rows in a page by default. */
    public const PER_PAGE = 50;
    /** @var string Status: read. */
    public const OK = 'ok';
    /** @var string Status: not available to the asker, or not there. */
    public const UNAVAILABLE = 'unavailable';
    /** @var string Status: the call itself was wrong. */
    public const ERROR = 'error';

    /** @var string One of the status constants. */
    public string $status = self::OK;
    /** @var array Key figures: name => number or short text. */
    public array $figures = [];
    /** @var array[] Rows of this page. */
    public array $rows = [];
    /** @var int Rows in all pages. */
    public int $total = 0;
    /** @var int Page shown, from 1. */
    public int $page = 1;
    /** @var int Pages. */
    public int $pages = 1;
    /** @var array[] Where the figures come from: label, url. */
    public array $sources = [];
    /** @var int|null When the data was read by the plugin's tasks. */
    public ?int $dataof = null;
    /** @var string[] Short notes for the model, for example what the data does not cover. */
    public array $notes = [];
    /** @var string Message of an error or of something unavailable. */
    public string $message = '';

    /**
     * A result saying the asker may not see this, or it is not there.
     *
     * @return self
     */
    public static function unavailable(): self {
        $r = new self();
        $r->status = self::UNAVAILABLE;
        $r->message = get_string('ai:unavailable', 'local_chronifycompliance');
        return $r;
    }

    /**
     * A result saying the call was wrong.
     *
     * @param string $message
     * @return self
     */
    public static function error(string $message): self {
        $r = new self();
        $r->status = self::ERROR;
        $r->message = $message;
        return $r;
    }

    /**
     * Keep one page of the rows.
     *
     * @param array[] $rows Every row, in order.
     * @param array $args The call's arguments, with page and limit.
     * @param callable|null $map Turns one row of the page into what the model reads; null keeps the rows as they are.
     * @return self
     */
    public function page(array $rows, array $args, ?callable $map = null): self {
        $limit = max(1, min(self::MAX_ROWS, (int) ($args['limit'] ?? self::PER_PAGE)));
        $this->total = count($rows);
        $this->pages = max(1, (int) ceil($this->total / $limit));
        $this->page = max(1, min($this->pages, (int) ($args['page'] ?? 1)));
        $this->rows = array_values(array_slice(array_values($rows), ($this->page - 1) * $limit, $limit));
        if ($map) {
            // Only the rows of the page are worked out in full.
            $this->rows = array_values(array_map($map, $this->rows));
        }
        return $this;
    }

    /**
     * Add where the figures come from.
     *
     * @param string $label
     * @param string $url
     * @return self
     */
    public function source(string $label, string $url): self {
        $this->sources[] = ['label' => $label, 'url' => $url];
        return $this;
    }

    /**
     * Keep the newest time the data was read, of the datasets given.
     *
     * @param string ...$datasets
     * @return self
     */
    public function data_of(string ...$datasets): self {
        foreach ($datasets as $dataset) {
            $time = context::dataset_time($dataset);
            if ($time !== null) {
                $this->dataof = $this->dataof === null ? $time : min($this->dataof, $time);
            }
        }
        return $this;
    }

    /**
     * Every number in the figures and rows, for checking the numbers of an answer.
     *
     * @return float[]
     */
    public function numbers(): array {
        $out = [];
        $walk = function ($value) use (&$walk, &$out) {
            if (is_array($value)) {
                array_map($walk, $value);
            } else if (is_int($value) || is_float($value)) {
                $out[] = (float) $value;
            } else if (is_string($value) && preg_match_all('/-?\d[\d,]*(?:\.\d+)?/', $value, $m)) {
                foreach ($m[0] as $n) {
                    $out[] = (float) str_replace(',', '', $n);
                }
            }
        };
        $walk($this->figures);
        $walk($this->rows);
        $walk([$this->total]);
        return array_values(array_unique($out));
    }

    /**
     * What goes to the model.
     *
     * @return array
     */
    public function to_array(): array {
        if ($this->status !== self::OK) {
            return ['status' => $this->status, 'message' => $this->message];
        }
        $out = ['status' => self::OK, 'figures' => (object) $this->figures];
        if ($this->rows || $this->total) {
            $out += ['rows' => $this->rows, 'total_rows' => $this->total, 'page' => $this->page, 'pages' => $this->pages];
        }
        $out['data_of'] = $this->dataof ? userdate($this->dataof, '%d %b %Y, %H:%M') : null;
        $out['sources'] = $this->sources;
        if ($this->notes) {
            $out['notes'] = $this->notes;
        }
        return $out;
    }

    /**
     * Everything in the result, to keep it while a chat waits for the person's permission.
     *
     * @return array
     */
    public function store(): array {
        return get_object_vars($this);
    }

    /**
     * A result kept with store().
     *
     * @param array $values
     * @return self
     */
    public static function restore(array $values): self {
        $r = new self();
        foreach ($values as $key => $value) {
            if (property_exists($r, $key)) {
                $r->{$key} = $value;
            }
        }
        return $r;
    }
}

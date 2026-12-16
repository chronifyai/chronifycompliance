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
 * One reply of the connected AI: its text, the tools it wants to call, why it stopped and the tokens it used.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reply {
    /** @var string Stopped: the answer is complete. */
    public const END = 'end';
    /** @var string Stopped to call tools. */
    public const TOOLS = 'tools';
    /** @var string Stopped at the most tokens allowed. */
    public const MAX = 'max';
    /** @var string The request failed. */
    public const ERROR = 'error';

    /** @var string Text of the reply. */
    public string $text = '';
    /** @var array[] Tool calls: id, name, args (array). */
    public array $calls = [];
    /** @var string One of the constants. */
    public string $stop = self::END;
    /** @var int Tokens sent. */
    public int $tokensin = 0;
    /** @var int Tokens received. */
    public int $tokensout = 0;
    /** @var string What went wrong, for the log and the administrator. */
    public string $error = '';

    /**
     * A failed request.
     *
     * @param string $error
     * @return self
     */
    public static function failed(string $error): self {
        $r = new self();
        $r->stop = self::ERROR;
        $r->error = \core_text::substr($error, 0, 250);
        return $r;
    }

    /**
     * The reply as a message to keep in the conversation.
     *
     * @return array The message in the shape connection::send() takes.
     */
    public function message(): array {
        return ['role' => 'assistant', 'text' => $this->text, 'calls' => $this->calls];
    }
}

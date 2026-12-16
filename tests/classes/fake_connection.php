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

namespace local_chronifycompliance\tests;

use local_chronifycompliance\ai\connection;
use local_chronifycompliance\ai\reply;

/**
 * A connection that replays recorded replies, so tests need no key and send nothing.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_connection extends connection {
    /** @var reply[] Replies still to give, in order. */
    public array $replies = [];
    /** @var int Calls made by recorded replies, for unique ids. */
    private static int $count = 0;
    /** @var array[] What was sent: system, messages, tools. */
    public array $sent = [];

    /**
     * Constructor.
     *
     * @param reply[] $replies
     */
    public function __construct(array $replies = []) {
        parent::__construct('fake-model', 'fake-key');
        $this->replies = $replies;
    }

    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return self::ANTHROPIC;
    }

    /**
     * The next recorded reply.
     *
     * @param string $system
     * @param array $messages
     * @param array $tools
     * @param int $maxtokens
     * @return reply
     */
    public function send(string $system, array $messages, array $tools, int $maxtokens = 2000): reply {
        $this->sent[] = ['system' => $system, 'messages' => $messages, 'tools' => $tools, 'answernow' => $this->answernow];
        return array_shift($this->replies) ?? reply::failed('No more recorded replies.');
    }

    /**
     * A reply with text.
     *
     * @param string $text
     * @param int $tokens
     * @return reply
     */
    public static function text(string $text, int $tokens = 100): reply {
        $r = new reply();
        $r->text = $text;
        $r->tokensin = $tokens;
        $r->tokensout = (int) ceil(strlen($text) / 4);
        return $r;
    }

    /**
     * Start the call ids again at c1 (each test).
     */
    public static function reset(): void {
        self::$count = 0;
    }

    /**
     * A reply calling tools.
     *
     * @param array $calls name => args
     * @return reply
     */
    public static function calls(array $calls): reply {
        $r = new reply();
        foreach ($calls as $name => $args) {
            $r->calls[] = ['id' => 'c' . ++self::$count, 'name' => $name, 'args' => $args];
        }
        $r->stop = reply::TOOLS;
        $r->tokensin = 200;
        $r->tokensout = 20;
        return $r;
    }
}

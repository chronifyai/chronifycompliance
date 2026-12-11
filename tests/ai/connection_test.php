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

use local_chronifycompliance\ai\providers\anthropic;
use local_chronifycompliance\ai\providers\moodle;
use local_chronifycompliance\ai\providers\openai;
use local_chronifycompliance\tests\fake_connection;

#[\PHPUnit\Framework\Attributes\CoversClass(connection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(anthropic::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(openai::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(moodle::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(usage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings::class)]
/**
 * Tests of the connections to AI, the log and its limits. Nothing is sent: answers are recorded.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\connection
 * @covers \local_chronifycompliance\ai\providers\anthropic
 * @covers \local_chronifycompliance\ai\providers\openai
 * @covers \local_chronifycompliance\ai\providers\moodle
 * @covers \local_chronifycompliance\ai\usage
 * @covers \local_chronifycompliance\ai\settings
 */
final class connection_test extends \advanced_testcase {
    /** @var array A conversation with a tool call and its result. */
    private const CONVERSATION = [
        ['role' => 'user', 'text' => 'How many learners?'],
        ['role' => 'assistant', 'text' => 'Let me look.', 'calls' => [['id' => 't1', 'name' => 'find_course',
            'args' => ['words' => 'Fire']]]],
        ['role' => 'tool', 'results' => [['id' => 't1', 'name' => 'find_course', 'content' => '{"status":"ok"}']]],
    ];

    /**
     * Tool definitions for the tests.
     *
     * @return array
     */
    private static function tools(): array {
        return [(new tools\find_course())->definition()];
    }

    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    public function test_anthropic_request_and_answer(): void {
        $this->resetAfterTest();
        $claude = new anthropic('', 'key');
        $this->assertSame(anthropic::DEFAULT_MODEL, $claude->model());
        $body = $claude->body('Be brief.', self::CONVERSATION, self::tools(), 500);
        $this->assertSame('Be brief.', $body['system']);
        $this->assertSame(500, $body['max_tokens']);
        $this->assertSame('find_course', $body['tools'][0]['name']);
        $this->assertSame('tool_use', $body['messages'][1]['content'][1]['type']);
        $this->assertSame('tool_result', $body['messages'][2]['content'][0]['type']);
        $this->assertSame('user', $body['messages'][2]['role']);
        $this->assertSame('t1', $body['messages'][2]['content'][0]['tool_use_id']);
        $this->assertNotFalse(json_encode($body));

        \curl::mock_response(json_encode(['content' => [
            ['type' => 'text', 'text' => 'Looking.'],
            ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'course_summary', 'input' => ['course' => 5]],
        ], 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 1200, 'output_tokens' => 40]]));
        $reply = $claude->send('Be brief.', [['role' => 'user', 'text' => 'Hi']], self::tools());
        $this->assertSame(reply::TOOLS, $reply->stop);
        $this->assertSame('Looking.', $reply->text);
        $this->assertSame([['id' => 'tu_1', 'name' => 'course_summary', 'args' => ['course' => 5]]], $reply->calls);
        $this->assertSame([1200, 40], [$reply->tokensin, $reply->tokensout]);
        $this->assertSame(['role' => 'assistant', 'text' => 'Looking.', 'calls' => $reply->calls], $reply->message());
    }

    public function test_openai_request_and_answer(): void {
        $this->resetAfterTest();
        $gpt = new openai('gpt-test', 'key');
        $body = $gpt->body('Be brief.', self::CONVERSATION, self::tools(), 500);
        $this->assertSame('system', $body['messages'][0]['role']);
        $this->assertSame('{"words":"Fire"}', $body['messages'][2]['tool_calls'][0]['function']['arguments']);
        $this->assertSame(['role' => 'tool', 'tool_call_id' => 't1', 'content' => '{"status":"ok"}'], $body['messages'][3]);
        $this->assertSame('function', $body['tools'][0]['type']);
        $this->assertSame('find_course', $body['tools'][0]['function']['name']);

        $reply = openai::read(['choices' => [['message' => ['content' => null, 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'find_course', 'arguments' => '{"words":"Fire"}']],
        ]], 'finish_reason' => 'tool_calls']], 'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 15]]);
        $this->assertSame(reply::TOOLS, $reply->stop);
        $this->assertSame(['words' => 'Fire'], $reply->calls[0]['args']);
        $this->assertSame(900, $reply->tokensin);
        $this->assertSame(reply::MAX, openai::read(['choices' => [['message' => ['content' => 'Lo'],
            'finish_reason' => 'length']]])->stop);
    }

    public function test_errors_become_replies(): void {
        $this->resetAfterTest();
        \curl::mock_response(json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error',
            'message' => 'invalid x-api-key']]));
        $reply = (new anthropic('', 'bad'))->send('x', [['role' => 'user', 'text' => 'Hi']], []);
        // The mocked answer has no HTTP code; an error body without content is still no answer.
        $this->assertContains($reply->stop, [reply::ERROR, reply::END]);
        \curl::mock_response('not json');
        $reply = (new openai('m', 'key'))->send('x', [['role' => 'user', 'text' => 'Hi']], []);
        $this->assertSame(reply::ERROR, $reply->stop);
        $this->assertNotSame('', $reply->error);
    }

    public function test_moodle_prompt_and_reading(): void {
        $prompt = moodle::prompt('Be brief.', self::CONVERSATION, self::tools());
        $this->assertStringContainsString('"name":"find_course"', $prompt);
        $this->assertStringContainsString('Person: How many learners?', $prompt);
        $this->assertStringContainsString('Tool find_course gave: {"status":"ok"}', $prompt);
        $calls = moodle::read('Sure. {"calls": [{"name": "course_summary", "args": {"course": 5}}]}', 2);
        $this->assertSame(reply::TOOLS, $calls->stop);
        $this->assertSame([['id' => 'm2_0', 'name' => 'course_summary', 'args' => ['course' => 5]]], $calls->calls);
        $answer = moodle::read('{"answer": "1,284 learners."}');
        $this->assertSame([reply::END, '1,284 learners.'], [$answer->stop, $answer->text]);
        $plain = moodle::read('Just text, no JSON.');
        $this->assertSame([reply::END, 'Just text, no JSON.'], [$plain->stop, $plain->text]);
    }

    public function test_site_connection_and_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertNull(connection::for_site());
        $this->assertFalse(settings::enabled());
        settings::set(['aiprovider' => connection::ANTHROPIC, 'aiapikey' => 'sk-test', 'aienabled' => 1]);
        $this->assertInstanceOf(anthropic::class, connection::for_site());
        $this->assertTrue(settings::enabled());
        $this->assertTrue(settings::can_ask());
        // An empty key box keeps the key; numbers stay in range.
        settings::set(['aiapikey' => '', 'aiperday' => 99999, 'aikeepdays' => 0]);
        $this->assertSame('sk-test', settings::get('aiapikey'));
        $this->assertSame([1000, 1], [settings::get('aiperday'), settings::get('aikeepdays')]);
        // OpenAI needs a model; Moodle's providers need one that generates text.
        settings::set(['aiprovider' => connection::OPENAI]);
        $this->assertNull(connection::for_site());
        settings::set(['aimodel' => 'gpt-test']);
        $this->assertInstanceOf(openai::class, connection::for_site());
        settings::set(['aienabled' => 0]);
        $this->assertFalse(settings::can_ask());
        $fake = new fake_connection([fake_connection::text('OK')]);
        connection::set_double($fake);
        $this->assertSame('OK', connection::for_site()->test()->text);
        $this->assertSame('Test', $fake->sent[0]['messages'][0]['text']);
    }

    public function test_teacher_needs_the_capability(): void {
        $this->resetAfterTest();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance()->id, true);
        role_assign($role, $teacher->id, \context_course::instance($course->id));
        \local_chronifycompliance\local\scope::reset();
        $this->assertFalse(settings::can_ask((int) $teacher->id));
        assign_capability('local/chronifycompliance:useai', CAP_ALLOW, $role, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertTrue(settings::can_ask((int) $teacher->id));
    }

    public function test_limits_and_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        settings::set(['aiperday' => 2, 'aimonthtokens' => 10000, 'aikeepdays' => 30]);
        $user = $this->getDataGenerator()->create_user();
        $this->assertNull(usage::limit_reached((int) $user->id, $now));
        usage::record(['userid' => $user->id, 'question' => 'q1', 'tokensin' => 100, 'tokensout' => 10], $now);
        usage::record(['userid' => $user->id, 'kind' => usage::TEST, 'tokensin' => 10], $now);
        $this->assertNull(usage::limit_reached((int) $user->id, $now));
        usage::record(['userid' => $user->id, 'question' => 'q2', 'tools' => ['find_course', 'course_summary',
            'find_course']], $now);
        $this->assertSame(usage::LIMIT_DAY, usage::limit_reached((int) $user->id, $now));
        $row = $DB->get_record_select(usage::TABLE, $DB->sql_compare_text('question') . ' = :q', ['q' => 'q2']);
        $this->assertSame([3, 'find_course,course_summary'], [(int) $row->tools, $row->toolnames]);
        $other = $this->getDataGenerator()->create_user();
        usage::record(['userid' => $other->id, 'tokensin' => 9900], $now);
        $this->assertSame(usage::LIMIT_MONTH, usage::limit_reached((int) $other->id, $now));

        usage::record(['userid' => $user->id, 'question' => 'old'], $now - 40 * DAYSECS);
        usage::record(['userid' => $user->id, 'question' => 'older'], $now - 400 * DAYSECS);
        $this->assertSame(1, usage::cleanup($now));
        $this->assertSame(5, $DB->count_records(usage::TABLE));
        $this->assertSame(1, $DB->count_records_select(
            usage::TABLE,
            'question IS NULL AND timecreated < :t',
            ['t' => $now - 30 * DAYSECS]
        ));
        $this->assertTrue($DB->record_exists_select(usage::TABLE, $DB->sql_compare_text('question') . ' = :q', ['q' => 'q1']));
    }

    public function test_openai_picks_a_model_when_none_is_chosen(): void {
        $this->resetAfterTest();
        $ids = ['gpt-6.2-sol-audio', 'gpt-6.2-sol-mini', 'text-embedding-4', 'gpt-6.2-sol', 'gpt-6.1-terra'];
        $this->assertSame('gpt-6.2-sol', providers\openai::pick($ids));
        $this->assertSame('gpt-6.2-sol-mini', providers\openai::pick(['gpt-6.2-sol-mini', 'dall-e-4']));
        $this->assertNull(providers\openai::pick(['text-embedding-4']));
        // Asked from OpenAI, newest first.
        \curl::mock_response(json_encode(['data' => [['id' => 'gpt-6.1-terra', 'created' => 100],
            ['id' => 'gpt-6.2-sol', 'created' => 200], ['id' => 'gpt-6.2-realtime', 'created' => 300]]]));
        $this->assertSame('gpt-6.2-sol', providers\openai::default_model('sk-test'));
    }

    public function test_openai_leaves_room_to_think_and_drops_what_a_model_refuses(): void {
        $this->resetAfterTest();
        $openai = new providers\openai('gpt-6.2-sol', 'sk-test');
        $body = $openai->body('System', [['role' => 'user', 'text' => 'Hi']], [], 1500);
        $this->assertSame('low', $body['reasoning_effort']);
        $this->assertSame(providers\openai::REASONING_TOKENS, $body['max_completion_tokens']);
        // A model that does not take reasoning settings: asked again without them.
        // Mocked answers are given last first.
        \curl::mock_response(json_encode(['choices' => [['message' => ['content' => 'OK'], 'finish_reason' => 'stop']]]));
        \curl::mock_response(json_encode(['error' => ['message' => "Unsupported parameter: 'reasoning_effort' is not " .
            'supported with this model.']]));
        $reply = $openai->send('System', [['role' => 'user', 'text' => 'Hi']], [], 20);
        $this->assertSame('OK', $reply->text);
        $this->assertArrayNotHasKey('reasoning_effort', $openai->body('System', [], [], 20));
    }

    public function test_openai_turns_reasoning_off_when_tools_need_it(): void {
        $this->resetAfterTest();
        $openai = new providers\openai('gpt-6.2-sol', 'sk-test');
        // Mocked answers are given last first.
        \curl::mock_response(json_encode(['choices' => [['message' => ['content' => 'OK'], 'finish_reason' => 'stop']]]));
        \curl::mock_response(json_encode(['error' => ['message' => 'Function tools with reasoning_effort are not supported ' .
            "for gpt-6.2-sol. Set reasoning_effort to 'none'."]]));
        $reply = $openai->send('System', [['role' => 'user', 'text' => 'Hi']], [], 20);
        $this->assertSame('OK', $reply->text);
        $this->assertSame('none', $openai->body('System', [], [], 20)['reasoning_effort']);
    }

    public function test_openai_moves_to_the_responses_api_when_a_model_asks_for_it(): void {
        $this->resetAfterTest();
        $openai = new providers\openai('gpt-6.2-sol-r', 'sk-test');
        $tools = [['name' => 'list_courses', 'description' => 'Courses', 'input_schema' => ['type' => 'object']]];
        // Mocked answers are given last first.
        \curl::mock_response(json_encode(['status' => 'completed', 'usage' => ['input_tokens' => 9, 'output_tokens' => 4],
            'output' => [['type' => 'reasoning', 'summary' => []],
            ['type' => 'function_call', 'call_id' => 'c1', 'name' => 'list_courses', 'arguments' => '{"limit":5}']]]));
        \curl::mock_response(json_encode(['error' => ['message' => 'Function tools with reasoning_effort are not supported ' .
            'for gpt-6.2-sol-r in /v1/chat/completions. To use function tools, use /v1/responses or set ' .
            "reasoning_effort to 'none'."]]));
        $reply = $openai->send('System', [['role' => 'user', 'text' => 'Hi']], $tools, 20);
        $this->assertSame(reply::TOOLS, $reply->stop);
        $this->assertSame([['id' => 'c1', 'name' => 'list_courses', 'args' => ['limit' => 5]]], $reply->calls);
        $this->assertSame(9, $reply->tokensin);

        // The next round goes straight to the Responses API with the call and its result.
        $body = $openai->responses_body('System', [['role' => 'user', 'text' => 'Hi'],
            ['role' => 'assistant', 'text' => '', 'calls' => $reply->calls],
            ['role' => 'tool', 'results' => [['id' => 'c1', 'content' => '{"rows":[]}']]]], $tools, 20);
        $this->assertFalse($body['store']);
        $this->assertSame('function_call', $body['input'][1]['type']);
        $this->assertSame('function_call_output', $body['input'][2]['type']);
        $this->assertSame('list_courses', $body['tools'][0]['name']);
        \curl::mock_response(json_encode(['status' => 'completed', 'output' => [['type' => 'message',
            'content' => [['type' => 'output_text', 'text' => 'You have 5 courses.']]]]]));
        $this->assertSame('You have 5 courses.', $openai->send('System', [['role' => 'user', 'text' => 'Hi']], $tools, 20)->text);
    }

    public function test_openai_remembers_the_responses_api_for_a_model(): void {
        $this->resetAfterTest();
        set_config('aioairesponses', 'gpt-6.2-sol-k', 'local_chronifycompliance');
        $openai = new providers\openai('gpt-6.2-sol-k', 'sk-test');
        // Straight to the Responses API: the only mocked answer is in its shape.
        \curl::mock_response(json_encode(['status' => 'completed', 'output' => [['type' => 'message',
            'content' => [['type' => 'output_text', 'text' => 'Hello']]]]]));
        $this->assertSame('Hello', $openai->send('System', [['role' => 'user', 'text' => 'Hi']], [], 20)->text);
    }

    public function test_chat_progress_is_kept_for_the_waiting_page(): void {
        $this->resetAfterTest();
        chat::$progress = '';
        chat::note(5, 'Not kept');
        $this->assertNull(chat::progress(5, 'abc123'));
        chat::$progress = 'abc123';
        chat::note(5, 'Reading do these first');
        $this->assertSame('Reading do these first', chat::progress(5, 'abc123')['text']);
        $this->assertNull(chat::progress(6, 'abc123'));
        chat::$progress = '';
    }

    public function test_openai_lists_chat_models_with_the_recommended_one_first(): void {
        $this->resetAfterTest();
        $openai = new providers\openai('', 'sk-test');
        \curl::mock_response(json_encode(['data' => [
            ['id' => 'gpt-6.2-mini', 'created' => 30], ['id' => 'gpt-6.2-sol', 'created' => 20],
            ['id' => 'gpt-realtime-2', 'created' => 40], ['id' => 'text-embedding-4', 'created' => 50],
            ['id' => 'o5', 'created' => 10], ['id' => 'dall-e-4', 'created' => 60],
        ]]));
        $this->assertSame(['gpt-6.2-sol', 'gpt-6.2-mini', 'o5'], $openai->chat_models());
    }

    public function test_the_model_list_is_kept_for_its_connection(): void {
        $this->resetAfterTest();
        settings::set(['aiprovider' => connection::OPENAI, 'aiapikey' => 'sk-test', 'aimodel' => '']);
        \curl::mock_response(json_encode(['data' => [['id' => 'gpt-6.2-sol', 'created' => 2], ['id' => 'o5', 'created' => 1]]]));
        connection::remember_models();
        $this->assertSame(['gpt-6.2-sol', 'o5'], connection::remembered_models(connection::OPENAI));
        $this->assertSame([], connection::remembered_models(connection::ANTHROPIC));
        // A key that cannot list models keeps nothing.
        \curl::mock_response(json_encode(['error' => ['message' => 'Bad key']]));
        connection::remember_models();
        $this->assertSame([], connection::remembered_models(connection::OPENAI));
    }

    public function test_openai_sends_earlier_answers_as_output_messages(): void {
        $openai = new providers\openai('gpt-6.2-sol', 'sk-test');
        $body = $openai->responses_body('S', [['role' => 'user', 'text' => 'What should I fix first?'],
            ['role' => 'assistant', 'text' => 'Start with completion conditions.', 'calls' => []],
            ['role' => 'user', 'text' => 'How many learners?']], [], 20);
        $this->assertSame('message', $body['input'][1]['type']);
        $this->assertSame('output_text', $body['input'][1]['content'][0]['type']);
        $this->assertSame('Start with completion conditions.', $body['input'][1]['content'][0]['text']);
        $this->assertSame('How many learners?', $body['input'][2]['content']);
    }

    public function test_claude_lists_the_default_model_first_not_the_newest(): void {
        $claude = new providers\anthropic('', 'sk-test');
        \curl::mock_response(json_encode(['data' => [['id' => 'claude-fable-5-2'], ['id' => 'claude-opus-5-5'],
            ['id' => 'claude-sonnet-5-5'], ['id' => 'claude-haiku-5-5']]]));
        $this->assertSame(
            ['claude-sonnet-5-5', 'claude-fable-5-2', 'claude-opus-5-5', 'claude-haiku-5-5'],
            $claude->chat_models()
        );
    }
}

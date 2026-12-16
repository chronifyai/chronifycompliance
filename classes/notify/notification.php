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

namespace local_chronifycompliance\notify;

/**
 * One notification the plugin can send through standard Moodle™ notifications: who it goes to, when it is checked,
 * what it finds and the words it sends. Each person chooses web, email or the app in their own preferences.
 *
 * A notification finds items: one problem (a course, a finding, a learner's required course) with the people who get
 * told about it, a key that identifies the problem and a level that rises when it gets worse. The sender tells each
 * person once per problem unless the level rises, within a limit.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class notification {
    /** @var string Receivers: site administrators. */
    public const ADMIN = 'admin';
    /** @var string Receivers: teachers of the course. */
    public const TEACHER = 'teacher';
    /** @var string Receivers: learners. */
    public const LEARNER = 'learner';
    /** @var string Receivers: people in the Manager role. */
    public const MANAGER = 'manager';
    /** @var string Receivers: the compliance contact chosen on Coverage. */
    public const COMPLIANCE = 'compliance';
    /** @var string[] Receivers, in display order. */
    public const AUDIENCES = [self::ADMIN, self::TEACHER, self::LEARNER, self::MANAGER, self::COMPLIANCE];

    /** @var string Checked every few minutes. */
    public const NOW = 'now';
    /** @var string Checked once a day at the set hour. */
    public const DAILY = 'daily';
    /** @var string Checked once a week on the set day and hour. */
    public const WEEKLY = 'weekly';
    /** @var string Checked on the first day of each month. */
    public const MONTHLY = 'monthly';
    /** @var string Checked on the first day of January, April, July and October. */
    public const QUARTERLY = 'quarterly';

    /** @var string Plugin component. */
    protected const C = 'local_chronifycompliance';

    /**
     * Notification id: letters only.
     *
     * @return string
     */
    abstract public function get_id(): string;

    /**
     * Who it goes to: one of the AUDIENCES.
     *
     * @return string
     */
    abstract public function get_audience(): string;

    /**
     * When it is checked: one of NOW, DAILY, WEEKLY, MONTHLY, QUARTERLY.
     *
     * @return string
     */
    abstract public function get_schedule(): string;

    /**
     * What needs telling now.
     *
     * @param array $settings The rule's settings (defaults merged in).
     * @param int $now
     * @return item[]
     */
    abstract public function find(array $settings, int $now): array;

    /**
     * Whether it is on before anyone changes it.
     *
     * @return bool
     */
    public function is_default_on(): bool {
        return false;
    }

    /**
     * A critical alert: sent on weekends too.
     *
     * @return bool
     */
    public function is_critical(): bool {
        return false;
    }

    /**
     * Whether it tells about a change (a status that moved). The first run only notes what is there, so turning it on
     * does not send a message for everything at once.
     *
     * @return bool
     */
    public function is_change(): bool {
        return false;
    }

    /**
     * Default settings: hour, weekday, limit (sends per person per problem), weekends, and the notification's own
     * thresholds.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 8, 'weekday' => 1, 'limit' => 1, 'weekends' => false, 'stop' => true, 'text' => '',
            'textformat' => '', 'courses' => [], 'skip' => 0];
    }

    /**
     * Message provider name in db/messages.php.
     *
     * @return string
     */
    public function get_provider(): string {
        return 'n' . $this->get_id();
    }

    /**
     * Message provider for db/messages.php: on the web and by email unless the person turns it off, permitted in the app.
     * Notifications for administrators need the capability to configure the site.
     *
     * @return array
     */
    public function get_provider_definition(): array {
        $definition = [
            'defaults' => [
                'popup' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
                'email' => MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
                'airnotifier' => MESSAGE_PERMITTED,
            ],
        ];
        if ($this->get_audience() === self::ADMIN) {
            $definition['capability'] = 'moodle/site:config';
        }
        return $definition;
    }

    /**
     * Name, as shown in the list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('notify:' . $this->get_id() . ':name', self::C);
    }

    /**
     * Who gets it, in plain words.
     *
     * @return string
     */
    public function get_who(): string {
        return get_string('notify:' . $this->get_id() . ':who', self::C);
    }

    /**
     * When it is sent, in plain words.
     *
     * @param array $settings
     * @return string
     */
    public function get_when(array $settings): string {
        $hour = userdate(mktime((int) $settings['hour'], 0, 0, 1, 1, 2026), get_string('strftimetime', 'langconfig'));
        if (get_string_manager()->string_exists('notify:' . $this->get_id() . ':when', self::C)) {
            return get_string('notify:' . $this->get_id() . ':when', self::C, (object) ['hour' => $hour,
                'day' => self::weekday((int) $settings['weekday'])]);
        }
        return match ($this->get_schedule()) {
            self::NOW => get_string('notify:when:now', self::C),
            self::DAILY => get_string('notify:when:daily', self::C, $hour),
            self::WEEKLY => get_string('notify:when:weekly', self::C, (object) ['day' => self::weekday((int) $settings['weekday']),
                'hour' => $hour]),
            self::MONTHLY => get_string('notify:when:monthly', self::C, $hour),
            default => get_string('notify:when:quarterly', self::C, $hour),
        };
    }

    /**
     * The limit, in plain words.
     *
     * @param array $settings
     * @return string
     */
    public function get_limit(array $settings): string {
        $limit = (int) $settings['limit'];
        if (get_string_manager()->string_exists('notify:' . $this->get_id() . ':limit', self::C)) {
            return get_string('notify:' . $this->get_id() . ':limit', self::C, $limit);
        }
        return $limit === 1 ? get_string('notify:limit:once', self::C) : get_string('notify:limit:times', self::C, $limit);
    }

    /**
     * A day of the week by number, 1 for Monday.
     *
     * @param int $day
     * @return string
     */
    public static function weekday(int $day): string {
        // 5 January 2026 is a Monday.
        return userdate(mktime(12, 0, 0, 1, 4 + max(1, min(7, $day)), 2026), '%A');
    }

    /**
     * Placeholders shown under the text, for Edit the text: each has a string notify:ph:<name>.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'link'];
    }

    /** @var string[] Placeholders every notification fills. */
    public const BASE_TOKENS = ['firstname', 'fullname', 'link', 'site'];

    /**
     * The placeholders this notification really fills, in the order to show them: its own first, then the four every
     * notification has, then any other its message is given.
     *
     * @param \stdClass $user Who it would go to (for the sample).
     * @return string[]
     */
    public function tokens(\stdClass $user): array {
        $sample = array_keys(array_filter($this->sample($user)->a, fn($v) => is_scalar($v)));
        return array_values(array_unique(array_merge(
            array_intersect($this->get_placeholders(), array_merge($sample, self::BASE_TOKENS)),
            self::BASE_TOKENS,
            $sample
        )));
    }

    /**
     * Placeholders that are addresses, so a link may point at them.
     *
     * @param string[] $tokens
     * @return string[]
     */
    public static function link_tokens(array $tokens): array {
        return array_values(array_filter($tokens, fn($t) => $t === 'link' || str_ends_with($t, 'link')
            || str_ends_with($t, 'url')));
    }

    /**
     * What a placeholder stands for, in words.
     *
     * @param string $token
     * @return string
     */
    public static function token_label(string $token): string {
        $key = 'notify:ph:' . $token;
        return get_string_manager()->string_exists($key, self::C) ? get_string($key, self::C)
            : str_replace('_', ' ', $token);
    }

    /**
     * The text the editor opens with: the notification's own text, or its standard one, as HTML.
     *
     * @param array $settings
     * @return string
     */
    public function editor_text(array $settings): string {
        $own = trim((string) ($settings['text'] ?? ''));
        if ($own === '') {
            return \local_chronifycompliance\local\richtext::from_plain($this->get_standard_text());
        }
        return ($settings['textformat'] ?? '') === 'html' ? \local_chronifycompliance\local\richtext::clean($own)
            : \local_chronifycompliance\local\richtext::from_plain($own);
    }

    /**
     * Who gets it, in more words for the edit panel.
     *
     * @return string
     */
    public function get_who_detail(): string {
        $key = 'notify:' . $this->get_id() . ':whodetail';
        return get_string_manager()->string_exists($key, self::C) ? get_string($key, self::C) : $this->get_who();
    }

    /**
     * When, in more words for the edit panel.
     *
     * @param array $settings
     * @return string
     */
    public function get_when_detail(array $settings): string {
        $key = 'notify:' . $this->get_id() . ':whendetail';
        return get_string_manager()->string_exists($key, self::C) ? get_string($key, self::C) : $this->get_when($settings);
    }

    /**
     * Extra yes or no settings shown as checkboxes in the edit panel: setting => language string.
     *
     * @return string[]
     */
    public function get_options(): array {
        return [];
    }

    /**
     * Limits an administrator can choose from.
     *
     * @return int[]
     */
    public function get_limit_choices(): array {
        return [1];
    }

    /**
     * Whether it is about courses, so the administrator can choose which.
     *
     * @return bool
     */
    public function uses_courses(): bool {
        return false;
    }

    /**
     * Which courses it covers when none are chosen.
     *
     * @return string
     */
    public function get_courses_all(): string {
        $key = 'notify:' . $this->get_id() . ':courses';
        return get_string(get_string_manager()->string_exists($key, self::C) ? $key : 'notify:edit:allcourses', self::C);
    }

    /**
     * The standard text with its placeholders, as Edit the text starts from.
     *
     * @return string
     */
    public function get_standard_text(): string {
        global $USER;
        $keys = array_merge(
            $this->get_placeholders(),
            ['firstname', 'fullname', 'link', 'site'],
            array_keys($this->sample($USER)->a)
        );
        $a = new \stdClass();
        foreach (array_unique($keys) as $key) {
            $a->{$key} = '{' . $key . '}';
        }
        return get_string('notify:' . $this->get_id() . ':text', self::C, $a);
    }

    /**
     * The subject and text for one person.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @return array subject, text and url.
     */
    public function compose(item $item, \stdClass $user, array $settings): array {
        global $SITE;
        $a = $item->a + ['firstname' => $user->firstname, 'fullname' => fullname($user), 'link' => $item->url->out(false),
            'site' => format_string($SITE->fullname)];
        $object = (object) array_map(fn($v) => is_scalar($v) ? $v : '', $a);
        $subject = \local_chronifycompliance\local\richtext::subject(
            get_string('notify:' . $this->get_id() . ':subject', self::C, $object)
        );
        if (trim((string) ($settings['text'] ?? '')) !== '' && ($settings['textformat'] ?? '') === 'html') {
            // Written in the editor: cleaned, its placeholders filled as words, links only to this site, cleaned again.
            $values = array_filter($a, fn($v) => is_scalar($v));
            $html = \local_chronifycompliance\local\richtext::fill(
                (string) $settings['text'],
                $values,
                self::link_tokens(array_keys($values))
            );
            return ['subject' => $subject, 'text' => \local_chronifycompliance\local\richtext::to_text($html),
                'url' => $item->url, 'html' => $html];
        }
        if (trim((string) ($settings['text'] ?? '')) !== '') {
            $pairs = [];
            foreach ($a as $key => $value) {
                if (is_scalar($value)) {
                    $pairs['{' . $key . '}'] = (string) $value;
                }
            }
            $text = strtr((string) $settings['text'], $pairs);
        } else {
            $text = get_string('notify:' . $this->get_id() . ':text', self::C, $object);
        }
        return ['subject' => $subject, 'text' => $text, 'url' => $item->url,
            'html' => $this->html($item, $user, $settings, $text)];
    }

    /**
     * The message as HTML, for notifications with more than a few lines; null to use the text.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @param string $text
     * @return string|null
     */
    protected function html(item $item, \stdClass $user, array $settings, string $text): ?string {
        return null;
    }

    /**
     * A made up item for the preview and Send me a test when nothing needs telling now.
     *
     * @param \stdClass $user
     * @return item
     */
    abstract public function sample(\stdClass $user): item;

    /**
     * What the notification is meant to change, for Did it help?: a number now, null when it has nothing to measure.
     *
     * @param int $now
     * @return array|null value (number) and display.
     */
    public function measure(int $now): ?array {
        return null;
    }
}

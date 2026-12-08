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

namespace local_chronifycompliance\check\site;

/**
 * What the site health checks read from the server: opcache as web requests see it, free disk space where moodledata
 * lives, the size of its temp, cache and trash folders, and the session store. In PHPUnit and Behat a made up server
 * can stand in (set_demo()).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class server {
    /** @var string Config: the made up server of demo scenarios (tests only). */
    public const DEMO_SETTING = 'demoserver';
    /** @var string Config: opcache as the last administrator's web request saw it. */
    public const OPCACHE_SETTING = 'webopcache';
    /** @var int Seconds between two notes of opcache. */
    public const OPCACHE_EVERY = HOURSECS;
    /** @var int Files read at most when adding up a folder, so a huge cache folder cannot hold up the checks. */
    public const MAX_FILES = 200000;
    /** @var string Config: folder sizes the nightly task noted, and their total per day. */
    public const FOLDERS_SETTING = 'foldersizes';
    /** @var int Days of totals kept. */
    public const KEEP_DAYS = 60;

    /**
     * The made up server, when a test set one.
     *
     * @return array|null
     */
    private static function demo(): ?array {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST) && !defined('BEHAT_SITE_RUNNING')) {
            return null;
        }
        $value = json_decode((string) get_config('local_chronifycompliance', self::DEMO_SETTING), true);
        return is_array($value) ? $value : null;
    }

    /**
     * Use a made up server (tests only), merged into what was set before; null to read the real one again.
     *
     * @param array|null $values Any of opcache, disk, folders, sessions, as the methods return them.
     */
    public static function set_demo(?array $values): void {
        $all = $values === null ? null : $values + (self::demo() ?? []);
        set_config(self::DEMO_SETTING, $all === null ? '' : json_encode($all), 'local_chronifycompliance');
    }

    /**
     * Note opcache as this web request sees it. Called on the plugin's pages; at most once an hour.
     *
     * @param int|null $now
     */
    public static function note_opcache(?int $now = null): void {
        if (CLI_SCRIPT || self::demo() !== null) {
            return;
        }
        $now ??= time();
        $last = json_decode((string) get_config('local_chronifycompliance', self::OPCACHE_SETTING), true);
        if (is_array($last) && (int) ($last['time'] ?? 0) > $now - self::OPCACHE_EVERY) {
            return;
        }
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $note = ['time' => $now, 'enabled' => false, 'used' => 0, 'free' => 0, 'full' => false];
        if (is_array($status) && !empty($status['opcache_enabled'])) {
            $memory = $status['memory_usage'] ?? [];
            $note = ['time' => $now, 'enabled' => true, 'used' => (int) ($memory['used_memory'] ?? 0),
                'free' => (int) ($memory['free_memory'] ?? 0), 'full' => !empty($status['cache_full'])];
        }
        set_config(self::OPCACHE_SETTING, json_encode($note), 'local_chronifycompliance');
    }

    /**
     * Opcache as web requests last saw it, null when no page has noted it yet.
     *
     * @return array|null time, enabled, used, free (bytes), full
     */
    public static function opcache(): ?array {
        $demo = self::demo();
        if ($demo !== null) {
            return $demo['opcache'] ?? null;
        }
        $value = json_decode((string) get_config('local_chronifycompliance', self::OPCACHE_SETTING), true);
        return is_array($value) ? $value : null;
    }

    /**
     * Free and total disk space where moodledata lives, null when the server does not say.
     *
     * @return array|null free, total (bytes)
     */
    public static function disk(): ?array {
        global $CFG;
        $demo = self::demo();
        if ($demo !== null) {
            return $demo['disk'] ?? null;
        }
        $free = @disk_free_space($CFG->dataroot);
        $total = @disk_total_space($CFG->dataroot);
        return $free === false || !$total ? null : ['free' => (float) $free, 'total' => (float) $total];
    }

    /**
     * Size of the temp, cache and trash folders in moodledata.
     *
     * @return array folder => [bytes, complete (false when MAX_FILES stopped the count)]
     */
    public static function folders(): array {
        $demo = self::demo();
        if ($demo !== null) {
            return $demo['folders'] ?? [];
        }
        $note = self::folder_note();
        if ($note && (int) ($note['time'] ?? 0) > time() - 2 * DAYSECS && is_array($note['folders'] ?? null)) {
            return $note['folders'];
        }
        return self::measure_folders();
    }

    /**
     * What the nightly task noted.
     *
     * @return array|null time, folders, days (YYYYMMDD => total bytes)
     */
    private static function folder_note(): ?array {
        $value = json_decode((string) get_config('local_chronifycompliance', self::FOLDERS_SETTING), true);
        return is_array($value) ? $value : null;
    }

    /**
     * Total size of the folders per day, as the nightly task noted it.
     *
     * @return array YYYYMMDD => bytes
     */
    public static function folder_history(): array {
        $demo = self::demo();
        if ($demo !== null) {
            return $demo['history'] ?? [];
        }
        return array_map('intval', (array) (self::folder_note()['days'] ?? []));
    }

    /**
     * Note the size of the folders and today's total (the nightly task note_server).
     *
     * @param int|null $now
     * @return array The folders measured.
     */
    public static function note_folders(?int $now = null): array {
        $now ??= time();
        $folders = self::measure_folders();
        $days = (array) (self::folder_note()['days'] ?? []);
        $days[date('Ymd', $now)] = (int) array_sum(array_map(fn($f) => (int) $f[0], $folders));
        ksort($days);
        $oldest = date('Ymd', $now - self::KEEP_DAYS * DAYSECS);
        $days = array_filter($days, fn($day) => (string) $day >= $oldest, ARRAY_FILTER_USE_KEY);
        set_config(
            self::FOLDERS_SETTING,
            json_encode(['time' => $now, 'folders' => $folders, 'days' => $days]),
            'local_chronifycompliance'
        );
        return $folders;
    }

    /**
     * Add up the folders now.
     *
     * @return array folder => [bytes, complete]
     */
    private static function measure_folders(): array {
        global $CFG;
        $out = [];
        $budget = self::MAX_FILES;
        $dirs = ['temp' => $CFG->tempdir ?? $CFG->dataroot . '/temp', 'cache' => $CFG->cachedir ?? $CFG->dataroot . '/cache',
            'trashdir' => $CFG->dataroot . '/trashdir'];
        foreach ($dirs as $name => $dir) {
            $out[$name] = self::size($dir, $budget);
        }
        return $out;
    }

    /**
     * Add up a folder, reading at most the files left in the budget.
     *
     * @param string $dir
     * @param int $budget Files left to read, shared by the folders.
     * @return array [bytes, complete]
     */
    private static function size(string $dir, int &$budget): array {
        if (!is_dir($dir)) {
            return [0, true];
        }
        $bytes = 0;
        try {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            foreach ($files as $file) {
                if ($budget-- <= 0) {
                    return [$bytes, false];
                }
                if ($file->isFile()) {
                    $bytes += $file->getSize();
                }
            }
        } catch (\Throwable $e) {
            return [$bytes, false];
        }
        return [$bytes, true];
    }

    /**
     * Where sessions are kept: database, file, redis, memcached or another handler.
     *
     * @return string
     */
    public static function sessions(): string {
        global $CFG;
        $demo = self::demo();
        if ($demo !== null) {
            return (string) ($demo['sessions'] ?? 'redis');
        }
        $class = ltrim((string) ($CFG->session_handler_class ?? '\core\session\file'), '\\');
        $known = ['core\session\database' => 'database', 'core\session\file' => 'file', 'core\session\redis' => 'redis',
            'core\session\memcached' => 'memcached'];
        return $known[$class] ?? $class;
    }
}

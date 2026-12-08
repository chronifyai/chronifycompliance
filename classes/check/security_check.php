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

namespace local_chronifycompliance\check;

/**
 * Base class of the checks of the Security pack. Site scope; read only. Findings link to the setting that fixes
 * them; nothing security related is changed without a preview and a confirmation.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class security_check extends site_check {
    use setting_fix;

    /**
     * Security pack.
     *
     * @return string
     */
    public function get_pack(): string {
        return self::PACK_SECURITY;
    }

    /**
     * Sign in methods where a provider outside Moodle checks the password and any second factor.
     *
     * @return string[]
     */
    public static function sso_auths(): array {
        return ['oauth2', 'saml2', 'shibboleth', 'cas', 'oidc', 'iomadoidc', 'iomadsaml2', 'lti', 'mnet'];
    }

    /**
     * Readable names of sign in methods, for messages.
     *
     * @param string[] $auths
     * @return string
     */
    protected static function auth_names(array $auths): string {
        $names = [];
        foreach (array_unique($auths) as $auth) {
            $manager = get_string_manager();
            $names[] = $manager->string_exists('pluginname', 'auth_' . $auth) ? get_string('pluginname', 'auth_' . $auth) : $auth;
        }
        sort($names);
        return implode(', ', $names);
    }
}

<?php
// This file is part of Moodle - http://moodle.org/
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

namespace local_campion\local;

/**
 * Demo mode: a built-in stand-in for the Campion sign-in service.
 *
 * Lets an administrator, or a Moodle Marketplace reviewer, try the whole single sign-on
 * round trip without a Campion account. When demo mode is on, the "Log in with Campion"
 * option and resource launches go to demo_iam.php on this site instead of Campion. That
 * page issues a token signed exactly as Campion signs one, and hands it to sso.php, so the
 * real verification code (signature, expiry, replay and nonce checks) is what gets tested.
 *
 * Safety: demo tokens can only name addresses at the domains reserved for examples by
 * RFC 2606 (example.com, example.org, example.net and their subdomains). No real person can
 * hold such an address, so demo mode cannot be used to sign in as a real user. sso.php
 * refuses a demo token outright when demo mode is off.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class demo {
    /** @var string[] Domains reserved for documentation by RFC 2606. */
    const RESERVED_DOMAINS = ['example.com', 'example.org', 'example.net'];

    /** @var int Lifetime of a demo token in seconds. */
    const TOKEN_LIFETIME = 120;

    /**
     * Whether demo mode is switched on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)get_config('local_campion', 'demomode');
    }

    /**
     * Whether an email address is at a reserved example domain, and so safe to sign in as.
     *
     * @param string $email
     * @return bool
     */
    public static function is_demo_email(string $email): bool {
        $email = \core_text::strtolower(trim($email));
        if (!validate_email($email)) {
            return false;
        }
        $domain = substr($email, strrpos($email, '@') + 1);
        foreach (self::RESERVED_DOMAINS as $reserved) {
            if ($domain === $reserved || substr($domain, -strlen('.' . $reserved)) === '.' . $reserved) {
                return true;
            }
        }
        return false;
    }

    /**
     * The secret demo tokens are signed with when no real client secret is configured.
     *
     * Generated once per site and kept in plugin config. It is never shown or sent anywhere.
     *
     * @return string
     */
    public static function get_secret(): string {
        $secret = get_config('local_campion', 'demo_secret');
        if (empty($secret)) {
            $secret = bin2hex(random_bytes(32));
            set_config('demo_secret', $secret, 'local_campion');
        }
        return $secret;
    }

    /**
     * URL of the demo sign-in page, carrying the same parameters a Campion request would.
     *
     * @param array $params Authorisation request parameters
     * @return \moodle_url
     */
    public static function get_auth_url(array $params): \moodle_url {
        $keep = [];
        foreach (['state', 'nonce', 'login_hint', 'isbn'] as $key) {
            if (isset($params[$key]) && $params[$key] !== '') {
                $keep[$key] = $params[$key];
            }
        }
        return new \moodle_url('/local/campion/demo_iam.php', $keep);
    }

    /**
     * Build a signed HS256 token for a demo user, in the shape Campion sends.
     *
     * @param string $email Must be at a reserved example domain
     * @param string $firstname
     * @param string $lastname
     * @param string $nonce OpenID Connect nonce to echo back, if any
     * @param string $resourceid ISBN of the resource to open after sign-in, if any
     * @return string The token
     * @throws \coding_exception If the address is not a demo address
     */
    public static function mint_token(
        string $email,
        string $firstname = '',
        string $lastname = '',
        string $nonce = '',
        string $resourceid = ''
    ): string {
        if (!self::is_demo_email($email)) {
            throw new \coding_exception('Demo tokens can only be issued for example.com, example.org or example.net addresses.');
        }

        $now = time();
        $claims = [
            'iss'   => 'local_campion demo',
            'sub'   => \core_text::strtolower(trim($email)),
            'email' => \core_text::strtolower(trim($email)),
            'iat'   => $now,
            'exp'   => $now + self::TOKEN_LIFETIME,
            'jti'   => bin2hex(random_bytes(16)),
            'demo'  => true,
        ];
        if ($firstname !== '') {
            $claims['given_name'] = $firstname;
        }
        if ($lastname !== '') {
            $claims['family_name'] = $lastname;
        }
        if ($nonce !== '') {
            $claims['nonce'] = $nonce;
        }
        if ($resourceid !== '') {
            $claims['resource_id'] = $resourceid;
        }

        $header = self::base64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64url_encode(json_encode($claims));
        $signature = hash_hmac('sha256', $header . '.' . $payload, local_campion_get_client_secret(), true);

        return $header . '.' . $payload . '.' . self::base64url_encode($signature);
    }

    /**
     * Whether a verified token payload may be used to sign in.
     *
     * A token that says it is a demo token is accepted only while demo mode is on, and only
     * for a reserved example address. Tokens from Campion never carry the demo claim.
     *
     * @param array $payload Verified token claims
     * @param string $email The email address taken from the claims
     * @return bool
     */
    public static function payload_allowed(array $payload, string $email): bool {
        if (empty($payload['demo'])) {
            return true;
        }
        return self::is_enabled() && self::is_demo_email($email);
    }

    /**
     * Add a small set of demo records: products, provisioned users and subscriptions.
     *
     * The same records the provisioning API would create, so the management pages and the
     * learner's resources page have something to show. Running it again changes nothing.
     * All users are at example.com, and no Moodle accounts are created here: they are created
     * on first demo sign-in when "Create Moodle accounts on first SSO login" is on.
     *
     * @return int Number of new subscriptions added
     */
    public static function seed(): int {
        global $DB;

        $now = time();
        $products = [
            '9780140328721' => 'Demo Science Year 7 Student Resources',
            '9780306406157' => 'Demo Mathematics Year 8 Student Resources',
            '9781861972712' => 'Demo English Year 7 Teacher Resources',
        ];
        foreach ($products as $isbn => $name) {
            if (!$DB->record_exists('local_campion_products', ['isbn' => $isbn])) {
                $DB->insert_record('local_campion_products', (object)[
                    'isbn' => $isbn,
                    'productname' => $name,
                    'status' => 'active',
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
        }

        $users = [
            ['ava.student@example.com', 'Ava', 'Student', '7', 'student',
                ['9780140328721', '9780306406157']],
            ['noah.student@example.com', 'Noah', 'Student', '8', 'student', ['9780306406157']],
            ['mia.teacher@example.com', 'Mia', 'Teacher', '', 'teacher', ['9781861972712']],
        ];
        $added = 0;
        foreach ($users as [$email, $first, $last, $year, $role, $isbns]) {
            $cu = local_campion_get_or_create_campion_user($email, [
                'firstname' => $first,
                'lastname' => $last,
                'school' => 'Demo Secondary College',
                'acaraid' => '99999',
                'yearlevel' => $year,
                'role' => $role,
            ]);
            $moodleuser = $DB->get_record('user', ['email' => $email, 'deleted' => 0], 'id', IGNORE_MULTIPLE);
            if ($moodleuser && empty($cu->moodleuserid)) {
                $DB->set_field('local_campion_users', 'moodleuserid', $moodleuser->id, ['id' => $cu->id]);
            }
            foreach ($isbns as $isbn) {
                if ($DB->record_exists('local_campion_subscriptions', ['campionuserid' => $cu->id, 'isbn' => $isbn])) {
                    continue;
                }
                $DB->insert_record('local_campion_subscriptions', (object)[
                    'campionuserid' => $cu->id,
                    'isbn' => $isbn,
                    'productname' => $products[$isbn],
                    'subscriptionperiod' => date('Y'),
                    'status' => 'active',
                    'chargeable' => 0,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
                $added++;
            }
        }
        local_campion_log('demo_seed', 'Demo records added: ' . $added . ' subscription(s)');
        return $added;
    }

    /**
     * URL-safe base64 encoding without padding.
     *
     * @param string $data
     * @return string
     */
    private static function base64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

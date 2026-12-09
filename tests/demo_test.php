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

namespace local_campion;

use local_campion\local\demo;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/campion/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(demo::class)]
/**
 * Tests for demo mode.
 *
 * @package   local_campion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \local_campion\local\demo
 */
final class demo_test extends \advanced_testcase {
    /**
     * Only reserved example domains count as demo addresses.
     */
    public function test_is_demo_email(): void {
        $this->assertTrue(demo::is_demo_email('ava.student@example.com'));
        $this->assertTrue(demo::is_demo_email('Teacher@School.Example.org'));
        $this->assertTrue(demo::is_demo_email('x@example.net'));
        $this->assertFalse(demo::is_demo_email('someone@gmail.com'));
        $this->assertFalse(demo::is_demo_email('someone@notexample.com'));
        $this->assertFalse(demo::is_demo_email('someone@example.com.au'));
        $this->assertFalse(demo::is_demo_email('not an email'));
    }

    /**
     * A demo token passes the same verification as a token from Campion.
     */
    public function test_minted_token_verifies(): void {
        $this->resetAfterTest();
        set_config('demomode', 1, 'local_campion');

        $token = demo::mint_token('ava.student@example.com', 'Ava', 'Student', 'abc123', '9780140328721');
        $reason = null;
        $payload = local_campion_validate_jwt($token, $reason);

        $this->assertIsArray($payload, (string)$reason);
        $this->assertSame('ava.student@example.com', $payload['email']);
        $this->assertSame('abc123', $payload['nonce']);
        $this->assertSame('9780140328721', $payload['resource_id']);
        $this->assertTrue(demo::payload_allowed($payload, $payload['email']));

        // The same token cannot be used twice.
        $this->assertFalse(local_campion_validate_jwt($token, $reason));
    }

    /**
     * Demo tokens are refused once demo mode is off, and never issued for real addresses.
     */
    public function test_demo_tokens_are_contained(): void {
        $this->resetAfterTest();
        set_config('demomode', 0, 'local_campion');

        $payload = ['email' => 'ava.student@example.com', 'demo' => true];
        $this->assertFalse(demo::payload_allowed($payload, $payload['email']));

        set_config('demomode', 1, 'local_campion');
        $this->assertTrue(demo::payload_allowed($payload, $payload['email']));
        $this->assertFalse(demo::payload_allowed(['demo' => true], 'someone@gmail.com'));
        $this->assertTrue(demo::payload_allowed(['email' => 'someone@gmail.com'], 'someone@gmail.com'));

        $this->expectException(\coding_exception::class);
        demo::mint_token('someone@gmail.com');
    }

    /**
     * Demo mode stands in for missing Campion credentials, and a real secret always wins.
     */
    public function test_demo_credentials(): void {
        $this->resetAfterTest();
        set_config('client_id', '', 'local_campion');
        set_config('client_secret', '', 'local_campion');
        set_config('demomode', 0, 'local_campion');
        $this->assertFalse(local_campion_sso_is_configured());

        set_config('demomode', 1, 'local_campion');
        $this->assertTrue(local_campion_sso_is_configured());
        $this->assertSame('demo', local_campion_get_client_id());
        $this->assertSame(demo::get_secret(), local_campion_get_client_secret());
        $this->assertStringContainsString('/local/campion/demo_iam.php', local_campion_build_auth_url('', 'st', 'x'));

        set_config('client_secret', 'real-secret', 'local_campion');
        $this->assertSame('real-secret', local_campion_get_client_secret());
    }

    /**
     * Adding demo data twice does not duplicate anything.
     */
    public function test_seed_is_repeatable(): void {
        global $DB;
        $this->resetAfterTest();

        $this->assertSame(4, demo::seed());
        $this->assertSame(0, demo::seed());
        $this->assertSame(3, $DB->count_records('local_campion_users'));
        $this->assertSame(3, $DB->count_records('local_campion_products'));
    }
}

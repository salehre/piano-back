<?php

namespace Tests\Unit;

use App\Support\AdminLogRules;
use PHPUnit\Framework\TestCase;

class AdminLogRulesTest extends TestCase
{
    public function test_action_codes(): void
    {
        $cases = [
            ['POST', 'api/admin/users/{id}/block', 'post_users_block'],
            ['DELETE', 'api/admin/users/{id}', 'delete_users'],
            ['DELETE', 'api/admin/users/{id}/avatar', 'delete_users_avatar'],
            ['PUT', 'api/admin/blog-terms/{kind}/{id}', 'put_blog_terms'],
            ['PATCH', 'api/admin/blog-comments/{id}', 'patch_blog_comments'],
            ['POST', 'api/admin/contact-messages/mark-all-read', 'post_contact_messages_mark_all_read'],
            ['PUT', 'api/admin/settings/plan', 'put_settings_plan'],
            ['PUT', 'api/admin/site-pages/{page}', 'put_site_pages'],
            ['POST', 'api/admin/gateways/sms/test', 'post_gateways_sms_test'],
            ['GET', 'api/admin/users/{id}/recordings/{recId}/audio', 'get_users_recordings_audio'],
        ];
        foreach ($cases as [$method, $uri, $expected]) {
            $this->assertSame($expected, AdminLogRules::action($method, $uri), "$method $uri");
        }
        // متد کوچک/بزرگ فرقی نداره
        $this->assertSame('post_coupons', AdminLogRules::action('post', 'api/admin/coupons'));
    }

    public function test_only_successful_writes_and_sensitive_reads_are_logged(): void
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'post'] as $method) {
            $this->assertTrue(AdminLogRules::shouldLog($method, 'api/admin/users/{id}', 200), $method);
            $this->assertTrue(AdminLogRules::shouldLog($method, 'api/admin/users/{id}', 204), $method);
            $this->assertFalse(AdminLogRules::shouldLog($method, 'api/admin/users/{id}', 422), $method);
            $this->assertFalse(AdminLogRules::shouldLog($method, 'api/admin/users/{id}', 500), $method);
        }
        $this->assertFalse(AdminLogRules::shouldLog('GET', 'api/admin/users', 200));
        $this->assertFalse(AdminLogRules::shouldLog('GET', 'api/admin/users/{id}/recordings', 200)); // فقط فهرست
        $this->assertTrue(AdminLogRules::shouldLog('GET', 'api/admin/users/{id}/recordings/{recId}/audio', 200));
        $this->assertFalse(AdminLogRules::shouldLog('GET', 'api/admin/users/{id}/recordings/{recId}/audio', 404));
    }

    public function test_params_are_kept_short_and_safe(): void
    {
        $this->assertSame(['id' => '12', 'kind' => 'tag'], AdminLogRules::cleanParams(['id' => '12', 'kind' => 'tag']));
        $this->assertSame(['id' => '5'], AdminLogRules::cleanParams(['id' => 5, 0 => 'x', 'obj' => new \stdClass(), 'arr' => ['a']]));
        $this->assertSame(['id' => str_repeat('a', 64)], AdminLogRules::cleanParams(['id' => str_repeat('a', 100)]));
        $this->assertSame([], AdminLogRules::cleanParams([]));
    }
}

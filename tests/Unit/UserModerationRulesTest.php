<?php

namespace Tests\Unit;

use App\Support\UserModerationRules;
use PHPUnit\Framework\TestCase;

class UserModerationRulesTest extends TestCase
{
    public function test_reason_is_optional_and_trimmed(): void
    {
        $this->assertSame([null, null], UserModerationRules::validateReason(null));
        $this->assertSame([null, null], UserModerationRules::validateReason('   '));
        $this->assertSame(['spam in comments', null], UserModerationRules::validateReason('  spam in comments  '));
        $this->assertSame([str_repeat('a', 200), null], UserModerationRules::validateReason(str_repeat('a', 200)));
    }

    public function test_reason_rejects_bad_input(): void
    {
        [$reason, $e] = UserModerationRules::validateReason(str_repeat('a', 201));
        $this->assertNull($reason);
        $this->assertSame(['admin.errors.moderation.reasonTooLong', ['max' => 200]], [$e['key'], $e['params']]);

        $this->assertSame('admin.errors.invalid', UserModerationRules::validateReason(5)[1]['key']);
        $this->assertSame('admin.errors.invalid', UserModerationRules::validateReason(['x'])[1]['key']);
    }

    public function test_admins_and_yourself_cannot_be_blocked(): void
    {
        $this->assertSame('admin.errors.moderation.cannotBlockSelf', UserModerationRules::blockError('support', true)['key']);
        $this->assertSame('admin.errors.moderation.cannotBlockSelf', UserModerationRules::blockError('admin', true)['key']);
        $this->assertSame('admin.errors.moderation.cannotBlockAdmin', UserModerationRules::blockError('admin', false)['key']);
        $this->assertNull(UserModerationRules::blockError('user', false));
        $this->assertNull(UserModerationRules::blockError('support', false));
    }

    public function test_scopes(): void
    {
        $this->assertSame(['learning'], UserModerationRules::parseScopes(['learning']));
        $this->assertSame(['scores', 'practice'], UserModerationRules::parseScopes(['scores', 'practice', 'scores']));
        foreach ([null, [], 'learning', ['nope'], ['learning', 5], ['a' => 'learning']] as $bad) {
            $this->assertNull(UserModerationRules::parseScopes($bad), json_encode($bad));
        }
    }
}

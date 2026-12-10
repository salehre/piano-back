<?php

namespace Tests\Unit;

use App\Support\UmamiRules;
use PHPUnit\Framework\TestCase;

class UmamiRulesTest extends TestCase
{
    private const ID = '9e78c29c-fe04-4e6a-84e4-f39499c89c11';

    private function self(array $over = []): array
    {
        return $over + ['mode' => 'selfhosted', 'baseUrl' => 'https://analytics.example.com/', 'websiteId' => self::ID, 'username' => 'admin', 'password' => 'secret'];
    }

    public function test_selfhosted_settings_are_normalized(): void
    {
        [$s, $e] = UmamiRules::validate($this->self(), UmamiRules::defaults());
        $this->assertNull($e);
        $this->assertSame('https://analytics.example.com', $s['baseUrl']);
        $this->assertSame('', $s['apiKey']);
        $this->assertTrue(UmamiRules::isConfigured($s));
    }

    public function test_blank_password_keeps_current(): void
    {
        $cur = UmamiRules::normalize(['mode' => 'selfhosted', 'password' => 'old-pass']);
        [$s] = UmamiRules::validate($this->self(['password' => '']), $cur);
        $this->assertSame('old-pass', $s['password']);
    }

    public function test_rejects_bad_input(): void
    {
        foreach ([
            ['mode' => 'x'], ['websiteId' => 'nope'], ['baseUrl' => 'ftp://a.com'], ['baseUrl' => 'https://a.com/?x=1'],
            ['username' => ''], ['password' => ''],
        ] as $over) {
            [$s, $e] = UmamiRules::validate($this->self($over), UmamiRules::defaults());
            $this->assertNull($s, json_encode($over));
            $this->assertNotNull($e);
        }
    }

    public function test_cloud_needs_api_key(): void
    {
        [$s, $e] = UmamiRules::validate(['mode' => 'cloud', 'websiteId' => self::ID], UmamiRules::defaults());
        $this->assertNull($s);
        [$s, $e] = UmamiRules::validate(['mode' => 'cloud', 'websiteId' => self::ID, 'apiKey' => 'api_abcdefgh1234'], UmamiRules::defaults());
        $this->assertNull($e);
        $this->assertTrue(UmamiRules::isConfigured($s));
    }

    public function test_window(): void
    {
        $w = UmamiRules::window('24h', 100_000_000);
        $this->assertSame(100_000_000 - 86_400_000, $w['startAt']);
        $this->assertSame('hour', $w['unit']);
        $this->assertNull(UmamiRules::window('1y', 1));
    }

    public function test_stats_new_and_old_shapes(): void
    {
        $new = UmamiRules::normalizeStats([
            'pageviews' => ['value' => 100, 'prev' => 50], 'visitors' => ['value' => 40, 'prev' => 40],
            'visits' => ['value' => 50, 'prev' => 25], 'bounces' => ['value' => 10, 'prev' => 5], 'totaltime' => ['value' => 5000, 'prev' => 1250],
        ]);
        $this->assertSame(['value' => 100, 'prev' => 50], $new['pageviews']);
        $this->assertSame(20.0, $new['bounceRate']['value']);
        $this->assertSame(100, $new['avgTime']['value']);
        $this->assertSame(50, $new['avgTime']['prev']);

        $old = UmamiRules::normalizeStats(['pageviews' => ['value' => 10, 'change' => 4], 'visits' => 5]);
        $this->assertSame(6, $old['pageviews']['prev']);
        $this->assertNull($old['visits']['prev']);
        $this->assertSame(0.0, $old['bounceRate']['value']);
        $this->assertSame(0, UmamiRules::normalizeStats(null)['visitors']['value']);
    }

    public function test_series_merges_and_sorts(): void
    {
        $r = UmamiRules::normalizeSeries([
            'pageviews' => [['x' => '2026-12-02', 'y' => 5], ['x' => '2026-12-01', 'y' => 3]],
            'sessions' => [['x' => '2026-12-01', 'y' => 2]],
        ]);
        $this->assertSame([['t' => '2026-12-01', 'pageviews' => 3, 'visitors' => 2], ['t' => '2026-12-02', 'pageviews' => 5, 'visitors' => 0]], $r);
        $this->assertSame([], UmamiRules::normalizeSeries('x'));
    }

    public function test_metrics_sorted_limited_and_cleaned(): void
    {
        $r = UmamiRules::normalizeMetrics([['x' => '/a', 'y' => 1], ['x' => '', 'y' => 9], ['x' => '/b', 'y' => 5], ['bad' => 1]], 2);
        $this->assertSame([['name' => '(none)', 'count' => 9], ['name' => '/b', 'count' => 5]], $r);
    }

    public function test_active_shapes(): void
    {
        $this->assertSame(3, UmamiRules::normalizeActive(['visitors' => 3]));
        $this->assertSame(2, UmamiRules::normalizeActive([['x' => 2]]));
        $this->assertNull(UmamiRules::normalizeActive(null));
    }
}

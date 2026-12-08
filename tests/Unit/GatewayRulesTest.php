<?php

namespace Tests\Unit;

use App\Support\GatewayRules;
use PHPUnit\Framework\TestCase;

class GatewayRulesTest extends TestCase
{
    private const MERCHANT = '123e4567-e89b-12d3-a456-426614174000';

    private function payment(array $over = []): array
    {
        return $over + [
            'enabled' => false, 'provider' => 'zarinpal', 'sandbox' => false,
            'priceMonthly' => 199000, 'priceYearly' => 2028000,
        ];
    }

    public function test_default_yearly_price_matches_site_formula(): void
    {
        $yearlyMonthly = (int) (round(GatewayRules::DEFAULT_PRICE_MONTHLY * 0.85 / 1000) * 1000);
        $this->assertSame($yearlyMonthly * 12, GatewayRules::DEFAULT_PRICE_YEARLY);
    }

    public function test_normalize_payment_falls_back_per_field(): void
    {
        $this->assertSame(GatewayRules::defaultPayment(), GatewayRules::normalizePayment(null));
        $n = GatewayRules::normalizePayment(['enabled' => 'yes', 'provider' => 'idpay', 'priceMonthly' => 5, 'priceYearly' => 3000000]);
        $this->assertFalse($n['enabled']);
        $this->assertSame('idpay', $n['provider']);
        $this->assertSame(GatewayRules::DEFAULT_PRICE_MONTHLY, $n['priceMonthly']);
        $this->assertSame(3000000, $n['priceYearly']);
    }

    public function test_validate_payment_ok_and_keeps_existing_secret(): void
    {
        $current = GatewayRules::defaultPayment();
        $current['zarinpalMerchantId'] = self::MERCHANT;

        [$s, $e] = GatewayRules::validatePayment($this->payment(['enabled' => true]), $current);
        $this->assertNull($e);
        $this->assertSame(self::MERCHANT, $s['zarinpalMerchantId']);
        $this->assertTrue($s['enabled']);

        [$s2] = GatewayRules::validatePayment($this->payment(['zarinpalMerchantId' => '  ']), $current);
        $this->assertSame(self::MERCHANT, $s2['zarinpalMerchantId']);
    }

    public function test_validate_payment_errors(): void
    {
        $empty = GatewayRules::defaultPayment();
        $key = fn (array $in) => GatewayRules::validatePayment($in, $empty)[1]['key'] ?? null;

        $this->assertSame('admin.errors.gateways.invalid', $key($this->payment(['provider' => 'x'])));
        $this->assertSame('admin.errors.gateways.invalid', $key($this->payment(['enabled' => 1])));
        $this->assertSame('admin.errors.gateways.prices', $key($this->payment(['priceMonthly' => 10])));
        $this->assertSame('admin.errors.gateways.prices', $key($this->payment(['priceMonthly' => 300000, 'priceYearly' => 200000])));
        $this->assertSame('admin.errors.gateways.merchant', $key($this->payment(['zarinpalMerchantId' => 'abc'])));
        $this->assertSame('admin.errors.gateways.idpayKey', $key($this->payment(['idpayApiKey' => 'a b'])));
        // روشن‌کردن بدون کلید ارائه‌دهنده‌ی انتخابی
        $this->assertSame('admin.errors.gateways.needsCredentials', $key($this->payment(['enabled' => true])));
        $this->assertSame('admin.errors.gateways.needsCredentials', $key($this->payment(['enabled' => true, 'provider' => 'idpay', 'zarinpalMerchantId' => self::MERCHANT])));
        $this->assertNull($key($this->payment(['enabled' => true, 'provider' => 'idpay', 'idpayApiKey' => 'abcd-1234-efgh'])));
    }

    public function test_payment_usable(): void
    {
        $p = GatewayRules::defaultPayment();
        $this->assertFalse(GatewayRules::paymentUsable($p));
        $p['enabled'] = true;
        $this->assertFalse(GatewayRules::paymentUsable($p));
        $p['zarinpalMerchantId'] = self::MERCHANT;
        $this->assertTrue(GatewayRules::paymentUsable($p));
        $p['provider'] = 'idpay';
        $this->assertFalse(GatewayRules::paymentUsable($p));
    }

    public function test_validate_sms(): void
    {
        $current = GatewayRules::defaultSms();
        $ok = ['provider' => 'smsir', 'apiKey' => 'abcdEFGH1234', 'templateId' => 100000, 'parameterName' => 'Code'];

        [$s, $e] = GatewayRules::validateSms($ok, $current);
        $this->assertNull($e);
        $this->assertSame($ok, $s);

        // کلید و قالب قبلی می‌مونن
        $saved = ['apiKey' => 'abcdEFGH1234', 'templateId' => 7] + $current;
        [$s2, $e2] = GatewayRules::validateSms(['provider' => 'smsir', 'parameterName' => 'CODE'], $saved);
        $this->assertNull($e2);
        $this->assertSame(7, $s2['templateId']);

        $key = fn (array $in, array $cur = null) => GatewayRules::validateSms($in, $cur ?? $current)[1]['key'] ?? null;
        $this->assertSame('admin.errors.gateways.invalid', $key(['provider' => 'kavenegar'] + $ok));
        $this->assertSame('admin.errors.gateways.smsKey', $key(['apiKey' => 'x y'] + $ok));
        $this->assertSame('admin.errors.gateways.smsTemplate', $key(['templateId' => '5'] + $ok));
        $this->assertSame('admin.errors.gateways.smsParameter', $key(['parameterName' => '1bad'] + $ok));
        $this->assertSame('admin.errors.gateways.smsNeedsConfig', $key(['apiKey' => ''] + $ok));
        // حالت تست (لاگ) بدون کلید هم ذخیره می‌شه
        $this->assertNull($key(['provider' => 'log', 'apiKey' => '', 'templateId' => 0] + $ok));
    }

    public function test_hint_never_reveals_secret(): void
    {
        $this->assertSame('', GatewayRules::hint(''));
        $this->assertSame('••••1234', GatewayRules::hint('abcdEFGH1234'));
    }
}

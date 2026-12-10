<?php

namespace App\Support\Umami;

use App\Support\UmamiRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * کلاینت API ی Umami. سرور خودمون: ورود با نام‌کاربری/رمز و توکن (کش می‌شه). Umami Cloud: هدر x-umami-api-key.
 * خطای ورود با کد 401 و هر خطای دیگه‌ی سرور Umami با کد 502 به‌صورت RuntimeException میاد.
 */
final class UmamiClient
{
    private const TOKEN_TTL = 3000;

    public function __construct(private readonly array $settings) {}

    /** @return mixed بدنه‌ی JSON */
    public function get(string $path, array $query = []): mixed
    {
        $response = $this->request($path, $query);
        if ($response->status() === 401 && $this->settings['mode'] === 'selfhosted') {
            Cache::forget($this->tokenKey()); // توکن منقضی شده؛ یک بار دوباره وارد می‌شیم
            $response = $this->request($path, $query);
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('umami auth failed', 401);
        }
        if (! $response->successful()) {
            throw new RuntimeException('umami responded '.$response->status(), $response->status());
        }

        return $response->json();
    }

    /** مسیر با پیشوند درست: سرور خودمون /api/…، کلود /v1/… */
    private function url(string $path): string
    {
        return $this->settings['mode'] === 'cloud'
            ? UmamiRules::CLOUD_BASE.$path
            : $this->settings['baseUrl'].'/api'.$path;
    }

    private function request(string $path, array $query)
    {
        $http = Http::acceptJson()->timeout(10)->withHeaders($this->authHeaders());

        return $http->get($this->url($path), $query);
    }

    private function authHeaders(): array
    {
        if ($this->settings['mode'] === 'cloud') {
            return ['x-umami-api-key' => $this->settings['apiKey']];
        }

        return ['Authorization' => 'Bearer '.$this->token()];
    }

    private function tokenKey(): string
    {
        return 'umami:token:'.md5($this->settings['baseUrl'].'|'.$this->settings['username'].'|'.$this->settings['password']);
    }

    private function token(): string
    {
        $cached = Cache::get($this->tokenKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $res = Http::acceptJson()->asJson()->timeout(10)->post($this->url('/auth/login'), [
            'username' => $this->settings['username'],
            'password' => $this->settings['password'],
        ]);
        if ($res->status() === 401 || $res->status() === 403 || $res->status() === 400) {
            throw new RuntimeException('umami login rejected', 401);
        }
        $token = $res->successful() ? $res->json('token') : null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('umami login failed', 502);
        }
        Cache::put($this->tokenKey(), $token, self::TOKEN_TTL);

        return $token;
    }
}

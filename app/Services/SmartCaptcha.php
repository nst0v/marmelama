<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class SmartCaptcha
{
    public function validate(Request $request): void
    {
        if (! config('services.smartcaptcha.enabled')) {
            return;
        }

        $siteKey = config('services.smartcaptcha.site_key');
        $secretKey = config('services.smartcaptcha.secret_key');
        $expectedHost = $this->normalizeHost(parse_url((string) config('app.url'), PHP_URL_HOST));

        if (! is_string($siteKey) || trim($siteKey) === ''
            || ! is_string($secretKey) || trim($secretKey) === ''
            || $expectedHost === null) {
            $this->unavailable();
        }

        $token = $request->input('smart-token');

        if (! is_string($token) || trim($token) === '' || strlen($token) > 16384) {
            throw ValidationException::withMessages([
                'smart-token' => 'Подтвердите, что вы не робот, и отправьте сообщение ещё раз.',
            ]);
        }

        try {
            // A token can only be validated once: do not automatically retry this request.
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(5)
                ->withoutRedirecting()
                ->post('https://smartcaptcha.cloud.yandex.ru/validate', [
                    'secret' => $secretKey,
                    'token' => $token,
                    'ip' => $request->ip(),
                ]);
        } catch (ConnectionException) {
            $this->unavailable();
        }

        if (! $response->ok()) {
            $this->unavailable();
        }

        if ($response->json('status') !== 'ok'
            || $this->normalizeHost($response->json('host')) !== $expectedHost) {
            throw ValidationException::withMessages([
                'smart-token' => 'Не удалось подтвердить проверку. Пройдите её заново и отправьте сообщение ещё раз.',
            ]);
        }
    }

    private function normalizeHost(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        // SmartCaptcha may return a hostname with a port. Never accept a URL or userinfo.
        $parts = parse_url('https://'.$value);

        if (! is_array($parts) || empty($parts['host'])
            || array_diff(array_keys($parts), ['scheme', 'host', 'port']) !== []) {
            return null;
        }

        $host = mb_strtolower(rtrim($parts['host'], '.'));

        if (function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }

        return is_string($host) && $host !== '' ? $host : null;
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages([
            'smart-token' => 'Проверка защиты от спама временно недоступна. Попробуйте позже или свяжитесь с нами по телефону.',
        ]);
    }
}

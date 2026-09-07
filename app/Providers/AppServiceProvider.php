<?php

namespace App\Providers;

use App\Models\Kitten;
use App\Models\SiteSetting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('contacts', function (Request $request): array {
            $ip = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
            $response = function (Request $request, array $headers) {
                $request->session()->forget('metrika_goal');
                // Preserve bounded form fields without storing tokens or arbitrary input.
                $input = [];
                foreach (['name' => 80, 'phone' => 40, 'email' => 160, 'message' => 3000, 'privacy_consent' => 1] as $field => $length) {
                    $value = $request->input($field);
                    if (is_string($value)) {
                        $input[$field] = mb_substr($value, 0, $length);
                    }
                }
                $request->session()->flashInput($input);
                $kittenId = filter_var($request->input('kitten_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $kittenSlug = $kittenId
                    ? Kitten::query()->whereKey($kittenId)->where('is_visible', true)->value('slug')
                    : null;

                return response()->view('errors.contact-throttled', [
                    'retryMinutes' => max(1, (int) ceil(($headers['Retry-After'] ?? 60) / 60)),
                    'contactUrl' => route('contacts', $kittenSlug ? ['kitten' => $kittenSlug] : []),
                ], 429, $headers);
            };

            return [
                Limit::perMinute(config('contact.per_minute'))->by('minute:'.$ip)->response($response),
                Limit::perHour(config('contact.per_hour'))->by('hour:'.$ip)->response($response),
            ];
        });

        View::composer('*', function ($view): void {
            $settings = SiteSetting::query()->pluck('value', 'key');

            $phone = $settings->get('phone', '+7 (913) 645-31-18');
            $phoneDigits = preg_replace('/\D+/', '', $phone) ?: '79136453118';
            $maxUrl = trim((string) $settings->get('max_url'));

            $view->with('site', [
                'name' => 'МарМелАма',
                'description' => 'Питомник европейской бурмы',
                'city' => 'Омск',
                'phone' => $phone,
                'phone_href' => '+'.$phoneDigits,
                'email' => $settings->get('admin_email', 'balovatskaya@mail.ru'),
                'vk' => 'https://vk.com/marmelama.omsk',
                'max' => $maxUrl !== ''
                    ? $maxUrl
                    : 'https://max.ru/u/f9LHodD0cOLonF7huHOgSikdjxmHiKhHhZntjhsg1BAWXZG3I4hzBkl4RtY',
                'max_label' => 'MAX',
                'telegram' => 'https://t.me/@MarMelAma_Omsk',
                'whatsapp' => 'https://wa.me/+79136453118',
            ]);
        });
    }
}

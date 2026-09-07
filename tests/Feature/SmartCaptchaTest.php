<?php

namespace Tests\Feature;

use App\Models\ContactRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SmartCaptchaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://marmelama.example',
            'services.smartcaptcha.enabled' => true,
            'services.smartcaptcha.site_key' => 'test-site-key',
            'services.smartcaptcha.secret_key' => 'test-secret-key',
        ]);

        Http::preventStrayRequests();
        Mail::fake();
    }

    public function test_disabled_captcha_does_not_load_widget_or_call_provider_and_accepts_normal_form(): void
    {
        config(['services.smartcaptcha.enabled' => false]);

        Http::fake();

        $this->get(route('contacts'))
            ->assertOk()
            ->assertDontSee('smartcaptcha.cloud.yandex.ru', false);

        $this->post(route('contacts.send'), $this->validData())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('metrika_goal', 'contact_request_sent');

        $this->assertDatabaseCount('contact_requests', 1);
        Http::assertNothingSent();
    }

    public function test_enabled_captcha_renders_public_key_without_secret_or_old_token(): void
    {
        $this->withSession(['_old_input' => [
            'smart-token' => 'expired-private-token',
            'name' => 'Анна',
            'message' => 'Интересует котёнок.',
        ]])->get(route('contacts'))
            ->assertOk()
            ->assertSee('data-sitekey="test-site-key"', false)
            ->assertSee('smartcaptcha.cloud.yandex.ru/captcha.js', false)
            ->assertSee('token-expired', false)
            ->assertSee('value="Анна"', false)
            ->assertSeeText('Интересует котёнок.')
            ->assertDontSee('test-secret-key', false)
            ->assertDontSee('expired-private-token', false);
    }

    public function test_missing_token_is_rejected_without_contact_creation_or_external_request(): void
    {
        Http::fake();

        $this->from(route('contacts'))->post(route('contacts.send'), $this->validData())
            ->assertRedirect(route('contacts'))
            ->assertSessionHasErrors('smart-token')
            ->assertSessionHasInput('name', 'Анна')
            ->assertSessionHasInput('message', 'Здравствуйте! Интересует свободный котёнок.')
            ->assertSessionMissing('metrika_goal');

        $this->withCookie(config('session.cookie'), session()->getId())
            ->get(route('contacts'))
            ->assertOk()
            ->assertSeeText('Подтвердите, что вы не робот, и отправьте сообщение ещё раз.');

        $this->assertDatabaseCount('contact_requests', 0);
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_valid_provider_response_accepts_the_request_and_posts_token_as_form_data(): void
    {
        Http::fake([
            'smartcaptcha.cloud.yandex.ru/validate' => Http::response([
                'status' => 'ok',
                'host' => 'marmelama.example',
            ]),
        ]);

        $this->post(route('contacts.send'), [...$this->validData(), 'smart-token' => 'valid-token'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('metrika_goal', 'contact_request_sent');

        $this->assertSame('sent', ContactRequest::query()->sole()->mail_status);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://smartcaptcha.cloud.yandex.ru/validate'
            && $request->method() === 'POST'
            && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
            && $request['secret'] === 'test-secret-key'
            && $request['token'] === 'valid-token'
            && $request['ip'] === '127.0.0.1');
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidResponses')]
    public function test_invalid_provider_responses_do_not_store_send_or_count_a_request(array|string $body, int $status): void
    {
        Http::fake(['smartcaptcha.cloud.yandex.ru/validate' => Http::response($body, $status)]);

        $this->from(route('contacts'))
            ->post(route('contacts.send'), [...$this->validData(), 'smart-token' => 'forged-token'])
            ->assertSessionHasErrors('smart-token')
            ->assertSessionMissing('metrika_goal');

        $this->assertDatabaseCount('contact_requests', 0);
        Http::assertSentCount(1);
        Mail::assertNothingOutgoing();
    }

    public static function invalidResponses(): array
    {
        return [
            'robot' => [['status' => 'failed', 'message' => ''], 200],
            'forged or expired token' => [['status' => 'failed', 'message' => 'Invalid or expired Token'], 200],
            'wrong host' => [['status' => 'ok', 'host' => 'attacker.example'], 200],
            'host suffix attack' => [['status' => 'ok', 'host' => 'marmelama.example.attacker.example'], 200],
            'empty host' => [['status' => 'ok', 'host' => ''], 200],
            'missing host' => [['status' => 'ok'], 200],
            'malformed host' => [['status' => 'ok', 'host' => ['marmelama.example']], 200],
            'URL instead of host' => [['status' => 'ok', 'host' => 'https://marmelama.example'], 200],
            'malformed JSON' => ['not JSON', 200],
            'HTTP failure' => [['status' => 'ok', 'host' => 'marmelama.example'], 503],
        ];
    }

    public function test_network_failure_fails_closed_and_preserves_form_values(): void
    {
        Http::fake(['smartcaptcha.cloud.yandex.ru/validate' => Http::failedConnection()]);

        $this->from(route('contacts'))
            ->post(route('contacts.send'), [...$this->validData(), 'smart-token' => 'valid-token'])
            ->assertSessionHasErrors('smart-token')
            ->assertSessionHasInput('phone', '+7 999 111-22-33')
            ->assertSessionMissingInput('smart-token')
            ->assertSessionMissing('metrika_goal');

        $this->assertDatabaseCount('contact_requests', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_normal_validation_errors_preserve_form_fields_without_flashing_the_captcha_token(): void
    {
        Http::fake();

        $this->post(route('contacts.send'), [
            ...$this->validData(),
            'privacy_consent' => '',
            'smart-token' => 'private-one-time-token',
        ])
            ->assertSessionHasErrors('privacy_consent')
            ->assertSessionHasInput('name', 'Анна')
            ->assertSessionMissingInput('smart-token');

        $this->assertDatabaseCount('contact_requests', 0);
        Http::assertNothingSent();
    }

    #[DataProvider('missingConfiguration')]
    public function test_incomplete_configuration_does_not_bypass_protection(string $key): void
    {
        config([$key => '']);

        Http::fake();

        $this->post(route('contacts.send'), [...$this->validData(), 'smart-token' => 'valid-token'])
            ->assertSessionHasErrors('smart-token');

        $this->assertDatabaseCount('contact_requests', 0);
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public static function missingConfiguration(): array
    {
        return [
            'site key' => ['services.smartcaptcha.site_key'],
            'secret key' => ['services.smartcaptcha.secret_key'],
            'public URL' => ['app.url'],
        ];
    }

    public function test_reused_token_is_checked_again_and_provider_rejection_prevents_second_request(): void
    {
        Http::fake([
            'smartcaptcha.cloud.yandex.ru/validate' => Http::sequence()
                ->push(['status' => 'ok', 'host' => 'marmelama.example'])
                ->push(['status' => 'failed', 'message' => 'Invalid or expired Token']),
        ]);

        $data = [...$this->validData(), 'smart-token' => 'single-use-token'];

        $this->post(route('contacts.send'), $data)->assertSessionHasNoErrors();

        $this->post(route('contacts.send'), [
            ...$data,
            'message' => 'Ещё интересует доставка в другой город.',
        ])->assertSessionHasErrors('smart-token');

        $this->assertDatabaseCount('contact_requests', 1);
        Http::assertSentCount(2);
    }

    public function test_punycode_provider_host_matches_cyrillic_public_domain(): void
    {
        config(['app.url' => 'https://мармелама.рф']);

        Http::fake([
            'smartcaptcha.cloud.yandex.ru/validate' => Http::response([
                'status' => 'ok',
                'host' => idn_to_ascii('мармелама.рф'),
            ]),
        ]);

        $this->post(route('contacts.send'), [...$this->validData(), 'smart-token' => 'valid-token'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('contact_requests', 1);
    }

    private function validData(): array
    {
        return [
            'name' => 'Анна',
            'phone' => '+7 999 111-22-33',
            'email' => 'anna@example.test',
            'message' => 'Здравствуйте! Интересует свободный котёнок.',
            'privacy_consent' => '1',
            'website' => '',
        ];
    }
}

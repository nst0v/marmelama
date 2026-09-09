<?php

namespace Tests\Feature;

use App\Models\ContactRequest;
use App\Models\Kitten;
use App\Models\SiteSetting;
use App\Services\ContactRequestMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class ContactSpamProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.smartcaptcha.enabled' => false]);
    }

    public function test_reported_promotion_is_quarantined_without_email_or_conversion(): void
    {
        Mail::shouldReceive('raw')->never();

        $this->withSession(['metrika_goal' => 'contact_request_sent'])
            ->from(route('contacts'))
            ->post(route('contacts.send'), $this->payload([
                'name' => 'Example',
                'email' => 'example@example.com.au',
                'message' => 'Your $25,000 promo code unlocks the fun https://telegra.ph/Win-the-1000000-jackpot-today-Message-ID-example',
            ]))
            ->assertRedirect(route('contacts'))
            ->assertSessionHas('status', 'Заявка принята. Мы свяжемся с вами.')
            ->assertSessionMissing('metrika_goal');

        $request = ContactRequest::query()->sole();
        $this->assertSame('spam', $request->status);
        $this->assertSame('suppressed', $request->mail_status);
        $this->assertSame(['promotional_link'], $request->spam_reasons);
        $this->assertNull($request->mail_sent_at);
        $this->assertNotNull($request->privacy_consented_at);

        // The mailer also enforces quarantine if another caller invokes it.
        app(ContactRequestMailer::class)->send($request);
    }

    #[DataProvider('genericSpamMessages')]
    public function test_confirmed_generic_template_is_quarantined_without_a_link(string $message): void
    {
        Mail::shouldReceive('raw')->never();

        $this->post(route('contacts.send'), $this->payload(['message' => $message]))
            ->assertSessionHas('status', 'Заявка принята. Мы свяжемся с вами.')
            ->assertSessionMissing('metrika_goal');

        $request = ContactRequest::query()->sole();
        $this->assertSame('spam', $request->status);
        $this->assertSame('suppressed', $request->mail_status);
        $this->assertSame(['generic_enquiry_template'], $request->spam_reasons);
        $this->assertSame(['Текст совпадает с подтверждённым шаблоном спам-заявки.'], $request->spam_reason_labels);
        $this->assertNull($request->mail_sent_at);
    }

    public static function genericSpamMessages(): array
    {
        return [
            'generic service and guarantees' => ['Здравствуйте! Вопрос по теме: ваша услуга. Интересуют гарантии. Готов обсудить детали по телефону.'],
            'generic cooperation and budget' => ['Добрый день! Нужен расчёт: условия сотрудничества. Важно уложиться в бюджет. Готов обсудить детали по телефону.'],
        ];
    }

    #[DataProvider('ordinaryBudgetAndGuaranteeMessages')]
    public function test_real_budget_and_guarantee_enquiries_are_delivered(string $message): void
    {
        Mail::shouldReceive('raw')->once();

        $this->post(route('contacts.send'), $this->payload(['message' => $message]))
            ->assertSessionHas('metrika_goal', 'contact_request_sent');

        $request = ContactRequest::query()->sole();
        $this->assertSame('new', $request->status);
        $this->assertSame('sent', $request->mail_status);
        $this->assertNull($request->spam_reasons);
    }

    public static function ordinaryBudgetAndGuaranteeMessages(): array
    {
        return [
            'specific health guarantee' => ['Здравствуйте! Интересуют гарантии здоровья котёнка. Готов обсудить детали по телефону.'],
            'delivery estimate' => ['Добрый день! Нужен расчёт: доставка котёнка в Москву. Важно уложиться в бюджет. Готов обсудить детали по телефону.'],
            'short ordinary enquiry' => ['Здравствуйте! Интересуют гарантии. Готов обсудить детали по телефону.'],
        ];
    }

    public function test_ordinary_foreign_enquiry_with_link_keeps_recipient_body_and_reply_to(): void
    {
        SiteSetting::query()->updateOrCreate(['key' => 'admin_email'], ['value' => 'owner@example.test']);
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $body, $callback): void {
            $this->assertStringContainsString('Заявка №', $body);
            $this->assertStringContainsString('Is this kitten available? https://example.com/kittens', $body);
            $email = new Email;
            $callback(new Message($email));
            $this->assertSame('owner@example.test', $email->getTo()[0]->getAddress());
            $this->assertSame('client@example.com.au', $email->getReplyTo()[0]->getAddress());
            $this->assertSame('Сообщение с сайта МарМелАма', $email->getSubject());
        });

        $this->post(route('contacts.send'), $this->payload([
            'name' => 'Robert',
            'phone' => '+61 400 000 000',
            'email' => 'client@example.com.au',
            'message' => 'Is this kitten available? https://example.com/kittens',
        ]))->assertSessionHas('metrika_goal', 'contact_request_sent');

        $request = ContactRequest::query()->sole();
        $this->assertSame('sent', $request->mail_status);
        $this->assertSame('new', $request->status);
        $this->assertNull($request->spam_reasons);
    }

    public function test_repeated_submission_is_stored_and_emailed_once_without_a_second_conversion(): void
    {
        Mail::shouldReceive('raw')->once();
        $data = $this->payload();

        $this->post(route('contacts.send'), $data)->assertSessionHas('metrika_goal');
        $this->post(route('contacts.send'), $data)
            ->assertSessionHas('status')
            ->assertSessionMissing('metrika_goal');

        $this->assertDatabaseCount('contact_requests', 1);
    }

    public function test_duplicate_comparison_normalizes_case_whitespace_and_phone_format(): void
    {
        Mail::shouldReceive('raw')->once();
        $this->post(route('contacts.send'), $this->payload())->assertSessionHas('metrika_goal');
        $this->post(route('contacts.send'), $this->payload([
            'name' => '  АННА ',
            'phone' => '+79991112233',
            'email' => 'ANNA@EXAMPLE.TEST',
            'message' => "ХОЧУ  УЗНАТЬ\nПОДРОБНЕЕ О КОТЁНКЕ.",
        ]))->assertSessionMissing('metrika_goal');

        $this->assertDatabaseCount('contact_requests', 1);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', ContactRequest::query()->sole()->submission_fingerprint);
    }

    public function test_quarantined_repeats_do_not_fill_the_database(): void
    {
        Mail::shouldReceive('raw')->never();
        $data = $this->payload(['message' => 'Free spins! https://example.com']);
        $this->post(route('contacts.send'), $data)->assertSessionMissing('metrika_goal');
        $this->post(route('contacts.send'), $data)->assertSessionMissing('metrika_goal');
        $this->assertDatabaseCount('contact_requests', 1);
    }

    public function test_different_contacts_and_kittens_are_not_collapsed(): void
    {
        Mail::shouldReceive('raw')->times(3);
        $kitten = Kitten::query()->create([
            'name' => 'Лея', 'slug' => 'spam-test-leya', 'sex' => 'female',
            'status' => 'available', 'is_visible' => true,
        ]);

        $this->post(route('contacts.send'), $this->payload())->assertSessionHas('metrika_goal');
        $this->post(route('contacts.send'), $this->payload(['phone' => '+7 999 999-99-99']))
            ->assertSessionHas('metrika_goal');
        $this->post(route('contacts.send'), $this->payload(['kitten_id' => $kitten->id]))
            ->assertSessionHas('metrika_goal');
        $this->assertDatabaseCount('contact_requests', 3);
    }

    public function test_duplicate_can_be_submitted_again_after_fifteen_minutes(): void
    {
        Mail::shouldReceive('raw')->twice();
        $this->post(route('contacts.send'), $this->payload())->assertSessionHas('metrika_goal');
        $this->travel(16)->minutes();
        $this->post(route('contacts.send'), $this->payload())->assertSessionHas('metrika_goal');
        $this->assertDatabaseCount('contact_requests', 2);
    }

    public function test_mailer_does_not_send_twice_even_with_stale_model_instances(): void
    {
        Mail::shouldReceive('raw')->once();
        $request = ContactRequest::query()->create([
            'name' => 'Анна', 'phone' => '+79991112233', 'message' => 'Здравствуйте!',
            'status' => 'new', 'mail_status' => 'pending',
        ]);
        $stale = $request->fresh();
        app(ContactRequestMailer::class)->send($request);
        app(ContactRequestMailer::class)->send($stale);
        $this->assertSame('sent', $request->fresh()->mail_status);
    }

    public function test_minute_limit_returns_retry_time_preserves_fields_and_does_not_send_mail(): void
    {
        Mail::shouldReceive('raw')->once();
        $kitten = Kitten::query()->create([
            'name' => 'Лея', 'slug' => 'rate-limit-leya', 'sex' => 'female',
            'status' => 'available', 'is_visible' => true,
        ]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('contacts.send'), $this->payload())->assertRedirect();
        }

        $this->post(route('contacts.send'), $this->payload(['smart-token' => 'do-not-store', 'kitten_id' => $kitten->id]))
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertSee('Слишком много отправок')
            ->assertSee(route('contacts', ['kitten' => $kitten->slug]).'#contact-form')
            ->assertSessionMissing('metrika_goal')
            ->assertSessionHas('_old_input.message', $this->payload()['message'])
            ->assertSessionMissing('_old_input.smart-token');
        $this->assertDatabaseCount('contact_requests', 1);
    }

    public function test_hour_limit_survives_minute_resets_and_is_isolated_by_client_ip(): void
    {
        Mail::shouldReceive('raw')->times(3);
        $this->freezeTime();
        for ($minute = 0; $minute < 4; $minute++) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->post(route('contacts.send'), $this->payload())->assertRedirect();
            }
            $this->travel(61)->seconds();
        }

        $this->post(route('contacts.send'), $this->payload())
            ->assertStatus(429)->assertHeader('Retry-After')->assertSessionMissing('metrika_goal');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.25'])
            ->post(route('contacts.send'), $this->payload(['name' => 'Ирина']))
            ->assertSessionHas('metrika_goal');

        $this->travel(1)->hours();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('contacts.send'), $this->payload())->assertSessionHas('metrika_goal');
        $this->assertDatabaseCount('contact_requests', 3);
    }

    public function test_honeypot_cannot_send_mail_even_when_every_other_field_is_valid(): void
    {
        Mail::shouldReceive('raw')->never();
        $this->post(route('contacts.send'), $this->payload(['website' => 'https://example.com']))
            ->assertSessionHasErrors('website')->assertSessionMissing('metrika_goal');
        $this->assertDatabaseCount('contact_requests', 0);
    }

    public function test_captcha_tokens_are_not_flashed_on_ordinary_validation_errors(): void
    {
        Mail::shouldReceive('raw')->never();
        $this->post(route('contacts.send'), $this->payload(['name' => '', 'smart-token' => 'do-not-store']))
            ->assertSessionHasErrors('name')
            ->assertSessionMissing('_old_input.smart-token');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Анна',
            'phone' => '+7 999 111-22-33',
            'email' => 'anna@example.test',
            'message' => 'Хочу узнать подробнее о котёнке.',
            'privacy_consent' => '1',
            'website' => '',
        ], $overrides);
    }
}

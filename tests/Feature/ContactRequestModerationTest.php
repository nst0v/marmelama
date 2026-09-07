<?php

namespace Tests\Feature;

use App\Filament\Resources\ContactRequests\Pages\EditContactRequest;
use App\Filament\Resources\ContactRequests\Pages\ListContactRequests;
use App\Filament\Resources\ContactRequests\Pages\ViewContactRequest;
use App\Models\ContactRequest;
use App\Models\User;
use App\Services\ContactRequestModeration;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class ContactRequestModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_spam_has_a_separate_tab_and_status_filters_work_in_all_requests(): void
    {
        $regular = $this->request();
        $spam = $this->request(['name' => 'Реклама', 'status' => 'spam', 'mail_status' => 'suppressed']);

        $component = Livewire::test(ListContactRequests::class)
            ->assertSet('activeTab', 'requests')
            ->assertTableFilterVisible('status')
            ->assertTableFilterExists('status', fn (SelectFilter $filter): bool => ! array_key_exists('spam', $filter->getOptions()))
            ->assertCanSeeTableRecords([$regular])
            ->assertCanNotSeeTableRecords([$spam]);

        $this->assertSame('1', $component->instance()->getTabs()['spam']->getBadge());

        $component
            ->set('activeTab', 'spam')
            ->assertTableFilterHidden('status')
            ->assertCanSeeTableRecords([$spam])
            ->assertCanNotSeeTableRecords([$regular])
            ->set('activeTab', 'all')
            ->assertTableFilterVisible('status')
            ->assertTableFilterExists('status', fn (SelectFilter $filter): bool => array_key_exists('spam', $filter->getOptions()))
            ->assertCanSeeTableRecords([$regular, $spam])
            ->filterTable('status', 'spam')
            ->assertCanSeeTableRecords([$spam])
            ->assertCanNotSeeTableRecords([$regular])
            ->set('activeTab', 'requests')
            ->assertCanSeeTableRecords([$regular])
            ->assertCanNotSeeTableRecords([$spam])
            ->filterTable('status', 'new')
            ->set('activeTab', 'spam')
            ->assertCanSeeTableRecords([$spam])
            ->assertCanNotSeeTableRecords([$regular]);
    }

    public function test_quarantined_request_shows_reasons_and_escapes_untrusted_content_without_links(): void
    {
        $spam = $this->request([
            'status' => 'spam',
            'mail_status' => 'suppressed',
            'spam_reasons' => ['promotional_link'],
            'message' => '<a href="https://spam.example/promo">Jackpot</a>',
            'landing_url' => 'https://spam.example/landing',
            'referrer_url' => 'https://spam.example/referrer',
        ]);

        Livewire::test(ViewContactRequest::class, ['record' => $spam->getRouteKey()])
            ->assertSee('Ссылка вместе с рекламой выигрышей или казино.')
            ->assertSee('Не отправляется (спам)')
            ->assertSee('&lt;a href=', false)
            ->assertDontSee('href="https://spam.example/', false)
            ->assertDontSee('href="mailto:', false)
            ->assertDontSee('href="tel:', false)
            ->assertActionVisible('restore')
            ->assertActionHidden('mark_spam');
    }

    public function test_restoring_from_spam_tab_sends_one_notification_even_when_a_stale_restore_repeats(): void
    {
        Mail::shouldReceive('raw')->once()->withArgs(
            fn (string $body, callable $callback): bool => str_contains($body, 'Хочу узнать о котёнке.'),
        )->andReturnNull();

        $spam = $this->request([
            'status' => 'spam',
            'mail_status' => 'suppressed',
            'spam_reasons' => ['promotional_link'],
        ]);
        $stale = $spam->fresh();

        Livewire::test(ListContactRequests::class)
            ->set('activeTab', 'spam')
            ->callAction(TestAction::make('restore')->table($spam))
            ->assertHasNoActionErrors()
            ->assertCanNotSeeTableRecords([$spam]);

        $spam->refresh();

        $this->assertSame('new', $spam->status);
        $this->assertNull($spam->spam_reasons);
        $this->assertSame('sent', $spam->mail_status);
        $this->assertNotNull($spam->mail_sent_at);
        $this->assertFalse(app(ContactRequestModeration::class)->restore($stale));
    }

    public function test_owner_can_mark_a_request_as_spam_from_its_view_and_table(): void
    {
        Mail::shouldReceive('raw')->never();

        $pending = $this->request();

        Livewire::test(ViewContactRequest::class, ['record' => $pending->getRouteKey()])
            ->callAction('mark_spam')
            ->assertHasNoActionErrors()
            ->assertActionVisible('restore')
            ->assertSee('Отмечено как спам вручную.');

        $this->assertSame('spam', $pending->fresh()->status);
        $this->assertSame('suppressed', $pending->fresh()->mail_status);
        $this->assertSame(['manual'], $pending->fresh()->spam_reasons);

        $sent = $this->request(['mail_status' => 'sent', 'mail_sent_at' => now()]);

        Livewire::test(ListContactRequests::class)
            ->callAction(TestAction::make('mark_spam')->table($sent))
            ->assertHasNoActionErrors()
            ->assertCanNotSeeTableRecords([$sent]);

        $this->assertSame('spam', $sent->fresh()->status);
        $this->assertSame('sent', $sent->fresh()->mail_status);
        $this->assertNotNull($sent->fresh()->mail_sent_at);
    }

    public function test_restoring_does_not_resend_or_reset_sent_failed_or_sending_notifications(): void
    {
        Mail::shouldReceive('raw')->never();

        foreach (['sent', 'failed', 'sending'] as $mailStatus) {
            $spam = $this->request([
                'status' => 'spam',
                'mail_status' => $mailStatus,
                'spam_reasons' => ['manual'],
            ]);

            $this->assertTrue(app(ContactRequestModeration::class)->restore($spam));
            $this->assertSame('new', $spam->status);
            $this->assertSame($mailStatus, $spam->mail_status);
            $this->assertNull($spam->spam_reasons);
        }
    }

    public function test_marking_spam_suppresses_only_pending_and_failed_mail_and_is_idempotent(): void
    {
        Mail::shouldReceive('raw')->never();

        foreach (['pending', 'failed', 'sent', 'sending'] as $mailStatus) {
            $request = $this->request(['mail_status' => $mailStatus]);
            $service = app(ContactRequestModeration::class);

            $this->assertTrue($service->markSpam($request));
            $this->assertFalse($service->markSpam($request));
            $this->assertSame('spam', $request->status);
            $this->assertSame(
                in_array($mailStatus, ['pending', 'failed'], true) ? 'suppressed' : $mailStatus,
                $request->mail_status,
            );
        }
    }

    public function test_spam_notes_can_be_edited_but_submitting_a_regular_status_does_not_restore_it(): void
    {
        Mail::shouldReceive('raw')->never();

        $spam = $this->request([
            'status' => 'spam',
            'mail_status' => 'suppressed',
            'spam_reasons' => ['promotional_link'],
        ]);

        Livewire::test(EditContactRequest::class, ['record' => $spam->getRouteKey()])
            ->assertSee('Ссылка вместе с рекламой выигрышей или казино.')
            ->set('data.status', 'new')
            ->fillForm(['internal_notes' => 'Проверить обращение.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $spam->refresh();

        $this->assertSame('spam', $spam->status);
        $this->assertSame('suppressed', $spam->mail_status);
        $this->assertSame(['promotional_link'], $spam->spam_reasons);
        $this->assertSame('Проверить обращение.', $spam->internal_notes);
    }

    public function test_regular_status_dropdown_cannot_bypass_the_mark_spam_action(): void
    {
        Mail::shouldReceive('raw')->never();

        $request = $this->request();

        Livewire::test(EditContactRequest::class, ['record' => $request->getRouteKey()])
            ->set('data.status', 'spam')
            ->call('save')
            ->assertHasFormErrors(['status']);

        $this->assertSame('new', $request->fresh()->status);
        $this->assertSame('pending', $request->fresh()->mail_status);
    }

    public function test_stale_edit_preserves_quarantine_and_only_updates_notes(): void
    {
        Mail::shouldReceive('raw')->never();

        $request = $this->request();
        $stale = $request->fresh();
        app(ContactRequestModeration::class)->markSpam($request);

        app(ContactRequestModeration::class)->updateDetails($stale, [
            'status' => 'in_progress',
            'internal_notes' => 'Старая вкладка администратора.',
            'mail_status' => 'pending',
            'spam_reasons' => null,
        ]);

        $this->assertSame('spam', $stale->status);
        $this->assertSame('suppressed', $stale->mail_status);
        $this->assertSame(['manual'], $stale->spam_reasons);
        $this->assertSame('Старая вкладка администратора.', $stale->internal_notes);
    }

    public function test_restore_on_edit_page_refreshes_status_and_preserves_unsaved_notes(): void
    {
        Mail::shouldReceive('raw')->once()->andReturnNull();

        $spam = $this->request([
            'status' => 'spam',
            'mail_status' => 'suppressed',
            'spam_reasons' => ['promotional_link'],
        ]);

        Livewire::test(EditContactRequest::class, ['record' => $spam->getRouteKey()])
            ->fillForm(['internal_notes' => 'Это клиент.'])
            ->callAction('restore')
            ->assertHasNoActionErrors()
            ->assertSet('data.status', 'new')
            ->fillForm(['status' => 'in_progress'])
            ->call('save')
            ->assertHasNoFormErrors();

        $spam->refresh();

        $this->assertSame('in_progress', $spam->status);
        $this->assertSame('sent', $spam->mail_status);
        $this->assertSame('Это клиент.', $spam->internal_notes);
    }

    private function request(array $attributes = []): ContactRequest
    {
        return ContactRequest::query()->create([
            'name' => 'Анна',
            'phone' => '+7 999 111-22-33',
            'email' => 'anna@example.test',
            'message' => 'Хочу узнать о котёнке.',
            'status' => 'new',
            'mail_status' => 'pending',
            ...$attributes,
        ]);
    }
}

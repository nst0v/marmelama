<?php

namespace App\Services;

use App\Models\ContactRequest;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ContactRequestMailer
{
    public function send(ContactRequest $contactRequest): void
    {
        // Claim the pending notification atomically, including after moderation.
        $claimed = ContactRequest::query()
            ->whereKey($contactRequest->id)
            ->where('status', '!=', 'spam')
            ->where('mail_status', 'pending')
            ->update(['mail_status' => 'sending']);

        if (! $claimed) {
            return;
        }

        try {
            $contactRequest->refresh()->load('kitten');
            $settings = SiteSetting::query()->pluck('value', 'key');
            $to = $settings->get('admin_email', 'balovatskaya@mail.ru') ?: config('mail.from.address');
            $kittenLabel = $contactRequest->kitten?->display_name;
            $subject = $kittenLabel
                ? "Заявка по котёнку {$kittenLabel} — МарМелАма"
                : 'Сообщение с сайта МарМелАма';
            $body = implode("\n", array_filter([
                "Заявка №{$contactRequest->id}",
                $kittenLabel ? "Котёнок: {$kittenLabel}" : null,
                "Имя: {$contactRequest->name}",
                "Телефон: {$contactRequest->phone}",
                'Email: '.($contactRequest->email ?? 'не указан'),
                'Источник: '.$contactRequest->source_label,
                filled($contactRequest->utm_campaign) ? 'Кампания: '.$contactRequest->utm_campaign : null,
                filled($contactRequest->utm_term) ? 'Поисковый запрос: '.$contactRequest->utm_term : null,
                '',
                $contactRequest->message,
            ], fn (?string $line): bool => $line !== null));

            Mail::raw($body, function ($message) use ($contactRequest, $subject, $to): void {
                $message->to($to)->subject($subject);

                if (filled($contactRequest->email)) {
                    $message->replyTo($contactRequest->email, $contactRequest->name);
                }
            });

            $contactRequest->update([
                'mail_status' => 'sent',
                'mail_sent_at' => now(),
                'mail_error' => null,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $contactRequest->update([
                'mail_status' => 'failed',
                'mail_error' => Str::limit($exception->getMessage(), 2000, ''),
            ]);
        }
    }
}

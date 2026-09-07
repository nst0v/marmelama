<?php

namespace App\Services;

use App\Models\ContactRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContactRequestModeration
{
    public function markSpam(ContactRequest $record): bool
    {
        $changed = DB::transaction(function () use ($record): bool {
            $current = ContactRequest::query()->lockForUpdate()->findOrFail($record->getKey());

            if ($current->status === 'spam') {
                return false;
            }

            $current->update([
                'status' => 'spam',
                'spam_reasons' => ['manual'],
                'mail_status' => in_array($current->mail_status, ['pending', 'failed'], true)
                    ? 'suppressed'
                    : $current->mail_status,
            ]);

            return true;
        });

        $record->refresh();

        return $changed;
    }

    public function restore(ContactRequest $record): bool
    {
        $result = DB::transaction(function () use ($record): ?bool {
            $current = ContactRequest::query()->lockForUpdate()->findOrFail($record->getKey());

            if ($current->status !== 'spam') {
                return null;
            }

            $shouldSend = $current->mail_status === 'suppressed';

            $current->update([
                'status' => 'new',
                'spam_reasons' => null,
                'mail_status' => $shouldSend ? 'pending' : $current->mail_status,
            ]);

            return $shouldSend;
        });

        $record->refresh();

        if ($result === true) {
            app(ContactRequestMailer::class)->send($record);
            $record->refresh();
        }

        return $result !== null;
    }

    public function updateDetails(ContactRequest $record, array $data): ContactRequest
    {
        DB::transaction(function () use ($record, $data): void {
            $current = ContactRequest::query()->lockForUpdate()->findOrFail($record->getKey());
            $updates = Arr::only($data, ['internal_notes']);

            if ($current->status !== 'spam' && array_key_exists('status', $data)) {
                $statuses = Arr::except(ContactRequest::STATUSES, ['spam']);

                if (! is_string($data['status']) || ! array_key_exists($data['status'], $statuses)) {
                    throw ValidationException::withMessages([
                        'data.status' => 'Используйте действие «В спам» или «Восстановить» для изменения отметки спама.',
                    ]);
                }

                $updates['status'] = $data['status'];
            }

            $current->update($updates);
        });

        return $record->refresh();
    }
}

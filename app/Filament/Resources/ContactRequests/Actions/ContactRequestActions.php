<?php

namespace App\Filament\Resources\ContactRequests\Actions;

use App\Filament\Resources\ContactRequests\Pages\EditContactRequest;
use App\Models\ContactRequest;
use App\Services\ContactRequestModeration;
use Filament\Actions\Action;
use Livewire\Component;

class ContactRequestActions
{
    public static function markSpam(): Action
    {
        return Action::make('mark_spam')
            ->label('В спам')
            ->color('gray')
            ->visible(fn (ContactRequest $record): bool => $record->status !== 'spam')
            ->successNotificationTitle('Заявка перемещена в спам')
            ->action(function (ContactRequest $record, Action $action, Component $livewire): void {
                app(ContactRequestModeration::class)->markSpam($record);

                if ($livewire instanceof EditContactRequest) {
                    $livewire->refreshFormData(['status', 'spam_reasons']);
                }

                $action->success();
            });
    }

    public static function restore(): Action
    {
        return Action::make('restore')
            ->label('Восстановить')
            ->color('success')
            ->visible(fn (ContactRequest $record): bool => $record->status === 'spam')
            ->successNotificationTitle('Заявка восстановлена')
            ->action(function (ContactRequest $record, Action $action, Component $livewire): void {
                app(ContactRequestModeration::class)->restore($record);

                if ($livewire instanceof EditContactRequest) {
                    $livewire->refreshFormData(['status', 'spam_reasons']);
                }

                $action->success();
            });
    }
}

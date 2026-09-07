<?php

namespace App\Filament\Resources\ContactRequests\Pages;

use App\Filament\Resources\ContactRequests\Actions\ContactRequestActions;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Services\ContactRequestModeration;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditContactRequest extends EditRecord
{
    protected static string $resource = ContactRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContactRequestActions::markSpam(),
            ContactRequestActions::restore(),
            ViewAction::make(),
            DeleteAction::make()->label('Удалить заявку'),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(ContactRequestModeration::class)->updateDetails($record, $data);
    }
}

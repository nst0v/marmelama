<?php

namespace App\Filament\Resources\ContactRequests\Pages;

use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Models\ContactRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListContactRequests extends ListRecords
{
    protected static string $resource = ContactRequestResource::class;

    public function updatedActiveTab(): void
    {
        $this->tableFilters['status']['value'] = null;
        $this->tableDeferredFilters['status']['value'] = null;

        parent::updatedActiveTab();
        $this->handleTableFilterUpdates();
    }

    public function getTabs(): array
    {
        return [
            'requests' => Tab::make('Заявки')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', '!=', 'spam')),
            'spam' => Tab::make('Спам')
                ->badge(fn (): int => ContactRequest::query()->where('status', 'spam')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'spam')),
            'all' => Tab::make('Все'),
        ];
    }
}

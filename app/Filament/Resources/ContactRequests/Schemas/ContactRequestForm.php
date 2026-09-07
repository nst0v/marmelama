<?php

namespace App\Filament\Resources\ContactRequests\Schemas;

use App\Models\ContactRequest;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;

class ContactRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Работа с заявкой')
                    ->description('Контактные данные и текст обращения нельзя случайно изменить здесь.')
                    ->schema([
                        Select::make('status')
                            ->label('Статус')
                            ->options(Arr::except(ContactRequest::STATUSES, ['spam']))
                            ->visible(fn (ContactRequest $record): bool => $record->status !== 'spam')
                            ->dehydrated(fn (ContactRequest $record): bool => $record->status !== 'spam')
                            ->required()
                            ->native(false),
                        TextEntry::make('status_label')
                            ->label('Статус')
                            ->visible(fn (ContactRequest $record): bool => $record->status === 'spam')
                            ->helperText('Чтобы вернуть заявку в работу, нажмите «Восстановить».'),
                        TextEntry::make('spam_reason_labels')
                            ->label('Причина отметки «Спам»')
                            ->visible(fn (ContactRequest $record): bool => $record->status === 'spam')
                            ->listWithLineBreaks()
                            ->columnSpanFull(),
                        Textarea::make('internal_notes')
                            ->label('Внутренняя заметка')
                            ->helperText('Эта заметка видна только в админке.')
                            ->rows(7)
                            ->maxLength(10000)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}

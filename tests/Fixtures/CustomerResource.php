<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

use AmjadIqbal\FilamentMergeDuplicates\Actions\MergeAction;
use AmjadIqbal\FilamentMergeDuplicates\Actions\MergeBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name'),
            TextInput::make('email'),
            TextInput::make('phone'),
            TextInput::make('city'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email'),
                TextColumn::make('phone'),
                TextColumn::make('city'),
            ])
            ->recordActions([MergeAction::make()])
            ->toolbarActions([MergeBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'duplicates' => CustomerDuplicates::route('/duplicates'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}

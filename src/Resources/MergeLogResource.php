<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Resources;

use AmjadIqbal\FilamentMergeDuplicates\Actions\UndoMergeAction;
use AmjadIqbal\FilamentMergeDuplicates\MergeDuplicatesPlugin;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use AmjadIqbal\FilamentMergeDuplicates\Resources\MergeLogResource\Pages\ListMergeLogs;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class MergeLogResource extends Resource
{
    protected static ?string $model = MergeLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsPointingIn;

    protected static ?string $slug = 'merge-log';

    public static function getModelLabel(): string
    {
        return __('merge-duplicates::merge-duplicates.log.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('merge-duplicates::merge-duplicates.log.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('merge-duplicates::merge-duplicates.log.navigation');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return MergeDuplicatesPlugin::current()?->getNavigationGroup() ?? config('merge-duplicates.merge_log_resource.navigation_group');
    }

    public static function getNavigationSort(): ?int
    {
        return MergeDuplicatesPlugin::current()?->getNavigationSort() ?? config('merge-duplicates.merge_log_resource.navigation_sort');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        $policy = Gate::getPolicyFor(MergeLog::class);

        if ($policy !== null) {
            return Gate::allows('viewAny', MergeLog::class);
        }

        $callback = MergeDuplicatesPlugin::current()?->getAuthorizeLogUsing();

        return $callback !== null ? (bool) $callback() : auth()->check();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('merged_at', 'desc')
            ->columns([
                TextColumn::make('merged_at')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.merged_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('model_type')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.type'))
                    ->formatStateUsing(fn (string $state): string => class_basename($state))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('survivor_label')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.kept'))
                    ->description(fn (MergeLog $record): string => '#'.$record->survivor_id)
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('loser_ids')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.merged'))
                    ->state(fn (MergeLog $record): string => collect($record->loser_ids)->map(fn ($id): string => '#'.$id)->implode(', ')),
                TextColumn::make('moved')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.moved'))
                    ->state(fn (MergeLog $record): int => $record->movedRowCount())
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('merged_by')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.by'))
                    ->state(fn (MergeLog $record): ?string => self::userLabel($record->mergedBy))
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.status'))
                    ->state(fn (MergeLog $record): string => $record->isUndone()
                        ? __('merge-duplicates::merge-duplicates.log.status.undone')
                        : __('merge-duplicates::merge-duplicates.log.status.merged'))
                    ->badge()
                    ->color(fn (MergeLog $record): string => $record->isUndone() ? 'gray' : 'success'),
            ])
            ->filters([
                SelectFilter::make('model_type')
                    ->label(__('merge-duplicates::merge-duplicates.log.columns.type'))
                    ->options(fn (): array => MergeLog::query()->distinct()->pluck('model_type')
                        ->mapWithKeys(fn (string $type): array => [$type => class_basename($type)])->all()),
                TernaryFilter::make('undone')
                    ->label(__('merge-duplicates::merge-duplicates.log.status.undone'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('undone_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('undone_at'),
                    ),
            ])
            ->recordActions([
                Action::make('details')
                    ->label(__('merge-duplicates::merge-duplicates.actions.details'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalHeading(fn (MergeLog $record): string => (string) $record->survivor_label)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('merge-duplicates::merge-duplicates.log.details.close'))
                    ->modalContent(fn (MergeLog $record) => view('merge-duplicates::log-details', ['log' => $record])),
                UndoMergeAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMergeLogs::route('/'),
        ];
    }

    private static function userLabel(?Model $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $raw = $user->getAttributes();

        return (string) ($raw['name'] ?? $raw['email'] ?? '#'.$user->getKey());
    }
}

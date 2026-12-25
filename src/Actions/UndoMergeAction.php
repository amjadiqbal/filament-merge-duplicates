<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Actions;

use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeAuthorizer;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeUndoer;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Undo one merge from the merge log.
 */
class UndoMergeAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'undoMerge';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('merge-duplicates::merge-duplicates.actions.undo'));
        $this->icon(Heroicon::OutlinedArrowUturnLeft);
        $this->color('gray');
        $this->requiresConfirmation();
        $this->modalIcon(Heroicon::OutlinedArrowUturnLeft);
        $this->modalDescription(__('merge-duplicates::merge-duplicates.log.undo_confirm'));
        $this->modalSubmitActionLabel(__('merge-duplicates::merge-duplicates.actions.undo'));

        $this->visible(fn (MergeLog $record): bool => ! $record->isUndone());

        $this->disabled(fn (MergeLog $record): bool => ! MergeUndoer::make()->canUndo($record)
            || ! (($survivor = $record->survivor()) && MergeAuthorizer::canUndo(auth()->user(), $survivor)));

        $this->action(function (MergeLog $record): void {
            try {
                MergeUndoer::make()->undo($record, auth()->user());
            } catch (MergeException $exception) {
                Notification::make()
                    ->danger()
                    ->title(__('merge-duplicates::merge-duplicates.notifications.undo_failed'))
                    ->body($exception->getMessage())
                    ->send();

                return;
            }

            Notification::make()
                ->success()
                ->title(__('merge-duplicates::merge-duplicates.notifications.undone'))
                ->body(__('merge-duplicates::merge-duplicates.notifications.undone_body'))
                ->send();
        });
    }
}

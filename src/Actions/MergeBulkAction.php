<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Actions;

use AmjadIqbal\FilamentMergeDuplicates\Concerns\ConfiguresMerge;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeForm;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Table bulk action: merge the ticked records.
 *
 *     ->toolbarActions([MergeBulkAction::make()])
 */
class MergeBulkAction extends BulkAction
{
    use ConfiguresMerge;

    public static function getDefaultName(): ?string
    {
        return 'mergeDuplicates';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('merge-duplicates::merge-duplicates.actions.merge_selected'));
        $this->icon(Heroicon::OutlinedArrowsPointingIn);
        $this->color('gray');
        $this->modalWidth(Width::SevenExtraLarge);
        $this->modalIcon(Heroicon::OutlinedArrowsPointingIn);
        $this->modalHeading(fn (Collection $records): string => __('merge-duplicates::merge-duplicates.modal.heading', ['count' => $records->count()]));
        $this->modalDescription(__('merge-duplicates::merge-duplicates.modal.description'));
        $this->modalSubmitActionLabel(__('merge-duplicates::merge-duplicates.modal.submit'));
        $this->deselectRecordsAfterCompletion();

        $this->visible(fn (): bool => $this->userCanMergeAny($this->getModel()));

        $this->mountUsing(function (Collection $records, BulkAction $action, ?Schema $schema): void {
            $max = (int) config('merge-duplicates.max_records_per_merge', 10);

            if ($records->count() < 2 || $records->count() > $max) {
                Notification::make()
                    ->warning()
                    ->title($records->count() < 2
                        ? __('merge-duplicates::merge-duplicates.errors.needs_two')
                        : __('merge-duplicates::merge-duplicates.errors.too_many', ['max' => $max]))
                    ->send();

                $action->cancel();
            }

            $schema?->fill([
                MergeForm::FIELD => MergeForm::defaults($this->definitionFor($records), $records->values()),
            ]);
        });

        $this->schema(fn (Collection $records): array => $records->count() < 2 ? [] : [
            MergeForm::field($this->definitionFor($records), $records),
        ]);

        $this->action(function (Collection $records, array $data): void {
            $this->runMerge($this->definitionFor($records), $records->values(), $data);
            $this->success();
        });

        $this->successNotification(null);
    }

    /**
     * @param  Collection<int, Model>  $records
     */
    protected function definitionFor(Collection $records): MergeDefinition
    {
        /** @var class-string<Model> $model */
        $model = $records->first() instanceof Model ? $records->first()::class : $this->getModel();

        return $this->getMergeDefinition($model);
    }
}

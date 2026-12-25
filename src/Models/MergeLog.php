<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One merge: what the kept record looked like before, every removed record in full, and every
 * related row that moved. Undo reads it back.
 *
 * @property int $id
 * @property class-string<Model> $model_type
 * @property string $survivor_id
 * @property string|null $survivor_label
 * @property list<int|string> $loser_ids
 * @property array<string, mixed> $survivor_before
 * @property array<string, array{from: mixed, to: mixed, source: int|string}> $survivor_changes
 * @property array<string, array<string, mixed>> $losers
 * @property list<array<string, mixed>> $relation_moves
 * @property string $loser_strategy
 * @property Carbon $merged_at
 * @property Carbon|null $undone_at
 */
class MergeLog extends Model
{
    use MassPrunable;

    protected $guarded = [];

    public function getTable(): string
    {
        return (string) config('merge-duplicates.table', 'merge_logs');
    }

    protected function casts(): array
    {
        return [
            'loser_ids' => 'array',
            'survivor_before' => 'array',
            'survivor_changes' => 'array',
            'losers' => 'array',
            'relation_moves' => 'array',
            'merged_at' => 'datetime',
            'undone_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function mergedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function undoneBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function movedRowCount(): int
    {
        return (int) collect($this->relation_moves)->sum(
            fn (array $move): int => $move['kind'] === 'has' ? count($move['keys']) : count($move['moved']) + count($move['dropped']),
        );
    }

    public function survivor(): ?Model
    {
        if (! class_exists($this->model_type)) {
            return null;
        }

        /** @var Model $model */
        $model = new ($this->model_type);
        $query = $model->newQueryWithoutScopes();

        return $query->whereKey($this->survivor_id)->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForRecord(Builder $query, Model $record): Builder
    {
        return $query->where('model_type', $record::class)->where('survivor_id', (string) $record->getKey());
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = config('merge-duplicates.log.prune_after_days');

        if ($days === null) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()->where('merged_at', '<', now()->subDays((int) $days));
    }
}

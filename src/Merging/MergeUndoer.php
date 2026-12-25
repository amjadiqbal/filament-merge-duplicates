<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Merging;

use AmjadIqbal\FilamentMergeDuplicates\Events\MergeUndone;
use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Plays a MergeLog backwards in one transaction: brings each removed record back exactly as it was,
 * moves every related row back, and restores the kept record's values that the merge changed.
 *
 * A value someone edited after the merge is left as it is now. A merge can only be undone while no
 * later merge touched the same kept record.
 */
final class MergeUndoer
{
    public function __construct(private readonly RelationMover $mover = new RelationMover) {}

    public static function make(): self
    {
        return app(self::class);
    }

    public function canUndo(MergeLog $log): bool
    {
        return ! $log->isUndone() && ! $this->hasNewerMerge($log) && class_exists($log->model_type);
    }

    public function undo(MergeLog $log, ?Authenticatable $user = null, bool $authorize = true): MergeLog
    {
        if (! class_exists($log->model_type)) {
            throw MergeException::survivorMissing();
        }

        /** @var Model $model */
        $model = new ($log->model_type);
        $connection = $model->getConnection();

        $log = $connection->transaction(function () use ($log, $model, $connection, $user, $authorize): MergeLog {
            /** @var MergeLog $log */
            $log = MergeLog::query()->whereKey($log->getKey())->lockForUpdate()->firstOrFail();

            if ($log->isUndone()) {
                throw MergeException::alreadyUndone();
            }

            if ($this->hasNewerMerge($log)) {
                throw MergeException::newerMergeExists();
            }

            $survivor = $model->newQueryWithoutScopes()->whereKey($log->survivor_id)->lockForUpdate()->first();

            if ($survivor === null) {
                throw MergeException::survivorMissing();
            }

            if ($authorize && ! MergeAuthorizer::canUndo($user, $survivor)) {
                throw MergeException::unauthorized();
            }

            $table = $model->getTable();
            $keyName = $model->getKeyName();

            foreach ($log->losers as $key => $attributes) {
                $exists = $connection->table($table)->where($keyName, $key)->exists();

                $exists
                    ? $connection->table($table)->where($keyName, $key)->update($attributes)
                    : $connection->table($table)->insert($attributes);
            }

            foreach (array_reverse($log->relation_moves) as $move) {
                $this->mover->undo($connection, $move);
            }

            $current = $survivor->getAttributes();
            $restored = $current;
            $changed = false;

            foreach ($log->survivor_changes as $attribute => $change) {
                if (! $this->same($current[$attribute] ?? null, $change['to'])) {
                    continue;
                }

                $restored[$attribute] = $change['from'];
                $changed = true;
            }

            if ($changed) {
                $survivor->setRawAttributes($restored);
                $survivor->save();
            }

            $log->forceFill(['undone_at' => now()]);

            if ($user instanceof Model) {
                $log->undoneBy()->associate($user);
            }

            $log->save();

            return $log;
        });

        event(new MergeUndone($log));

        return $log;
    }

    private function hasNewerMerge(MergeLog $log): bool
    {
        return MergeLog::query()
            ->where('model_type', $log->model_type)
            ->where('id', '>', $log->getKey())
            ->whereNull('undone_at')
            ->get(['id', 'survivor_id', 'loser_ids'])
            ->contains(fn (MergeLog $newer): bool => $newer->survivor_id === $log->survivor_id
                || in_array($log->survivor_id, array_map('strval', $newer->loser_ids), true));
    }

    private function same(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }

        return is_scalar($a) && is_scalar($b) && (string) $a === (string) $b;
    }
}

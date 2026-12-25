<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Merging;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Merging needs "update" on the kept record and "delete" on each removed one, plus "merge" on the
 * kept record when its policy defines a merge() method. Undo needs "undoMerge" when the policy
 * defines it, else "update". Pages and header actions show when the policy's mergeAny() allows it
 * (or, without that method, for any signed-in user); each merge still checks the records.
 */
final class MergeAuthorizer
{
    /**
     * @param  iterable<Model>  $losers
     */
    public static function canMerge(?Authenticatable $user, Model $survivor, iterable $losers): bool
    {
        if (! self::allows($user, 'update', $survivor)) {
            return false;
        }

        if (self::policyDefines($survivor, 'merge') && ! self::allows($user, 'merge', $survivor)) {
            return false;
        }

        foreach ($losers as $loser) {
            if (! self::allows($user, 'delete', $loser)) {
                return false;
            }
        }

        return true;
    }

    public static function canMergeAny(?Authenticatable $user, string $model): bool
    {
        $policy = Gate::getPolicyFor($model);

        if ($policy === null) {
            return (bool) config('merge-duplicates.authorize_without_policy', true);
        }

        if (method_exists($policy, 'mergeAny')) {
            return $user !== null && Gate::forUser($user)->allows('mergeAny', $model);
        }

        return $user !== null;
    }

    public static function canUndo(?Authenticatable $user, Model $survivor): bool
    {
        if (self::policyDefines($survivor, 'undoMerge')) {
            return self::allows($user, 'undoMerge', $survivor);
        }

        return self::allows($user, 'update', $survivor);
    }

    private static function allows(?Authenticatable $user, string $ability, Model $record): bool
    {
        if (Gate::getPolicyFor($record) === null) {
            return (bool) config('merge-duplicates.authorize_without_policy', true);
        }

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows($ability, $record);
    }

    private static function policyDefines(Model $record, string $method): bool
    {
        $policy = Gate::getPolicyFor($record);

        return $policy !== null && method_exists($policy, $method);
    }
}

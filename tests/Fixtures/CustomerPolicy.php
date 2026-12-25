<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

class CustomerPolicy
{
    public static bool $canDelete = true;

    public static bool $canMerge = true;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Customer $customer): bool
    {
        return true;
    }

    public function delete(User $user, Customer $customer): bool
    {
        return self::$canDelete;
    }

    public function merge(User $user, Customer $customer): bool
    {
        return self::$canMerge;
    }

    public function deleteAny(User $user): bool
    {
        return true;
    }
}

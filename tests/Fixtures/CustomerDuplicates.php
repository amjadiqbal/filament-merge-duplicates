<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

use AmjadIqbal\FilamentMergeDuplicates\Pages\FindDuplicates;

class CustomerDuplicates extends FindDuplicates
{
    protected static string $resource = CustomerResource::class;
}

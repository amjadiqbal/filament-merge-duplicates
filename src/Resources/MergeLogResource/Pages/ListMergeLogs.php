<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Resources\MergeLogResource\Pages;

use AmjadIqbal\FilamentMergeDuplicates\Resources\MergeLogResource;
use Filament\Resources\Pages\ListRecords;

class ListMergeLogs extends ListRecords
{
    protected static string $resource = MergeLogResource::class;
}

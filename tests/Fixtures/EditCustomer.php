<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

use AmjadIqbal\FilamentMergeDuplicates\Actions\MergeAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [MergeAction::make()];
    }
}

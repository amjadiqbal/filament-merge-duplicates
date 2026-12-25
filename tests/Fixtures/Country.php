<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $table = 'countries';

    protected $guarded = [];
}

<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    protected $table = 'comments';

    protected $guarded = [];
}

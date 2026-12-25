<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures;

use AmjadIqbal\FilamentMergeDuplicates\Contracts\DefinesMerging;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model implements DefinesMerging
{
    use SoftDeletes;

    protected $fillable = ['name', 'email', 'phone', 'city', 'notes', 'vip', 'country_id', 'meta'];

    protected function casts(): array
    {
        return ['vip' => 'boolean', 'meta' => 'array'];
    }

    public static function mergeDefinition(MergeDefinition $definition): MergeDefinition
    {
        return $definition->match([
            MatchRule::exact('email')->normalize('email'),
            MatchRule::exact('phone')->normalize('digits'),
            MatchRule::fuzzy('name', 0.9),
        ]);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withPivot('role');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}

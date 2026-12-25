<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Support;

use AmjadIqbal\FilamentMergeDuplicates\Contracts\DefinesMerging;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use Throwable;

/**
 * Everything the finder and the merger need to know about one model.
 */
final class MergeDefinition
{
    /**
     * @var list<MatchRule>
     */
    private array $rules = [];

    /**
     * @var list<string>|null
     */
    private ?array $attributes = null;

    /**
     * @var list<string>
     */
    private array $exceptAttributes = [];

    /**
     * @var list<string>|null
     */
    private ?array $relations = null;

    /**
     * @var list<string>
     */
    private array $exceptRelations = [];

    private ?Closure $titleUsing = null;

    /**
     * @var array<string, string>
     */
    private array $labels = [];

    private ?Closure $queryUsing = null;

    /**
     * @var array<string, list<string>>
     */
    private static array $discoveredRelations = [];

    /**
     * @param  class-string<Model>  $model
     */
    private function __construct(public readonly string $model)
    {
        if (! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("[{$model}] is not an Eloquent model.");
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function for(string $model): self
    {
        $definition = new self($model);

        if (is_subclass_of($model, DefinesMerging::class)) {
            $definition = $model::mergeDefinition($definition);
        }

        return $definition;
    }

    /**
     * @param  array<int, MatchRule>  $rules
     */
    public function match(array $rules): self
    {
        $this->rules = array_values($rules);

        return $this;
    }

    /**
     * The attributes offered in the compare grid. Default: fillable, or every column, minus keys,
     * timestamps and hidden attributes.
     *
     * @param  array<int, string>  $attributes
     */
    public function attributes(array $attributes): self
    {
        $this->attributes = array_values($attributes);

        return $this;
    }

    /**
     * @param  array<int, string>  $attributes
     */
    public function exceptAttributes(array $attributes): self
    {
        $this->exceptAttributes = array_values($attributes);

        return $this;
    }

    /**
     * The relations whose records move to the kept record. Default: every HasMany, HasOne, MorphMany,
     * MorphOne, BelongsToMany and MorphToMany method declared on the model with a return type.
     *
     * @param  array<int, string>  $relations
     */
    public function relations(array $relations): self
    {
        $this->relations = array_values($relations);

        return $this;
    }

    /**
     * @param  array<int, string>  $relations
     */
    public function exceptRelations(array $relations): self
    {
        $this->exceptRelations = array_values($relations);

        return $this;
    }

    /**
     * @param  array<string, string>  $labels  attribute => label shown in the compare grid
     */
    public function labels(array $labels): self
    {
        $this->labels = [...$this->labels, ...$labels];

        return $this;
    }

    public function getLabel(string $attribute): string
    {
        return $this->labels[$attribute] ?? Str::headline($attribute);
    }

    /**
     * @param  Closure(Model): string  $callback
     */
    public function titleUsing(Closure $callback): self
    {
        $this->titleUsing = $callback;

        return $this;
    }

    /**
     * Limit which records the duplicate scan looks at, e.g. one tenant.
     *
     * @param  Closure(Builder<Model>): mixed  $callback
     */
    public function modifyQueryUsing(Closure $callback): self
    {
        $this->queryUsing = $callback;

        return $this;
    }

    /**
     * @return list<MatchRule>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    public function newModel(): Model
    {
        return new ($this->model);
    }

    /**
     * @return Builder<Model>
     */
    public function newQuery(): Builder
    {
        $query = $this->newModel()->newQuery();

        if ($this->queryUsing !== null) {
            ($this->queryUsing)($query);
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    public function getAttributes(): array
    {
        $model = $this->newModel();

        $attributes = $this->attributes;

        if ($attributes === null) {
            $attributes = $model->getFillable();

            if ($attributes === []) {
                try {
                    $attributes = Schema::connection($model->getConnectionName())->getColumnListing($model->getTable());
                } catch (Throwable) {
                    $attributes = [];
                }
            }

            $attributes = array_diff($attributes, $model->getHidden(), $this->protectedAttributes($model));
        }

        return array_values(array_diff($attributes, $this->exceptAttributes));
    }

    /**
     * @return list<string>
     */
    public function getRelations(): array
    {
        $relations = $this->relations ?? self::discoverRelations($this->model);

        return array_values(array_diff($relations, $this->exceptRelations));
    }

    public function hasTitleCallback(): bool
    {
        return $this->titleUsing !== null;
    }

    public function getTitle(Model $record): string
    {
        if ($this->titleUsing !== null) {
            return (string) ($this->titleUsing)($record);
        }

        return $this->defaultTitle($record);
    }

    public function defaultTitle(Model $record): string
    {
        $raw = $record->getAttributes();

        foreach (['name', 'full_name', 'title', 'email', 'label'] as $attribute) {
            $value = $raw[$attribute] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return class_basename($record).' #'.$record->getKey();
    }

    public function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->model), true);
    }

    /**
     * @return list<string>
     */
    private function protectedAttributes(Model $model): array
    {
        $protected = [$model->getKeyName(), 'password', 'remember_token'];

        if ($model->usesTimestamps()) {
            $protected[] = $model->getCreatedAtColumn();
            $protected[] = $model->getUpdatedAtColumn();
        }

        if ($this->usesSoftDeletes() && method_exists($model, 'getDeletedAtColumn')) {
            $protected[] = $model->getDeletedAtColumn();
        }

        return array_values(array_filter($protected));
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<string>
     */
    public static function discoverRelations(string $model): array
    {
        if (isset(self::$discoveredRelations[$model])) {
            return self::$discoveredRelations[$model];
        }

        $found = [];
        $reflection = new ReflectionClass($model);

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            if ($method->getDeclaringClass()->getName() === Model::class
                || str_starts_with($method->getDeclaringClass()->getName(), 'Illuminate\\')) {
                continue;
            }

            if (self::returnsMovableRelation($method)) {
                $found[] = $method->getName();
            }
        }

        return self::$discoveredRelations[$model] = $found;
    }

    public static function isMovable(Relation $relation): bool
    {
        if ($relation instanceof BelongsTo || $relation instanceof HasOneOrManyThrough) {
            return false;
        }

        return $relation instanceof HasOneOrMany || $relation instanceof BelongsToMany;
    }

    private static function returnsMovableRelation(ReflectionMethod $method): bool
    {
        $type = $method->getReturnType();

        $names = match (true) {
            $type instanceof ReflectionNamedType => [$type->getName()],
            $type instanceof ReflectionUnionType => array_map(
                fn ($part): string => $part instanceof ReflectionNamedType ? $part->getName() : '',
                $type->getTypes(),
            ),
            default => [],
        };

        foreach ($names as $name) {
            if ($name === '' || ! class_exists($name)) {
                continue;
            }

            if (is_a($name, BelongsTo::class, true) || is_a($name, MorphTo::class, true) || is_a($name, HasOneOrManyThrough::class, true)) {
                continue;
            }

            if (is_a($name, HasOneOrMany::class, true) || is_a($name, BelongsToMany::class, true)) {
                return true;
            }
        }

        return false;
    }
}

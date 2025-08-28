<?php

namespace Soraspire\Searchable\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

trait Searchable
{
    /**
     * Scope search
     *
     * @param Builder $query
     * @param array|null $params
     * @return Builder
     */
    public function scopeSearch(Builder $query, ?array $params = null): Builder
    {
        $params = $params ?? request()->query();
        $tree = $this->buildRelationTree(Arr::except($params, ['order']));
        $this->applyRelationTree($query, $tree);
        $this->applyOrder($query, Arr::get($params, 'order'));

        return $query;
    }

    /**
     * Apply order to query
     *
     * @param Builder $query
     * @param string|null $orderParam
     * @return void
     */
    protected function applyOrder(Builder $query, ?string $orderParam): void
    {
        if (!$orderParam) {
            return;
        }

        $orders = explode(',', $orderParam);

        foreach ($orders as $order) {
            $parts = explode('__', $order);

            if (!in_array(count($parts), [2, 3])) {

                continue;
            }

            $direction = strtolower(array_pop($parts));
            if (!in_array($direction, ['asc', 'desc'])) {
                continue;
            }

            // order directly
            if (count($parts) === 1) {
                $query->orderBy($parts[0], $direction);
                continue;
            }

            $column       = array_pop($parts);
            $relationName = array_pop($parts);
            $model = $query->getModel();

            // check if relationship exists
            if (!method_exists($model, $relationName)) {
                return;
            }

            $relationObj = $model->$relationName();
            $related     = $relationObj->getRelated();
            $relatedTable = $related->getTable();
            $relatedKey   = $related->getKeyName();

            if (!$relationObj) {
                continue;
            }

            $relatedTable = $related->getTable();
            $relatedKey   = $related->getKeyName();
            $parentTable  = $relationObj->getParent()->getTable();

            if ($relationObj instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo) {
                // belongsTo: parentTable.foreignKey = related.primaryKey
                $foreignKey = $relationObj->getForeignKeyName();

                $query->orderBy(
                    $related::select($column)
                        ->whereColumn("{$relatedTable}.{$relatedKey}", "{$parentTable}.{$foreignKey}")
                        ->limit(1),
                    $direction
                );
            }
            elseif ($relationObj instanceof \Illuminate\Database\Eloquent\Relations\HasOne) {
                // hasOne: related.foreignKey = parent.localKey
                $foreignKey = $relationObj->getForeignKeyName();
                $localKey   = $relationObj->getLocalKeyName();

                $query->orderBy(
                    $related::select($column)
                        ->whereColumn("{$relatedTable}.{$foreignKey}", "{$parentTable}.{$localKey}")
                        ->limit(1),
                    $direction
                );
            }
            elseif ($relationObj instanceof \Illuminate\Database\Eloquent\Relations\HasMany) {
                // hasMany: Use MAX() or MIN() to get latest/earliest record
                $foreignKey = $relationObj->getForeignKeyName();
                $localKey   = $relationObj->getLocalKeyName();

                $query->orderBy(
                    $related::selectRaw("MAX({$column})")
                        ->whereColumn("{$relatedTable}.{$foreignKey}", "{$parentTable}.{$localKey}"),
                    $direction
                );
            }
        }
    }

    /**
     * Build relation tree from params
     *
     * @param array $params
     * @return array
     */
    protected function buildRelationTree(array $params): array
    {
        $tree = [];

        foreach ($params as $key => $value) {
            [$field, $operator, $segments] = $this->parseFieldOperator($key);

            $node = &$tree;

            foreach ($segments as $segment) {
                if (!isset($node[$segment])) {
                    $node[$segment] = [
                        '__self' => [],
                    ];
                }
                $node = &$node[$segment];
            }

            if (!isset($node)) {
                $node = [
                    '__self' => [],
                ];
            }

            $node['__self'][] = [$field, $operator, $value];
        }

        return $tree;
    }

    /**
     * Apply relation tree to query
     *
     * @param Builder $query
     * @param array $tree
     * @param string|null $relation
     * @return void
     */
    protected function applyRelationTree(Builder $query, array $tree, ?string $relation = null): void
    {
        foreach ($tree as $key => $data) {
            if ($key === '__self') {
                $query->orWhere(function ($query) use ($data, $relation) {
                    foreach ($data as [$field, $operator, $value]) {
                        if ($this->isAllowedColumn($field, $relation)) {
                            $this->applySearch($query, $field, $operator, $value);
                        }
                    }
                });
            } elseif (array_key_exists($key, $this->searchable) && is_array($this->searchable[$key])) {
                $query->orWhereHas($key, function ($q) use ($data, $key) {
                    $q->where(function ($q) use ($data, $key) {
                        $this->applyRelationTree($q, $data, $key);
                    });
                });
            }
        }
    }

    /**
     * Parse field and operator from key
     *
     * @param string $key
     * @return array
     */
    protected function parseFieldOperator(string $key): array
    {
        $segments = explode('__', $key);
        $operator = config("searchable.operators." . end($segments)) ? array_pop($segments) : config("searchable.operators.default", 'eq');
        $field = array_pop($segments);

        return [$field, $operator, $segments];
    }

    /**
     * Apply search condition to query
     *
     * @param Builder $query
     * @param string $column
     * @param string $operator
     * @param mixed $value
     */
    protected function applySearch(Builder $query, string $column, string $operator, mixed $value): void
    {
        $config = config("searchable.operators.{$operator}");
        if (!$config) {
            $query->orWhere($column, '=', $value);
            return;
        }

        switch ($config['type']) {
            case 'basic':
                $query->orWhere($column, $config['op'], $value);
                break;

            case 'like':
                $query->orWhere($column, 'like', str_replace('{val}', $value, $config['pattern']));
                break;

            case 'in':
                $value = $this->convertToArray($value);
                $query->orWhereIn($column, $value);
                break;

            case 'not_in':
                $value = $this->convertToArray($value);
                $query->orWhereNotIn($column, $value);
                break;

            case 'between':
                $values = $this->convertToArray($value);
                if (count($values) === 2) {
                    $query->orWhereBetween($column, $values);
                }
                break;

            case 'not_between':
                $values = $this->convertToArray($value);
                if (count($values) === 2) {
                    $query->orWhereNotBetween($column, $values);
                }
                break;

            case 'null':
                $query->orWhereNull($column);
                break;

            case 'not_null':
                $query->orWhereNotNull($column);
                break;

            case 'present':
                $query->orWhere(function ($q) use ($column) {
                    $q->whereNotNull($column)->where($column, '!=', '');
                });
                break;

            case 'blank':
                $query->orWhere(function ($q) use ($column) {
                    $q->whereNull($column)->orWhere($column, '=', '');
                });
                break;

            case 'raw':
                $sql = str_replace('{col}', $column, $config['sql']);
                if (str_contains($sql, '?')) {
                    $query->orWhereRaw($sql, [$value]);
                } else {
                    $query->orWhereRaw($sql);
                }
                break;

            default:
                $query->orWhere($column, '=', $value);
        }
    }

    /**
     * Convert value to array
     *
     * @param mixed $value
     * @return array
     */
    protected function convertToArray(mixed $value): array
    {
        if (is_string($value)) {
            return array_filter(explode(',', $value), fn($v) => $v !== '');
        }

        if ($value instanceof \Illuminate\Support\Collection) {
            return $value->toArray();
        }

        return is_array($value) ? $value : [$value];
    }

    /**
     * Control searchable field
     *
     * @param string $column
     * @param string|null $relation
     * @return bool
     */
    protected function isAllowedColumn(string $column, ?string $relation = null): bool
    {
        if (!property_exists($this, 'searchable')) return true;

        $searchable = $this->searchable;

        if ($relation) {
            return isset($searchable[$relation]) && in_array($column, $searchable[$relation]);
        }

        return in_array($column, $searchable);
    }
}

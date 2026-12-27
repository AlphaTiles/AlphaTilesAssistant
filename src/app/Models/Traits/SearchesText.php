<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait SearchesText
{
    public function scopeSearchText(Builder $query, array $columns): Builder
    {
        $search = request()->query('search');
        if (!is_string($search) || trim($search) === '') {
            return $query;
        }

        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search)) . '%';
        return $query->where(function (Builder $query) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $wrapped = $query->getQuery()->getGrammar()->wrap($column);
                $query->orWhereRaw("{$wrapped} LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }
}

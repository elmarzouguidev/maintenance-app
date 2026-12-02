<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;

/**
 * The search of a list (?q=, App\Support\ListSearch): the rows where one of the model's search
 * columns contains the text. A column may go through relations ("client.entreprise",
 * "invoice.client.entreprise"); % and _ in the text are searched literally.
 */
trait HasSearch
{
    /**
     * The columns the list search looks in.
     *
     * @return list<string>
     */
    abstract protected function searchColumns(): array;

    public function scopeSearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $query->where(function (Builder $query) use ($like): void {
            foreach ($this->searchColumns() as $column) {
                if (! str_contains($column, '.')) {
                    $query->orWhere($this->qualifyColumn($column), 'like', $like);

                    continue;
                }

                $relation = substr($column, 0, strrpos($column, '.'));
                $field = substr($column, strrpos($column, '.') + 1);

                $query->orWhereHas($relation, fn (Builder $related) => $related->where($related->qualifyColumn($field), 'like', $like));
            }
        });
    }
}

<?php

namespace App\Services\Groups;

use Laravel\Scout\Builder;
use Laravel\Scout\Engines\DatabaseEngine;

class GroupPostSearchEngine extends DatabaseEngine
{
    protected function addTextSearchConstraints($query, Builder $builder, array $columns, array $prefixColumns = [], array $fullTextColumns = [])
    {
        if (blank($builder->query)) {
            return $query;
        }

        return GroupPostSearchService::constrain(
            $query,
            GroupPostSearchService::terms((string) $builder->query),
            $builder->modelConnectionType() === 'pgsql' ? 'ilike' : 'like',
            ($builder->options[GroupPostSearchService::MATCH_OPTION] ?? null) === 'any',
            (int) ($builder->options[GroupPostSearchService::MIN_OPTION] ?? 1),
            empty($builder->orders),
        );
    }
}

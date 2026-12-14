<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Project;

use mglaman\DrupalOrg\Result\ResultInterface;

class ModuleSearchResult implements ResultInterface
{
    /**
     * @param int $total
     *   How many modules the index matched, before the limit and before
     *   modules without releases were dropped.
     * @param int $minCore
     *   The Drupal core major version every module supports; 0 for any.
     * @param ModuleItem[] $modules
     *   Best match first, unless another sort was asked for.
     */
    public function __construct(
        public readonly string $query,
        public readonly int $total,
        public readonly int $minCore,
        public readonly string $sort,
        public readonly array $modules,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'query' => $this->query,
            'total' => $this->total,
            'min_core' => $this->minCore,
            'sort' => $this->sort,
            'modules' => $this->modules,
        ];
    }
}

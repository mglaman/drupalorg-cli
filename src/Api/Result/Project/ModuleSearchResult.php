<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Project;

use mglaman\DrupalOrg\Result\ResultInterface;

class ModuleSearchResult implements ResultInterface
{
    /**
     * @param int $total
     *   How many modules the index matched, before the limit. Unless
     *   $includeUnreleased is set, this also counts modules without releases,
     *   which were dropped from $modules: see totalCountsShownModules().
     * @param int $minCore
     *   The Drupal core major version every module supports; 0 for any.
     * @param bool $includeUnreleased
     *   Whether modules without releases were kept.
     * @param ModuleItem[] $modules
     *   Best match first, unless another sort was asked for.
     */
    public function __construct(
        public readonly string $query,
        public readonly int $total,
        public readonly int $minCore,
        public readonly string $sort,
        public readonly bool $includeUnreleased,
        public readonly array $modules,
    ) {
    }

    /**
     * Whether $total counts the same kind of module as $modules.
     *
     * The index cannot filter on releases, so when modules without releases
     * are dropped, $total still counts them and is no "X of Y" total.
     */
    public function totalCountsShownModules(): bool
    {
        return $this->includeUnreleased;
    }

    public function jsonSerialize(): mixed
    {
        return [
            'query' => $this->query,
            'total' => $this->total,
            'min_core' => $this->minCore,
            'sort' => $this->sort,
            'include_unreleased' => $this->includeUnreleased,
            'modules' => $this->modules,
        ];
    }
}

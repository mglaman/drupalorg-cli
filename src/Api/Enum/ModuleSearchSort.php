<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Enum;

enum ModuleSearchSort: string
{
    case Relevance = 'relevance';
    case Usage = 'usage';
    case Newest = 'newest';
    case Name = 'name';

    /**
     * The JSON:API sort parameter, or null to keep the index's relevance order.
     */
    public function sortParameter(): ?string
    {
        return match ($this) {
            ModuleSearchSort::Relevance => null,
            ModuleSearchSort::Usage => '-active_installs_total',
            ModuleSearchSort::Newest => '-created',
            ModuleSearchSort::Name => 'title',
        };
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Enum;

/**
 * A project's development status, as named on its Drupal.org page.
 */
enum ModuleDevelopmentStatus: string
{
    use ModuleStatusTrait;

    case UnderActiveDevelopment = 'under active development';
    case MaintenanceFixesOnly = 'maintenance fixes only';
    case NoFurtherDevelopment = 'no further development';
    case Obsolete = 'obsolete';

    /**
     * The taxonomy term UUID the search index filters on.
     */
    public function uuid(): string
    {
        return match ($this) {
            ModuleDevelopmentStatus::UnderActiveDevelopment => 'e767288c-9800-4fb4-aeb8-8c311533838a',
            ModuleDevelopmentStatus::MaintenanceFixesOnly => '219c1cf2-dd7f-474b-9dd5-a26643fbc699',
            ModuleDevelopmentStatus::NoFurtherDevelopment => '0e260036-be60-4f88-9aa5-f9db2eee678a',
            ModuleDevelopmentStatus::Obsolete => 'f42e375f-de53-40fc-ad5e-25c422b05fa7',
        };
    }
}

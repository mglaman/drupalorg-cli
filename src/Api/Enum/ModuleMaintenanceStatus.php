<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Enum;

/**
 * A project's maintenance status, as named on its Drupal.org page.
 */
enum ModuleMaintenanceStatus: string
{
    use ModuleStatusTrait;

    case ActivelyMaintained = 'actively maintained';
    case MinimallyMaintained = 'minimally maintained';
    case SeekingCoMaintainers = 'seeking co-maintainer(s)';
    case SeekingNewMaintainer = 'seeking new maintainer';
    case Unsupported = 'unsupported';

    /**
     * The taxonomy term UUID the search index filters on.
     */
    public function uuid(): string
    {
        return match ($this) {
            ModuleMaintenanceStatus::ActivelyMaintained => '089406ad-304d-4737-80d1-2f08527ae49e',
            ModuleMaintenanceStatus::MinimallyMaintained => 'cee844e2-68b5-489d-bafa-6a0ade2b6dfd',
            ModuleMaintenanceStatus::SeekingCoMaintainers => '09a378d2-fd35-41f3-bff0-10d9801741a4',
            ModuleMaintenanceStatus::SeekingNewMaintainer => 'da38f99c-5b5a-41f6-99ce-7a78cc0e8396',
            ModuleMaintenanceStatus::Unsupported => '01beb22a-d9b2-4fa7-9497-e480a6706680',
        };
    }
}

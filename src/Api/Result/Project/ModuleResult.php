<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Project;

use mglaman\DrupalOrg\Result\ResultInterface;

class ModuleResult implements ResultInterface
{
    /**
     * @param string[] $supportedBranches
     *   Release branch prefixes the maintainers support, such as "8.x-1." or "2.0.".
     * @param ModuleReleaseItem[] $supportedReleases
     *   The newest release of each supported branch, stable when it has one.
     */
    public function __construct(
        public readonly ModuleItem $module,
        public readonly ?string $creator,
        public readonly array $supportedBranches,
        public readonly array $supportedReleases,
    ) {
    }

    /**
     * The command that adds the module to a site's Composer project.
     *
     * Composer picks the newest release that suits the site's core version.
     * Null when the module has no release to install.
     */
    public function composerRequire(): ?string
    {
        if (!$this->module->hasReleases) {
            return null;
        }
        return 'composer require ' . $this->module->composerPackage;
    }

    public function jsonSerialize(): mixed
    {
        return [
            'module' => $this->module,
            'creator' => $this->creator,
            'composer_require' => $this->composerRequire(),
            'supported_branches' => $this->supportedBranches,
            'supported_releases' => $this->supportedReleases,
        ];
    }
}

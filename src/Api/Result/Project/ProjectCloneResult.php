<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Project;

use mglaman\DrupalOrg\Enum\ProjectCloneOutcome;
use mglaman\DrupalOrg\Result\ResultInterface;

class ProjectCloneResult implements ResultInterface
{
    public function __construct(
        public readonly string $packageName,
        public readonly string $path,
        public readonly ProjectCloneOutcome $outcome,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'package' => $this->packageName,
            'path' => $this->path,
            'outcome' => $this->outcome->value,
        ];
    }
}

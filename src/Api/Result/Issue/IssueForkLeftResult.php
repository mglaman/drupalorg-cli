<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Issue;

use mglaman\DrupalOrg\Result\ResultInterface;

class IssueForkLeftResult implements ResultInterface
{
    public function __construct(
        public readonly string $gitLabProjectPath,
    ) {
    }

    public function forkUrl(): string
    {
        return 'https://git.drupalcode.org/' . $this->gitLabProjectPath;
    }

    public function jsonSerialize(): mixed
    {
        return [
            'gitlab_project_path' => $this->gitLabProjectPath,
            'url' => $this->forkUrl(),
        ];
    }
}

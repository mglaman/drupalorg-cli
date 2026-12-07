<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Issue;

use mglaman\DrupalOrg\Result\ResultInterface;

class IssueForksResult implements ResultInterface
{
    /**
     * @param IssueForkItem[] $forks
     */
    public function __construct(
        public readonly array $forks,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'forks' => $this->forks,
        ];
    }
}

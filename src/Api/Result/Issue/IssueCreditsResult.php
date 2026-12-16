<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Issue;

use mglaman\DrupalOrg\Entity\ContributionRecord;
use mglaman\DrupalOrg\Result\ResultInterface;

class IssueCreditsResult implements ResultInterface
{
    public function __construct(
        public readonly string $projectPath,
        public readonly int $issueIid,
        public readonly ContributionRecord $record,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'project_path' => $this->projectPath,
            'issue_iid' => $this->issueIid,
            'record_url' => $this->record->url(),
            'draft' => $this->record->draft,
            'contributors' => $this->record->contributors,
        ];
    }
}

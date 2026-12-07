<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Issue;

use mglaman\DrupalOrg\Enum\IssueState;

/**
 * An issue fork the current user is a member of, with its issue's status.
 */
class IssueForkItem implements \JsonSerializable
{
    /**
     * @param string $statusLabel
     *   The status as its source shows it: a Drupal.org status such as
     *   "Closed (fixed)", or a work item's state:: label or state.
     */
    public function __construct(
        public readonly int $gitLabProjectId,
        public readonly string $gitLabProjectPath,
        public readonly string $projectMachineName,
        public readonly int $issueId,
        public readonly string $lastActivityAt,
        public readonly IssueState $state,
        public readonly string $statusLabel,
        public readonly string $issueUrl,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'gitlab_project_id' => $this->gitLabProjectId,
            'gitlab_project_path' => $this->gitLabProjectPath,
            'project' => $this->projectMachineName,
            'issue_id' => $this->issueId,
            'last_activity_at' => $this->lastActivityAt,
            'state' => $this->state->value,
            'status' => $this->statusLabel,
            'issue_url' => $this->issueUrl,
        ];
    }
}

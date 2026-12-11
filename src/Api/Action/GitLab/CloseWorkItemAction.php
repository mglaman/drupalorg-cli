<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\GitLab;

use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\WorkItemRefResolver;
use mglaman\DrupalOrg\Result\Issue\WorkItemClosedResult;

/**
 * Closes a GitLab work item.
 *
 * Only the close itself: post a note, set state:: and why:: labels, and link
 * a duplicate with issue:comment, issue:label, and issue:relate.
 */
class CloseWorkItemAction
{
    public function __construct(
        private readonly Client $client,
        private readonly GitLabClient $gitLabClient,
    ) {
    }

    public function __invoke(string $refOrNid): WorkItemClosedResult
    {
        $ref = (new WorkItemRefResolver($this->client))->resolve($refOrNid);

        try {
            $alreadyClosed = $this->gitLabClient->getIssue($ref->projectPath, $ref->issueId)->state === 'closed';
            if (!$alreadyClosed) {
                $this->gitLabClient->closeIssue($ref->projectPath, $ref->issueId);
            }
        } catch (\Exception $e) {
            throw new \RuntimeException(sprintf(
                'Failed to close %s#%d: %s. If this project still uses a '
                . 'Drupal.org issue queue, change the status on Drupal.org instead.',
                $ref->projectPath,
                $ref->issueId,
                $e->getMessage(),
            ), 0, $e);
        }

        return new WorkItemClosedResult(
            projectPath: $ref->projectPath,
            issueIid: $ref->issueId,
            alreadyClosed: $alreadyClosed,
        );
    }
}

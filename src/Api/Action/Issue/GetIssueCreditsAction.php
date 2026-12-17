<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Issue;

use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\DrupalOrg;
use mglaman\DrupalOrg\GitLab\WorkItemRef;
use mglaman\DrupalOrg\Result\Issue\IssueCreditsResult;

/**
 * Reads who an issue's contribution record lists, and who it credits.
 *
 * A record points at the issue it was created for: the GitLab work item, or
 * the Drupal.org node for an issue created in a Drupal.org issue queue.
 */
class GetIssueCreditsAction implements ActionInterface
{
    public function __construct(
        private readonly Client $client,
    ) {
    }

    /**
     * @throws \RuntimeException
     *   When Drupal.org has no contribution record for the issue.
     */
    public function __invoke(WorkItemRef $ref): IssueCreditsResult
    {
        $drupalOrg = new DrupalOrg($this->client->getGuzzleClient());
        $record = $drupalOrg->getContributionRecord($ref->workItemUrl())
            ?? $drupalOrg->getContributionRecord('https://www.drupal.org/node/' . $ref->issueId);
        if ($record === null) {
            throw new \RuntimeException(sprintf(
                'Drupal.org has no contribution record for %s#%d.',
                $ref->projectPath,
                $ref->issueId,
            ));
        }
        return new IssueCreditsResult(
            projectPath: $ref->projectPath,
            issueIid: $ref->issueId,
            record: $record,
        );
    }
}

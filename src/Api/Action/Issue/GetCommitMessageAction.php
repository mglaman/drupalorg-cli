<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Issue;

use GuzzleHttp\Exception\ClientException;
use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\WorkItemRef;
use mglaman\DrupalOrg\Result\Issue\CommitMessageResult;

/**
 * Builds the suggested commit message for a work item.
 *
 * The title comes from the work item, because a contribution record keeps
 * the title the issue had when the record was created. The By: lines list
 * the people the record credits, by Drupal.org username.
 */
class GetCommitMessageAction implements ActionInterface
{
    private const TYPES_BY_CATEGORY = [
        'category::bug' => 'fix',
        'category::feature' => 'feat',
        'category::task' => 'task',
    ];

    public function __construct(
        private readonly Client $client,
        private readonly GitLabClient $gitLabClient,
    ) {
    }

    /**
     * @param string|null $type
     *   A conventional-commits type, such as "fix". When null, it comes from
     *   the work item's category:: label.
     *
     * @throws \InvalidArgumentException
     *   When the type is not valid, or no type is given and the work item's
     *   category has none.
     * @throws \RuntimeException
     *   When the work item or its contribution record is missing, or the
     *   record credits nobody.
     */
    public function __invoke(WorkItemRef $ref, ?string $type = null): CommitMessageResult
    {
        if ($type !== null && preg_match('/^[a-z]+(\([^()]+\))?!?$/', $type) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid type "%s". Use a lowercase conventional-commits type, such as fix, feat or task.',
                $type,
            ));
        }

        $label = $ref->projectPath . '#' . $ref->issueId;
        try {
            $workItem = $this->gitLabClient->getIssue($ref->projectPath, $ref->issueId);
        } catch (ClientException $e) {
            if ($e->getResponse()->getStatusCode() !== 404) {
                throw $e;
            }
            throw new \RuntimeException(sprintf(
                'GitLab has no work item %s. issue:commit-message reads the title from the GitLab work item, '
                . 'so it does not support issues that are still in a Drupal.org issue queue.',
                $label,
            ), 404, $e);
        }

        $type ??= self::typeFromLabels((array) ($workItem->labels ?? []));
        if ($type === null) {
            throw new \InvalidArgumentException(sprintf(
                'Pass --type: %s has no category::bug, category::feature or category::task label to take a type from.',
                $label,
            ));
        }

        $credits = (new GetIssueCreditsAction($this->client))($ref);
        $creditedNames = $credits->record->creditedNames();
        if ($creditedNames === []) {
            throw new \RuntimeException(sprintf(
                'The contribution record for %s credits nobody yet. Credit contributors at %s',
                $label,
                $credits->record->url(),
            ));
        }

        return new CommitMessageResult(
            type: $type,
            issueIid: $ref->issueId,
            title: trim((string) ($workItem->title ?? '')),
            creditedNames: $creditedNames,
            draft: $credits->record->draft,
            recordUrl: $credits->record->url(),
        );
    }

    /**
     * @param array<mixed> $labels
     */
    private static function typeFromLabels(array $labels): ?string
    {
        foreach ($labels as $label) {
            if (is_string($label) && isset(self::TYPES_BY_CATEGORY[$label])) {
                return self::TYPES_BY_CATEGORY[$label];
            }
        }
        return null;
    }
}

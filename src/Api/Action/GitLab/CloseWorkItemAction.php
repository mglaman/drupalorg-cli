<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\GitLab;

use GuzzleHttp\Exception\ClientException;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\ErrorMessage;
use mglaman\DrupalOrg\GitLab\WorkItemRef;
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
            $issue = $this->gitLabClient->getIssue($ref->projectPath, $ref->issueId);
            $alreadyClosed = ($issue->state ?? null) === 'closed';
            if (!$alreadyClosed) {
                $this->gitLabClient->closeIssue($ref->projectPath, $ref->issueId);
            }
        } catch (ClientException $e) {
            throw self::refused($ref, $e);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                sprintf('Failed to close %s#%d: %s', $ref->projectPath, $ref->issueId, $e->getMessage()),
                0,
                $e,
            );
        }

        return new WorkItemClosedResult(
            projectPath: $ref->projectPath,
            issueIid: $ref->issueId,
            alreadyClosed: $alreadyClosed,
        );
    }

    private static function refused(WorkItemRef $ref, ClientException $e): \RuntimeException
    {
        $status = $e->getResponse()->getStatusCode();
        $reason = ErrorMessage::from($e);
        $label = $ref->projectPath . '#' . $ref->issueId;
        $message = match (true) {
            $status === 404 => sprintf(
                'GitLab has no work item %s. If this project still uses a Drupal.org issue queue, change the status on Drupal.org instead.',
                $label,
            ),
            $status === 401 => sprintf(
                'GitLab needs a valid token to close %s. Set DRUPALORG_GITLAB_TOKEN, or store one with glab for git.drupalcode.org.',
                $label,
            ),
            $status === 403 && str_contains($reason, 'insufficient_scope') => sprintf(
                'GitLab refused to close %s: your token needs the "api" scope. %s',
                $label,
                $reason,
            ),
            $status === 403 => sprintf(
                'GitLab refused to close %s: your account cannot close work items in %s. %s',
                $label,
                $ref->projectPath,
                $reason,
            ),
            default => sprintf('Failed to close %s: %s', $label, $reason),
        };
        return new \RuntimeException($message, $status, $e);
    }
}

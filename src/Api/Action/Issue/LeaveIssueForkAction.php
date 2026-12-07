<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Issue;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\IssueProjectResolver;
use mglaman\DrupalOrg\Result\Issue\IssueForkLeftResult;

/**
 * Removes the current user's membership from an issue fork.
 *
 * This undoes the push access that issue:get-access grants. The fork and its
 * branches stay on GitLab.
 */
class LeaveIssueForkAction implements ActionInterface
{
    public function __construct(
        private readonly Client $client,
        private readonly GitLabClient $gitLabClient,
    ) {
    }

    /**
     * @param string|null $projectMachineName
     *   Project from an explicit qualifier; skips the Drupal.org lookup.
     *
     * @see IssueProjectResolver for the resolution order.
     */
    public function __invoke(string $nid, ?string $projectMachineName = null): IssueForkLeftResult
    {
        if (!$this->gitLabClient->hasToken()) {
            throw new \RuntimeException(
                'Leaving an issue fork needs a GitLab token. Set DRUPALORG_GITLAB_TOKEN, '
                . 'or run "glab auth login --hostname git.drupalcode.org".'
            );
        }

        $projectMachineName = (new IssueProjectResolver($this->client))->resolve($nid, $projectMachineName);
        $gitLabProjectPath = 'issue/' . $projectMachineName . '-' . $nid;

        try {
            $this->gitLabClient->deleteProjectMember($gitLabProjectPath, $this->gitLabClient->getCurrentUserId());
        } catch (BadResponseException $e) {
            throw new \RuntimeException(self::failureMessage($gitLabProjectPath, $e->getResponse()->getStatusCode()), 0, $e);
        } catch (GuzzleException $e) {
            throw new \RuntimeException(sprintf('Could not leave %s: %s', $gitLabProjectPath, $e->getMessage()), 0, $e);
        }

        return new IssueForkLeftResult($gitLabProjectPath);
    }

    private static function failureMessage(string $gitLabProjectPath, int $statusCode): string
    {
        return match ($statusCode) {
            403 => sprintf('GitLab refused to remove you from %s (403 Forbidden).', $gitLabProjectPath),
            404 => sprintf('%s does not exist, or you are not a direct member of it (404 Not Found).', $gitLabProjectPath),
            default => sprintf('Could not leave %s: GitLab answered %d.', $gitLabProjectPath, $statusCode),
        };
    }
}

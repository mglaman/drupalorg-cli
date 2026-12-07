<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Issue;

use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\DrupalOrg;
use mglaman\DrupalOrg\Entity\IssueNode;
use mglaman\DrupalOrg\Enum\IssueState;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\Entity\GitLabIssue;
use mglaman\DrupalOrg\IssueTrait;
use mglaman\DrupalOrg\Result\Issue\IssueForkItem;
use mglaman\DrupalOrg\Result\Issue\IssueForksResult;

/**
 * Lists the issue forks the current user is a member of, with the status of
 * each fork's issue.
 *
 * The number in a fork path is a Drupal.org node ID for projects with a
 * Drupal.org issue queue, and a work item iid for projects on GitLab work
 * items. The project decides which one, so status lookups go by project.
 */
class ListIssueForksAction implements ActionInterface
{
    use IssueTrait;

    private const FORK_PATH_PATTERN = '#^issue/([a-z0-9_]+)-(\d+)$#';

    /**
     * Requests sent at once, so hundreds of forks do not flood either API.
     */
    private const LOOKUP_BATCH_SIZE = 50;

    public function __construct(
        private readonly Client $client,
        private readonly GitLabClient $gitLabClient,
    ) {
    }

    /**
     * @param IssueState[] $states
     *   Keep only forks whose issue is in one of these states. Empty keeps all.
     */
    public function __invoke(array $states = []): IssueForksResult
    {
        if (!$this->gitLabClient->hasToken()) {
            throw new \RuntimeException(
                'Listing issue forks needs a GitLab token. Set DRUPALORG_GITLAB_TOKEN, '
                . 'or run "glab auth login --hostname git.drupalcode.org".'
            );
        }

        $forksByProject = [];
        foreach ($this->gitLabClient->getMemberProjects() as $project) {
            $path = (string) ($project->path_with_namespace ?? '');
            if (preg_match(self::FORK_PATH_PATTERN, $path, $matches) !== 1) {
                continue;
            }
            $forksByProject[$matches[1]][(int) $matches[2]] = $project;
        }

        $issueQueues = [];
        foreach (array_keys($forksByProject) as $machineName) {
            $issueQueues[$machineName] = $this->hasDrupalOrgIssueQueue($machineName);
        }
        $drupalOrgStatuses = $this->drupalOrgStatuses(array_filter(
            $forksByProject,
            static fn(string $machineName) => $issueQueues[$machineName] === true,
            ARRAY_FILTER_USE_KEY
        ));
        $workItemStatuses = $this->workItemStatuses(array_filter(
            $forksByProject,
            static fn(string $machineName) => $issueQueues[$machineName] === false,
            ARRAY_FILTER_USE_KEY
        ));

        $forks = [];
        foreach ($forksByProject as $machineName => $projects) {
            $statuses = match ($issueQueues[$machineName]) {
                true => $drupalOrgStatuses,
                false => $workItemStatuses[$machineName] ?? [],
                null => [],
            };
            foreach ($projects as $issueId => $project) {
                [$state, $label] = $statuses[$issueId] ?? [IssueState::Unknown, 'unknown'];
                if ($states !== [] && !in_array($state, $states, true)) {
                    continue;
                }
                $forks[] = new IssueForkItem(
                    gitLabProjectId: (int) $project->id,
                    gitLabProjectPath: (string) $project->path_with_namespace,
                    projectMachineName: $machineName,
                    issueId: $issueId,
                    lastActivityAt: (string) ($project->last_activity_at ?? ''),
                    state: $state,
                    statusLabel: $label,
                    issueUrl: $issueQueues[$machineName] === false
                        ? sprintf('https://git.drupalcode.org/project/%s/-/work_items/%d', $machineName, $issueId)
                        : sprintf('https://www.drupal.org/node/%d', $issueId),
                );
            }
        }

        usort($forks, static fn(IssueForkItem $a, IssueForkItem $b) => strcmp($a->lastActivityAt, $b->lastActivityAt));

        return new IssueForksResult($forks);
    }

    /**
     * @return bool|null
     *   Null when Drupal.org does not know the project.
     */
    private function hasDrupalOrgIssueQueue(string $machineName): ?bool
    {
        try {
            return $this->client->getProject($machineName)?->hasIssueQueue;
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Looks up Drupal.org issues for every project at once, so the batches
     * stay full however the forks spread across projects.
     *
     * @param array<string, array<int, \stdClass>> $forksByProject
     * @return array<int, array{IssueState, string}>
     */
    private function drupalOrgStatuses(array $forksByProject): array
    {
        $projectByNid = [];
        foreach ($forksByProject as $machineName => $projects) {
            foreach (array_keys($projects) as $nid) {
                $projectByNid[$nid] = $machineName;
            }
        }

        $drupalOrg = new DrupalOrg($this->client->getGuzzleClient());
        $statuses = [];
        foreach (array_chunk(array_keys($projectByNid), self::LOOKUP_BATCH_SIZE) as $batch) {
            $nodes = $drupalOrg->getIssueDetails(array_map('strval', $batch));
            foreach ($nodes as $nid => $node) {
                // A fork's number can match an unrelated node; only trust a
                // node that belongs to the fork's project.
                if (!$node instanceof IssueNode || $node->fieldProjectMachineName !== $projectByNid[(int) $nid]) {
                    continue;
                }
                $statuses[(int) $nid] = [
                    IssueState::fromDrupalOrgStatus($node->fieldIssueStatus),
                    $this->getIssueStatusLabel($node->fieldIssueStatus),
                ];
            }
        }
        return $statuses;
    }

    /**
     * Looks up work items for every project at once.
     *
     * @param array<string, array<int, \stdClass>> $forksByProject
     * @return array<string, array<int, array{IssueState, string}>>
     *   Statuses keyed by project machine name, then iid.
     */
    private function workItemStatuses(array $forksByProject): array
    {
        $refs = [];
        foreach ($forksByProject as $machineName => $projects) {
            foreach (array_keys($projects) as $iid) {
                $refs[] = [$machineName, $iid];
            }
        }

        $statuses = [];
        foreach (array_chunk($refs, self::LOOKUP_BATCH_SIZE) as $batch) {
            $iidsByProject = [];
            foreach ($batch as [$machineName, $iid]) {
                $iidsByProject['project/' . $machineName][] = $iid;
            }
            foreach ($this->gitLabClient->getIssuesByProject($iidsByProject) as $projectPath => $workItems) {
                $machineName = substr($projectPath, strlen('project/'));
                foreach ($workItems as $iid => $workItem) {
                    if (!$workItem instanceof GitLabIssue) {
                        continue;
                    }
                    $statuses[$machineName][$iid] = [
                        IssueState::fromWorkItem($workItem->state, $workItem->labels),
                        self::workItemStatusLabel($workItem),
                    ];
                }
            }
        }
        return $statuses;
    }

    /**
     * The work item's state, then its state:: label. A closed work item can
     * keep a stale label such as state::needsReview.
     */
    private static function workItemStatusLabel(GitLabIssue $workItem): string
    {
        foreach ($workItem->labels as $label) {
            if (str_starts_with($label, 'state::')) {
                return sprintf('%s (%s)', $workItem->state, $label);
            }
        }
        return $workItem->state;
    }
}

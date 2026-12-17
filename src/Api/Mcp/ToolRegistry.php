<?php

namespace mglaman\DrupalOrg\Mcp;

use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use mglaman\DrupalOrg\Action\GitLab\GetGitLabIssueAction;
use mglaman\DrupalOrg\Action\GitLab\ListGitLabIssuesAction;
use mglaman\DrupalOrg\Action\Issue\GetCommitMessageAction;
use mglaman\DrupalOrg\Action\Issue\GetIssueAction;
use mglaman\DrupalOrg\Action\Issue\GetIssueBranchNameAction;
use mglaman\DrupalOrg\Action\Issue\GetIssueCreditsAction;
use mglaman\DrupalOrg\Action\Issue\GetIssueForkAction;
use mglaman\DrupalOrg\Action\Issue\GetIssueLinkAction;
use mglaman\DrupalOrg\Action\Issue\GetLatestIssuePatchAction;
use mglaman\DrupalOrg\Action\Maintainer\GetMaintainerIssuesAction;
use mglaman\DrupalOrg\Action\MergeRequest\GetMergeRequestAction;
use mglaman\DrupalOrg\Action\MergeRequest\GetMergeRequestDiffAction;
use mglaman\DrupalOrg\Action\MergeRequest\GetMergeRequestFilesAction;
use mglaman\DrupalOrg\Action\MergeRequest\GetMergeRequestLogsAction;
use mglaman\DrupalOrg\Action\MergeRequest\GetMergeRequestStatusAction;
use mglaman\DrupalOrg\Action\MergeRequest\ListMergeRequestsAction;
use mglaman\DrupalOrg\Action\Project\GetModuleAction;
use mglaman\DrupalOrg\Action\Project\GetProjectContainsAction;
use mglaman\DrupalOrg\Action\Project\GetProjectIssuesAction;
use mglaman\DrupalOrg\Action\Project\GetProjectReleaseNotesAction;
use mglaman\DrupalOrg\Action\Project\GetProjectReleasesAction;
use mglaman\DrupalOrg\Action\Project\SearchModulesAction;
use mglaman\DrupalOrg\Action\Issue\SearchIssuesAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Enum\MaintainerIssueType;
use mglaman\DrupalOrg\Enum\MergeRequestState;
use mglaman\DrupalOrg\Enum\ModuleDevelopmentStatus;
use mglaman\DrupalOrg\Enum\ModuleMaintenanceStatus;
use mglaman\DrupalOrg\Enum\ModuleSearchSort;
use mglaman\DrupalOrg\Enum\ProjectIssueCategory;
use mglaman\DrupalOrg\Enum\ProjectIssueType;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\MergeRequestRef;
use mglaman\DrupalOrg\GitLab\WorkItemRef;
use mglaman\DrupalOrg\GitLab\WorkItemRefResolver;

class ToolRegistry
{
    private const NID_PATTERN = '^\d+$';

    public function __construct(
        private readonly Client $client,
        private readonly GitLabClient $gitLabClient = new GitLabClient(),
    ) {
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_show', description: 'Get details of a Drupal.org issue, optionally including comments.')]
    public function issueShow(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid,
        #[Schema(description: 'Whether to include issue comments.')]
        bool $withComments = false
    ): mixed {
        return (new GetIssueAction($this->client))($nid, $withComments)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_get_link', description: 'Get the URL for a Drupal.org issue.')]
    public function issueGetLink(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid
    ): mixed {
        return (new GetIssueLinkAction())($nid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_get_branch', description: 'Get the Git branch name for an issue.')]
    public function issueGetBranch(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid
    ): mixed {
        return (new GetIssueBranchNameAction($this->client, $this->gitLabClient))($nid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_get_patch_url', description: 'Get the latest patch URL for an issue.')]
    public function issueGetPatchUrl(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid
    ): mixed {
        return (new GetLatestIssuePatchAction($this->client))($nid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_get_fork', description: 'Get GitLab fork info for an issue.')]
    public function issueGetFork(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid
    ): mixed {
        return (new GetIssueForkAction($this->client, $this->gitLabClient))($nid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'project_get_issues', description: 'Get open issues for a Drupal.org project. Projects that migrated their issue queue to GitLab return GitLab work items in the gitlab_project_issues shape.')]
    public function projectGetIssues(
        #[Schema(description: "The project machine name (e.g. 'drupal', 'token', 'pathauto').")]
        string $machineName,
        #[Schema(description: 'Filter issues by status type.', enum: ['all', 'rtbc', 'review'])]
        string $type = 'all',
        #[Schema(description: 'Maximum number of issues to return.', minimum: 1, maximum: 100)]
        int $limit = 50,
        #[Schema(description: 'Filter issues by category.', enum: ['bug', 'task', 'feature', 'support', 'plan'])]
        ?string $category = null
    ): mixed {
        $project = $this->client->getProject($machineName);
        if ($project === null) {
            throw new \RuntimeException("Project '$machineName' not found.");
        }
        $issueType = ProjectIssueType::from($type);
        $issueCategory = $category !== null ? ProjectIssueCategory::from($category) : null;
        if (!$project->hasIssueQueue) {
            return (new ListGitLabIssuesAction($this->gitLabClient))($project->machineName, limit: $limit, type: $issueType, category: $issueCategory)->jsonSerialize();
        }
        return (new GetProjectIssuesAction($this->client))($project, $issueType, $limit, $issueCategory)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_search', description: 'Search issues for a Drupal.org project by title keyword.')]
    public function issueSearch(
        #[Schema(description: "The project machine name (e.g. 'drupal', 'token', 'pathauto').")]
        string $machineName,
        #[Schema(description: 'The search text to filter issue titles.')]
        string $query,
        #[Schema(description: 'Maximum number of issues to return.', minimum: 1, maximum: 100)]
        int $limit = 20
    ): mixed {
        $project = $this->client->getProject($machineName);
        if ($project === null) {
            throw new \RuntimeException("Project '$machineName' not found.");
        }
        return (new SearchIssuesAction($this->client))($project, $query, [], $limit)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'project_get_releases', description: 'List releases for a Drupal.org project.')]
    public function projectGetReleases(
        #[Schema(description: "The project machine name (e.g. 'drupal', 'token', 'pathauto').")]
        string $machineName
    ): mixed {
        $project = $this->client->getProject($machineName);
        if ($project === null) {
            throw new \RuntimeException("Project '$machineName' not found.");
        }
        return (new GetProjectReleasesAction($this->client))($project)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'project_contains', description: 'List the branches and tags of a Drupal.org project that contain a commit. Tags are ordered oldest first, so the first tag is the release that shipped the commit.')]
    public function projectContains(
        #[Schema(description: "The project machine name (e.g. 'drupal', 'token', 'pathauto').")]
        string $machineName,
        #[Schema(description: 'The commit SHA, full or abbreviated.')]
        string $sha
    ): mixed {
        $project = $this->client->getProject($machineName);
        if ($project === null) {
            throw new \RuntimeException("Project '$machineName' not found.");
        }
        return (new GetProjectContainsAction($this->gitLabClient))($project->machineName, $sha)->jsonSerialize();
    }

    /**
     * @param string[]|null $maintenanceStatuses
     * @param string[]|null $developmentStatuses
     */
    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'project_search', description: 'Search Drupal contributed modules by keyword, using the Solr index behind core\'s Project Browser. Results are relevance-ranked keyword matches, not semantic: pass meaningful terms such as "commerce paypal", not a sentence. By default leaves out obsolete, unmaintained, security-revoked and release-less modules, and modules without a Drupal 10+ release.')]
    public function projectSearch(
        #[Schema(description: 'Keywords to search for.')]
        string $keywords,
        #[Schema(description: 'Maximum number of modules to return.', minimum: 1, maximum: SearchModulesAction::MAX_LIMIT)]
        int $limit = SearchModulesAction::DEFAULT_LIMIT,
        #[Schema(description: 'Sort order.', enum: ['relevance', 'usage', 'newest', 'name'])]
        string $sort = 'relevance',
        #[Schema(description: 'Only modules with a release for this Drupal core major version or newer; 0 for any.', minimum: 0)]
        int $minCore = SearchModulesAction::DEFAULT_MIN_CORE,
        #[Schema(description: 'Only modules covered by the security advisory policy.')]
        bool $securityCovered = false,
        #[Schema(description: 'Only these maintenance statuses: actively maintained, minimally maintained, seeking co-maintainer(s), seeking new maintainer, unsupported.', items: ['type' => 'string'])]
        ?array $maintenanceStatuses = null,
        #[Schema(description: 'Only these development statuses: under active development, maintenance fixes only, no further development, obsolete.', items: ['type' => 'string'])]
        ?array $developmentStatuses = null,
        #[Schema(description: 'Keep modules that are unsupported or seeking a new maintainer.')]
        bool $includeUnmaintained = false,
        #[Schema(description: 'Keep obsolete modules.')]
        bool $includeObsolete = false,
        #[Schema(description: 'Keep modules that have no releases.')]
        bool $includeUnreleased = false
    ): mixed {
        return (new SearchModulesAction($this->client))(
            keywords: $keywords,
            limit: $limit,
            sort: ModuleSearchSort::from($sort),
            minCore: $minCore,
            securityCovered: $securityCovered,
            maintenanceStatuses: $maintenanceStatuses === null ? null : array_map(ModuleMaintenanceStatus::uuidFor(...), $maintenanceStatuses),
            developmentStatuses: $developmentStatuses === null ? null : array_map(ModuleDevelopmentStatus::uuidFor(...), $developmentStatuses),
            includeUnmaintained: $includeUnmaintained,
            includeObsolete: $includeObsolete,
            includeUnreleased: $includeUnreleased,
        )->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'project_show', description: 'Get details of a Drupal contributed module: active installs, security coverage, maintenance and development status, supported core versions, categories, description, the newest release of each supported branch with its core compatibility, and the composer require command. Use project_get_releases for the full release list.')]
    public function projectShow(
        #[Schema(description: "The module machine name (e.g. 'pathauto', 'token').", pattern: '^[a-z0-9_]+$')]
        string $machineName
    ): mixed {
        return (new GetModuleAction($this->client))($machineName)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'project_get_release_notes', description: 'Get release notes for a project version.')]
    public function projectGetReleaseNotes(
        #[Schema(description: "The project machine name (e.g. 'drupal', 'token', 'pathauto').")]
        string $machineName,
        #[Schema(description: "The release version string (e.g. '2.1.0', '8.x-1.5').")]
        string $version
    ): mixed {
        $project = $this->client->getProject($machineName);
        if ($project === null) {
            throw new \RuntimeException("Project '$machineName' not found.");
        }
        return (new GetProjectReleaseNotesAction($this->client))($project, $version)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'maintainer_get_issues', description: 'Get open issues for a Drupal.org maintainer.')]
    public function maintainerGetIssues(
        #[Schema(description: 'The Drupal.org username of the maintainer.')]
        string $user,
        #[Schema(description: 'Filter issues by status type.', enum: ['any', 'rtbc'])]
        string $type = 'any'
    ): mixed {
        return (new GetMaintainerIssuesAction())($user, MaintainerIssueType::from($type))->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'mr_list', description: 'List merge requests opened from a Drupal.org issue fork. Returns an empty list when the issue has no fork.')]
    public function mrList(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid,
        #[Schema(description: 'Filter merge requests by state.', enum: ['opened', 'closed', 'merged', 'all'])]
        string $state = 'opened'
    ): mixed {
        return (new ListMergeRequestsAction($this->client, $this->gitLabClient))($nid, MergeRequestState::from($state))->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'mr_diff', description: 'Get the unified diff for a merge request.')]
    public function mrDiff(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid,
        #[Schema(description: 'The merge request internal ID (IID).', minimum: 1)]
        int $mrIid
    ): mixed {
        return (new GetMergeRequestDiffAction($this->client, $this->gitLabClient))($nid, $mrIid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'mr_files', description: 'Get changed files for a merge request.')]
    public function mrFiles(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid,
        #[Schema(description: 'The merge request internal ID (IID).', minimum: 1)]
        int $mrIid
    ): mixed {
        return (new GetMergeRequestFilesAction($this->client, $this->gitLabClient))($nid, $mrIid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'mr_status', description: 'Get CI pipeline status for a merge request.')]
    public function mrStatus(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid,
        #[Schema(description: 'The merge request internal ID (IID).', minimum: 1)]
        int $mrIid
    ): mixed {
        return (new GetMergeRequestStatusAction($this->client, $this->gitLabClient))($nid, $mrIid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'mr_show', description: 'Get merge request state (draft, merge status, conflicts, blocking discussions, head pipeline), the work items it closes, and optionally its review notes. A merge request URL ending in #note_<id> also returns the notes and marks that note.')]
    public function mrShow(
        #[Schema(description: 'A Drupal.org issue node ID, a project-path!iid reference (e.g. project/drupal!708), or a merge request URL, optionally ending in #note_<id>.')]
        string $ref,
        #[Schema(description: 'The merge request internal ID (IID). Required when ref is an issue node ID.', minimum: 1)]
        ?int $mrIid = null,
        #[Schema(description: 'Whether to include non-system merge request notes.')]
        bool $withComments = false,
        #[Schema(description: 'Whether to keep drupalbot notes when including notes.')]
        bool $includeBotComments = false
    ): mixed {
        $mergeRequestRef = MergeRequestRef::tryParse($ref);
        if ($mergeRequestRef === null && !ctype_digit($ref)) {
            throw new \InvalidArgumentException("Invalid merge request reference: $ref");
        }
        $mrIid = $mergeRequestRef->mrIid ?? $mrIid;
        if ($mrIid === null) {
            throw new \InvalidArgumentException('mrIid is required when ref does not name a merge request.');
        }
        $nid = $mergeRequestRef === null ? $ref : '';
        return (new GetMergeRequestAction($this->client, $this->gitLabClient))(
            $nid,
            $mrIid,
            $mergeRequestRef,
            $withComments,
            $includeBotComments,
        )->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'mr_logs', description: 'Get failed CI job logs for a merge request.')]
    public function mrLogs(
        #[Schema(description: 'The Drupal.org issue node ID.', pattern: self::NID_PATTERN)]
        string $nid,
        #[Schema(description: 'The merge request internal ID (IID).', minimum: 1)]
        int $mrIid
    ): mixed {
        return (new GetMergeRequestLogsAction($this->client, $this->gitLabClient))($nid, $mrIid)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'gitlab_issue_show', description: 'Get details of a GitLab work item by URL. Use for projects that have migrated their issue queue to GitLab.')]
    public function gitlabIssueShow(
        #[Schema(description: 'The GitLab work item or issue URL (e.g. https://git.drupalcode.org/project/ai_context/-/work_items/3586157).')]
        string $workItemUrl
    ): mixed {
        $ref = WorkItemRef::tryParse($workItemUrl);
        if ($ref === null) {
            throw new \InvalidArgumentException("Invalid GitLab work item URL: $workItemUrl");
        }
        return (new GetGitLabIssueAction($this->gitLabClient))($ref)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_get_credits', description: 'List the people on an issue\'s Drupal.org contribution record (GitLab work item or Drupal.org issue queue), whether each is credited, and whether the record is still a draft (credit not saved yet).')]
    public function issueGetCredits(
        #[Schema(description: 'The issue: a NID, project_name#nid, or full work item URL.')]
        string $ref
    ): mixed {
        $workItem = (new WorkItemRefResolver($this->client))->resolve($ref);
        return (new GetIssueCreditsAction($this->client))($workItem)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'issue_get_commit_message', description: 'Get the suggested commit message for a GitLab work item: "{type}: #{nid} {title}" followed by a "By: {username}" line for each credited contributor. Check draft: when true, credit is not saved yet and can still change.')]
    public function issueGetCommitMessage(
        #[Schema(description: 'The work item: a NID, project_name#nid, or full work item URL.')]
        string $ref,
        #[Schema(description: 'Conventional-commits type, such as fix or feat. Omit to take it from the category:: label: bug is fix, feature is feat, task is task.')]
        ?string $type = null
    ): mixed {
        $workItem = (new WorkItemRefResolver($this->client))->resolve($ref);
        return (new GetCommitMessageAction($this->client, $this->gitLabClient))($workItem, $type)->jsonSerialize();
    }

    #[McpTool(annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true), name: 'gitlab_project_issues', description: 'List GitLab issues for a project that has migrated its issue queue to GitLab.')]
    public function gitlabProjectIssues(
        #[Schema(description: "The project machine name (e.g. 'ai_context', 'mcp_server').")]
        string $machineName,
        #[Schema(description: 'Issue state filter.', enum: ['opened', 'closed', 'all'])]
        string $state = 'opened',
        #[Schema(description: 'Maximum number of issues to return.', minimum: 1, maximum: 100)]
        int $limit = 25,
        #[Schema(description: 'Filter issues by status type.', enum: ['all', 'rtbc', 'review'])]
        string $type = 'all',
        #[Schema(description: 'Filter issues by category.', enum: ['bug', 'task', 'feature', 'support', 'plan'])]
        ?string $category = null
    ): mixed {
        $issueCategory = $category !== null ? ProjectIssueCategory::from($category) : null;
        return (new ListGitLabIssuesAction($this->gitLabClient))($machineName, $state, $limit, ProjectIssueType::from($type), $issueCategory)->jsonSerialize();
    }
}

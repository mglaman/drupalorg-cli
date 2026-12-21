<?php

namespace mglaman\DrupalOrgCli\Formatter;

use mglaman\DrupalOrg\Result\GitLab\GitLabIssueResult;
use mglaman\DrupalOrg\Result\GitLab\GitLabIssuesResult;
use mglaman\DrupalOrg\Result\Issue\IssueForkLeftResult;
use mglaman\DrupalOrg\Result\Issue\IssueForkResult;
use mglaman\DrupalOrg\Result\Issue\IssueForksResult;
use mglaman\DrupalOrg\Result\Issue\IssueResult;
use mglaman\DrupalOrg\Result\Issue\SlashCommandResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemCommentResult;
use mglaman\DrupalOrg\Result\Issue\IssueTemplateResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemCreatedResult;
use mglaman\DrupalOrg\Result\Issue\CommitMessageResult;
use mglaman\DrupalOrg\Result\Issue\IssueCreditsResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemClosedResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemLinkResult;
use mglaman\DrupalOrg\Result\Maintainer\MaintainerIssuesResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestDiffResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestFilesResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestListResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestStatusResult;
use mglaman\DrupalOrg\Result\Issue\IssueSearchResult;
use mglaman\DrupalOrg\Result\Project\ModuleResult;
use mglaman\DrupalOrg\Result\Project\ModuleSearchResult;
use mglaman\DrupalOrg\Result\Project\ProjectCloneResult;
use mglaman\DrupalOrg\Result\Project\ProjectContainsResult;
use mglaman\DrupalOrg\Result\Project\ProjectIssuesResult;
use mglaman\DrupalOrg\Result\Project\ProjectReleasesResult;
use mglaman\DrupalOrg\Result\ResultInterface;
use mglaman\DrupalOrg\Result\Skill\SkillListResult;

abstract class AbstractFormatter implements FormatterInterface
{
    final public function format(ResultInterface $result): string
    {
        return match (true) {
            $result instanceof IssueResult => $this->formatIssue($result),
            $result instanceof IssueForkResult => $this->formatIssueFork($result),
            $result instanceof IssueForksResult => $this->formatIssueForks($result),
            $result instanceof IssueForkLeftResult => $this->formatIssueForkLeft($result),
            $result instanceof IssueSearchResult => $this->formatIssueSearch($result),
            $result instanceof ProjectIssuesResult => $this->formatProjectIssues($result),
            $result instanceof MaintainerIssuesResult => $this->formatMaintainerIssues($result),
            $result instanceof ProjectReleasesResult => $this->formatProjectReleases($result),
            $result instanceof ProjectContainsResult => $this->formatProjectContains($result),
            $result instanceof ModuleSearchResult => $this->formatModuleSearch($result),
            $result instanceof ModuleResult => $this->formatModule($result),
            $result instanceof ProjectCloneResult => $this->formatProjectClone($result),
            $result instanceof MergeRequestListResult => $this->formatMergeRequestList($result),
            $result instanceof MergeRequestStatusResult => $this->formatMergeRequestStatus($result),
            $result instanceof MergeRequestResult => $this->formatMergeRequest($result),
            $result instanceof MergeRequestFilesResult => $this->formatMergeRequestFiles($result),
            $result instanceof MergeRequestDiffResult => $this->formatMergeRequestDiff($result),
            $result instanceof GitLabIssueResult => $this->formatGitLabIssue($result),
            $result instanceof GitLabIssuesResult => $this->formatGitLabIssues($result),
            $result instanceof SlashCommandResult => $this->formatSlashCommand($result),
            $result instanceof WorkItemCommentResult => $this->formatWorkItemComment($result),
            $result instanceof WorkItemCreatedResult => $this->formatWorkItemCreated($result),
            $result instanceof IssueTemplateResult => $this->formatIssueTemplate($result),
            $result instanceof WorkItemLinkResult => $this->formatWorkItemLink($result),
            $result instanceof WorkItemClosedResult => $this->formatWorkItemClosed($result),
            $result instanceof IssueCreditsResult => $this->formatIssueCredits($result),
            $result instanceof CommitMessageResult => $this->formatCommitMessage($result),
            $result instanceof SkillListResult => $this->formatSkillList($result),
            default => throw new \InvalidArgumentException(
                sprintf('Unsupported result type: %s', get_class($result))
            ),
        };
    }

    abstract protected function formatIssue(IssueResult $result): string;
    abstract protected function formatIssueFork(IssueForkResult $result): string;
    abstract protected function formatIssueForks(IssueForksResult $result): string;
    abstract protected function formatIssueForkLeft(IssueForkLeftResult $result): string;
    abstract protected function formatIssueSearch(IssueSearchResult $result): string;
    abstract protected function formatProjectIssues(ProjectIssuesResult $result): string;
    abstract protected function formatMaintainerIssues(MaintainerIssuesResult $result): string;
    abstract protected function formatProjectReleases(ProjectReleasesResult $result): string;
    abstract protected function formatProjectContains(ProjectContainsResult $result): string;
    abstract protected function formatModuleSearch(ModuleSearchResult $result): string;
    abstract protected function formatModule(ModuleResult $result): string;
    abstract protected function formatProjectClone(ProjectCloneResult $result): string;
    abstract protected function formatMergeRequestList(MergeRequestListResult $result): string;
    abstract protected function formatMergeRequestStatus(MergeRequestStatusResult $result): string;
    abstract protected function formatMergeRequest(MergeRequestResult $result): string;
    abstract protected function formatMergeRequestFiles(MergeRequestFilesResult $result): string;
    abstract protected function formatMergeRequestDiff(MergeRequestDiffResult $result): string;
    abstract protected function formatGitLabIssue(GitLabIssueResult $result): string;
    abstract protected function formatGitLabIssues(GitLabIssuesResult $result): string;
    abstract protected function formatSlashCommand(SlashCommandResult $result): string;
    abstract protected function formatWorkItemComment(WorkItemCommentResult $result): string;
    abstract protected function formatWorkItemCreated(WorkItemCreatedResult $result): string;
    abstract protected function formatIssueTemplate(IssueTemplateResult $result): string;
    abstract protected function formatWorkItemLink(WorkItemLinkResult $result): string;
    abstract protected function formatWorkItemClosed(WorkItemClosedResult $result): string;
    abstract protected function formatIssueCredits(IssueCreditsResult $result): string;
    abstract protected function formatCommitMessage(CommitMessageResult $result): string;
    abstract protected function formatSkillList(SkillListResult $result): string;
}

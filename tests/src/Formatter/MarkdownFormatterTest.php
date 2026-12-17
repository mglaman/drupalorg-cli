<?php

namespace mglaman\DrupalOrg\Tests\Formatter;

use mglaman\DrupalOrg\Entity\IssueComment;
use mglaman\DrupalOrg\Entity\IssueNode;
use mglaman\DrupalOrg\Entity\Release;
use mglaman\DrupalOrg\Enum\IssueState;
use mglaman\DrupalOrg\Result\Issue\IssueForkItem;
use mglaman\DrupalOrg\Result\Issue\IssueForkLeftResult;
use mglaman\DrupalOrg\Result\Issue\IssueForkResult;
use mglaman\DrupalOrg\Result\Issue\IssueForksResult;
use mglaman\DrupalOrg\Result\Issue\IssueResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemCommentResult;
use mglaman\DrupalOrg\Result\Issue\IssueTemplateResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemCreatedResult;
use mglaman\DrupalOrg\Entity\ContributionRecord;
use mglaman\DrupalOrg\Entity\IssueContributor;
use mglaman\DrupalOrg\Result\Issue\CommitMessageResult;
use mglaman\DrupalOrg\Result\Issue\IssueCreditsResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemClosedResult;
use mglaman\DrupalOrg\Result\Issue\WorkItemLinkResult;
use mglaman\DrupalOrg\Result\Maintainer\MaintainerIssuesResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestItem;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestListResult;
use mglaman\DrupalOrg\Result\MergeRequest\MergeRequestStatusResult;
use mglaman\DrupalOrg\Result\Project\ModuleItem;
use mglaman\DrupalOrg\Result\Project\ModuleReleaseItem;
use mglaman\DrupalOrg\Result\Project\ModuleResult;
use mglaman\DrupalOrg\Result\Project\ModuleSearchResult;
use mglaman\DrupalOrg\Enum\ProjectCloneOutcome;
use mglaman\DrupalOrg\Result\Project\ProjectCloneResult;
use mglaman\DrupalOrg\Result\Project\ProjectContainsResult;
use mglaman\DrupalOrg\Result\Project\ProjectIssuesResult;
use mglaman\DrupalOrg\Result\Project\ProjectReleasesResult;
use mglaman\DrupalOrg\Result\ResultInterface;
use mglaman\DrupalOrg\Result\Skill\SkillItem;
use mglaman\DrupalOrg\Result\Skill\SkillListResult;
use mglaman\DrupalOrgCli\Formatter\MarkdownFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use mglaman\DrupalOrg\GitLab\Entity\GitLabIssue;
use mglaman\DrupalOrg\GitLab\Entity\GitLabNote;
use mglaman\DrupalOrg\Result\GitLab\GitLabIssueResult;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownFormatter::class)]
class MarkdownFormatterTest extends TestCase
{
    private static function makeIssueResult(): IssueResult
    {
        return new IssueResult(
            nid: '3383637',
            title: 'Schedule transition button size',
            created: 1693195104,
            changed: 1727653295,
            fieldIssueStatus: 1,
            fieldIssueCategory: 1,
            fieldIssuePriority: 200,
            fieldIssueVersion: '11.x-dev',
            fieldIssueComponent: 'Claro theme',
            fieldProjectMachineName: 'drupal',
            authorId: '3643629',
            bodyValue: '<p>Issue body <strong>content</strong>.</p>',
        );
    }

    private static function makeIssueNode(): IssueNode
    {
        return new IssueNode(
            nid: '1234567',
            title: 'Fix the thing',
            created: 1693195104,
            changed: 1727653295,
            commentCount: 5,
            fieldIssueVersion: '10.x-dev',
            fieldIssueStatus: 14,
            fieldIssueCategory: 1,
            fieldIssuePriority: 200,
            fieldIssueComponent: 'Base system',
            fieldProjectId: '3060',
            fieldProjectMachineName: 'drupal',
            bodyValue: null,
            authorId: null,
            fieldIssueFiles: [],
            comments: [],
        );
    }

    private static function makeRelease(): Release
    {
        return new Release(
            nid: '9876',
            fieldReleaseVersion: '10.3.8',
            fieldReleaseVersionExtra: null,
            fieldReleaseShortDescription: 'Security fixes',
            created: 1693195104,
            fieldReleaseProject: 'drupal',
            bodyValue: null,
        );
    }

    public function testIssueResult(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(self::makeIssueResult());

        self::assertStringContainsString('# Schedule transition button size', $output);
        self::assertStringContainsString('**Status:** Active', $output);
        self::assertStringContainsString('**Category:** Bug report', $output);
        self::assertStringContainsString('**Priority:** Normal', $output);
        self::assertStringContainsString('**Project:** drupal', $output);
        self::assertStringContainsString('**Version:** 11.x-dev', $output);
        self::assertStringContainsString('**URL:** https://www.drupal.org/node/3383637', $output);
        self::assertStringContainsString('## Summary', $output);
        self::assertStringContainsString('Issue body content.', $output);
        self::assertStringNotContainsString('<p>', $output);
    }

    public function testIssueResultWithComments(): void
    {
        $comment = new IssueComment(
            cid: '15671234',
            bodyValue: '<p>LGTM <strong>with</strong> nits.</p>',
            created: 1700000000,
            authorId: '99999',
            authorName: 'reviewer',
        );
        $result = new IssueResult(
            nid: '3383637',
            title: 'Schedule transition button size',
            created: 1693195104,
            changed: 1727653295,
            fieldIssueStatus: 1,
            fieldIssueCategory: 1,
            fieldIssuePriority: 200,
            fieldIssueVersion: '11.x-dev',
            fieldIssueComponent: 'Claro theme',
            fieldProjectMachineName: 'drupal',
            authorId: '3643629',
            bodyValue: '<p>Issue body.</p>',
            comments: [$comment],
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('## Comments', $output);
        self::assertStringContainsString('### Comment #1 — reviewer', $output);
        self::assertStringContainsString('LGTM', $output);
        self::assertStringNotContainsString('<strong>', $output);
    }

    public function testIssueResultWithoutCommentsHasNoCommentsSection(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(self::makeIssueResult());

        self::assertStringNotContainsString('## Comments', $output);
    }

    public function testProjectIssuesResult(): void
    {
        $result = new ProjectIssuesResult(
            projectTitle: 'Drupal',
            issues: [self::makeIssueNode()],
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# Drupal', $output);
        self::assertStringContainsString('1234567', $output);
        self::assertStringContainsString('RTBC', $output);
        self::assertStringContainsString('[Fix the thing](https://www.drupal.org/node/1234567)', $output);
    }

    public function testMaintainerIssuesResult(): void
    {
        $result = new MaintainerIssuesResult(
            feedTitle: 'Issues for mglaman',
            items: [
                [
                    'project' => 'commerce',
                    'title' => 'Fix checkout flow',
                    'link' => 'https://www.drupal.org/project/commerce/issues/3001234',
                ],
            ],
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# Issues for mglaman', $output);
        self::assertStringContainsString('**commerce**', $output);
        self::assertStringContainsString('[Fix checkout flow](https://www.drupal.org/project/commerce/issues/3001234)', $output);
    }

    public function testProjectReleasesResult(): void
    {
        $result = new ProjectReleasesResult(
            projectTitle: 'Drupal',
            projectName: 'drupal',
            releases: [self::makeRelease()],
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# Drupal', $output);
        self::assertStringContainsString('**10.3.8**', $output);
        self::assertStringContainsString('Security fixes', $output);
    }

    public function testProjectCloneResult(): void
    {
        $output = (new MarkdownFormatter())->format(new ProjectCloneResult('drupal/token', '/site/web/modules/contrib/token', ProjectCloneOutcome::Reinstalled));

        self::assertStringContainsString('# Project Clone: drupal/token', $output);
        self::assertStringContainsString('- **Path:** /site/web/modules/contrib/token', $output);
        self::assertStringContainsString('- **Outcome:** reinstalled', $output);
    }

    public function testProjectContainsResult(): void
    {
        $result = new ProjectContainsResult(
            projectName: 'tool',
            sha: 'd6ef1a7c0ffee',
            title: 'Fix tool discovery cache',
            committedDate: '2025-03-14T09:26:53.000+00:00',
            webUrl: 'https://git.drupalcode.org/project/tool/-/commit/d6ef1a7c0ffee',
            branches: ['1.x'],
            tags: ['1.0.0-beta12', '1.0.0'],
        );

        $output = (new MarkdownFormatter())->format($result);

        self::assertStringStartsWith('# Fix tool discovery cache', $output);
        self::assertStringContainsString('- **Commit:** [d6ef1a7c0ffee](https://git.drupalcode.org/project/tool/-/commit/d6ef1a7c0ffee)', $output);
        self::assertStringContainsString('- **Committed:** 2025-03-14T09:26:53.000+00:00', $output);
        self::assertStringContainsString("## Branches\n\n- 1.x", $output);
        self::assertStringContainsString("## Tags (oldest first)\n\n- 1.0.0-beta12\n- 1.0.0", $output);
    }

    public function testProjectContainsResultWithoutTags(): void
    {
        $result = new ProjectContainsResult(
            projectName: 'tool',
            sha: 'd6ef1a7c0ffee',
            title: 'Fix tool discovery cache',
            committedDate: '2025-03-14T09:26:53.000+00:00',
            webUrl: 'https://git.drupalcode.org/project/tool/-/commit/d6ef1a7c0ffee',
            branches: ['1.x'],
            tags: [],
        );

        $output = (new MarkdownFormatter())->format($result);

        self::assertStringEndsWith("## Tags (oldest first)\n\nNone", $output);
    }

    public function testSkillListResult(): void
    {
        $result = new SkillListResult(skills: [
            new SkillItem(name: 'drupalorg-cli', description: 'Full CLI reference.', path: '/tmp/SKILL.md'),
        ]);

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# Available skills', $output);
        self::assertStringContainsString('| `drupalorg-cli` | Full CLI reference. |', $output);
        self::assertStringContainsString('drupalorg skill:get <name>', $output);
    }

    public function testIssueForkResult(): void
    {
        $result = new IssueForkResult(
            remoteName: 'drupal-3383637',
            sshUrl: 'git@git.drupal.org:issue/drupal-3383637.git',
            httpsUrl: 'https://git.drupalcode.org/issue/drupal-3383637.git',
            gitLabProjectPath: 'issue/drupal-3383637',
            exists: true,
            branches: ['3383637-fix-the-thing', 'main'],
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# Issue Fork: drupal-3383637', $output);
        self::assertStringContainsString('**Remote name:** drupal-3383637', $output);
        self::assertStringContainsString('**SSH URL:** git@git.drupal.org:issue/drupal-3383637.git', $output);
        self::assertStringContainsString('**HTTPS URL:** https://git.drupalcode.org/issue/drupal-3383637.git', $output);
        self::assertStringContainsString('**GitLab path:** issue/drupal-3383637', $output);
        self::assertStringContainsString('**Exists:** yes', $output);
        self::assertStringContainsString('## Branches', $output);
        self::assertStringContainsString('- 3383637-fix-the-thing', $output);
        self::assertStringContainsString('- main', $output);
    }

    public function testMergeRequestListResult(): void
    {
        $mr = new MergeRequestItem(
            iid: 7,
            title: 'Fix the bug',
            sourceBranch: '3383637-fix-the-thing',
            targetBranch: '11.x',
            state: 'opened',
            webUrl: 'https://git.drupalcode.org/issue/drupal-3383637/-/merge_requests/7',
            isMergeable: true,
            author: 'mglaman',
            updatedAt: '2024-01-15T10:00:00Z',
            description: "Closes #3383637\n\nAdds the missing null check.",
            hasConflicts: true,
            blockingDiscussionsResolved: false,
            detailedMergeStatus: 'conflict',
        );

        $result = new MergeRequestListResult(
            projectPath: 'project/drupal',
            mergeRequests: [$mr],
            issueFork: 'issue/drupal-3383637',
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# Merge Requests: project/drupal', $output);
        self::assertStringContainsString('Scoped to issue fork `issue/drupal-3383637`.', $output);
        self::assertStringContainsString('**!7**', $output);
        self::assertStringContainsString('[Fix the bug](https://git.drupalcode.org/issue/drupal-3383637/-/merge_requests/7)', $output);
        self::assertStringContainsString('[opened ✓]', $output);
        self::assertStringContainsString('`3383637-fix-the-thing` → `11.x`', $output);
        self::assertStringContainsString('mglaman', $output);
        self::assertStringContainsString('2024-01-15T10:00:00Z', $output);
        self::assertStringContainsString('Conflicts: yes | Discussions: unresolved | Merge status: conflict', $output);
        self::assertStringContainsString("\n    Closes #3383637\n    \n    Adds the missing null check.", $output);
    }

    public function testMergeRequestStatusResult(): void
    {
        $result = new MergeRequestStatusResult(
            iid: 7,
            pipelineId: 99,
            status: 'passed',
            pipelineUrl: 'https://git.drupalcode.org/issue/drupal-3383637/-/pipelines/99',
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# MR !7 Pipeline Status', $output);
        self::assertStringContainsString('**Status:** passed', $output);
        self::assertStringContainsString('**Pipeline ID:** 99', $output);
        self::assertStringContainsString('**Pipeline URL:** https://git.drupalcode.org/issue/drupal-3383637/-/pipelines/99', $output);
    }

    public function testMergeRequestStatusResultNoPipeline(): void
    {
        $result = new MergeRequestStatusResult(
            iid: 7,
            pipelineId: null,
            status: 'none',
            pipelineUrl: null,
        );

        $formatter = new MarkdownFormatter();
        $output = $formatter->format($result);

        self::assertStringContainsString('# MR !7 Pipeline Status', $output);
        self::assertStringContainsString('**Status:** none', $output);
        self::assertStringNotContainsString('**Pipeline ID:**', $output);
        self::assertStringNotContainsString('**Pipeline URL:**', $output);
    }

    public function testMergeRequestResult(): void
    {
        $output = (new MarkdownFormatter())->format(MergeRequestResultFixture::make());

        self::assertStringContainsString('# MR !219: Issue #3625000: Fix <b>the</b> widget', $output);
        self::assertStringContainsString('- **State:** opened (draft)', $output);
        self::assertStringContainsString('- **Author:** contributor', $output);
        self::assertStringContainsString('- **Branch:** `3625000-fix-widget` → `1.x`', $output);
        self::assertStringContainsString('- **Head SHA:** `abc123`', $output);
        self::assertStringContainsString('- **Merge status:** draft_status | Conflicts: no | Discussions: unresolved', $output);
        self::assertStringContainsString('- **Pipeline:** success https://git.drupalcode.org/project/tool/-/pipelines/99', $output);
        self::assertStringContainsString(
            '- [#3625000](https://git.drupalcode.org/project/tool/-/work_items/3625000) [opened] Fix the widget — state::needsReview, category::bug',
            $output
        );
        self::assertStringNotContainsString('## Comments', $output);
    }

    public function testMergeRequestResultWithoutClosingIssues(): void
    {
        $output = (new MarkdownFormatter())->format(MergeRequestResultFixture::make(closesIssues: []));

        self::assertStringContainsString("## Closes issues\n\nNone. Merging this MR does not close any work item.", $output);
    }

    public function testMergeRequestResultMarksTheLinkedNote(): void
    {
        $output = (new MarkdownFormatter())->format(MergeRequestResultFixture::make(withComments: true, targetNoteId: 3625786));

        self::assertStringContainsString("### Note 100 — maintainer (2026-10-20T08:00:00Z)\n", $output);
        self::assertStringContainsString(
            "### Note 3625786 — reviewer (2026-10-20T09:00:00Z) ← linked note\n\nOn `src/Widget.php:42`\n\nThis needs a <null> check.",
            $output
        );
        self::assertSame(1, substr_count($output, '← linked note'));
    }

    public function testMergeRequestResultWithUncheckedConflicts(): void
    {
        $output = (new MarkdownFormatter())->format(MergeRequestResultFixture::make(hasConflicts: null));

        self::assertStringContainsString('Conflicts: unknown (not checked yet, run again)', $output);
    }

    public function testMergeRequestResultFlagsAMissingLinkedNote(): void
    {
        $output = (new MarkdownFormatter())->format(MergeRequestResultFixture::make(withComments: true, targetNoteId: 999));

        self::assertStringContainsString('> **Linked note 999 not found** on this merge request.', $output);
        self::assertStringNotContainsString('← linked note', $output);
    }

    public function testMergeRequestResultReportsUnavailableComments(): void
    {
        $output = (new MarkdownFormatter())->format(MergeRequestResultFixture::make(targetNoteId: 3625786, commentsError: 'Needs a token.'));

        self::assertStringContainsString('> **Comments unavailable:** Needs a token.', $output);
        self::assertStringNotContainsString('not found', $output);
    }

    public function testUnsupportedResultTypeThrows(): void
    {
        $result = new class implements ResultInterface {
            public function jsonSerialize(): mixed
            {
                return [];
            }
        };

        $formatter = new MarkdownFormatter();
        $this->expectException(\InvalidArgumentException::class);
        $formatter->format($result);
    }

    private static function makeGitLabIssue(): GitLabIssue
    {
        return new GitLabIssue(
            iid: 3586157,
            title: 'Example AI context issue',
            description: 'Body',
            state: 'opened',
            labels: [],
            createdAt: '2025-01-01T00:00:00Z',
            updatedAt: '2025-01-02T00:00:00Z',
            webUrl: 'https://git.drupalcode.org/project/ai_context/-/work_items/3586157',
            author: 'reporter',
            assignees: [],
        );
    }

    private static function makeGitLabIssueResult(): GitLabIssueResult
    {
        return new GitLabIssueResult(self::makeGitLabIssue(), [
            new GitLabNote(id: 2, body: 'Reviewed <b>the</b> approach.', author: 'reviewer', createdAt: '2025-01-01T02:00:00Z', system: false),
        ]);
    }

    public function testGitLabIssueWithComments(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(self::makeGitLabIssueResult());

        self::assertStringContainsString('## Comments', $output);
        self::assertStringContainsString('### Comment #1 — reviewer (2025-01-01T02:00:00Z)', $output);
        self::assertStringContainsString('Reviewed <b>the</b> approach.', $output);
    }

    public function testGitLabIssueWithoutCommentsOmitsCommentsHeading(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new GitLabIssueResult(self::makeGitLabIssue()));

        self::assertStringNotContainsString('## Comments', $output);
    }

    public function testWorkItemCreatedResult(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new WorkItemCreatedResult('project/tool', 'Title', '', ['category::bug'], 3590001));

        self::assertStringContainsString('Created [project/tool#3590001](https://git.drupalcode.org/project/tool/-/work_items/3590001).', $output);
        self::assertStringContainsString('- **Labels:** `category::bug`', $output);
    }

    public function testWorkItemCreatedDryRun(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new WorkItemCreatedResult('project/tool', 'Title', 'Body', []));

        self::assertStringContainsString('**Dry run:** would create an issue in project/tool.', $output);
        self::assertStringContainsString('- **Labels:** (none)', $output);
    }

    public function testWorkItemCreatedDryRunWithDuplicatesAndTemplate(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new WorkItemCreatedResult(
            'project/tool',
            'Title',
            '',
            [],
            confidential: true,
            usesDefaultTemplate: true,
            possibleDuplicates: [GitLabIssue::fromStdClass((object) ['iid' => 7, 'title' => 'Title', 'web_url' => 'https://example.com/7'])],
        ));

        self::assertStringContainsString('- **Confidential:** yes', $output);
        self::assertStringContainsString('- [#7](https://example.com/7) Title', $output);
        self::assertStringContainsString('> No description given', $output);
    }

    public function testIssueTemplateResult(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new IssueTemplateResult('project/tool', 'Default', "Use ```code```\n", ['Default']));

        self::assertSame("**Default** issue template for project/tool:\n\n~~~~markdown\nUse ```code```\n~~~~", $output);
    }

    public function testWorkItemCommentResult(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new WorkItemCommentResult('project/tool', 3583107, 3625786));

        self::assertSame(
            'Posted [note #3625786](https://git.drupalcode.org/project/tool/-/work_items/3583107#note_3625786) on project/tool#3583107.',
            $output,
        );
    }

    public function testIssueCreditsResult(): void
    {
        $output = (new MarkdownFormatter())->format(new IssueCreditsResult('project/tool', 3583122, new ContributionRecord(11507727, true, [new IssueContributor('kristen pol', true), new IssueContributor('vidit.anjaria', false)])));

        self::assertStringContainsString('**Draft:** credit is not saved yet.', $output);
        self::assertStringContainsString("- [x] kristen pol\n- [ ] vidit.anjaria", $output);
        self::assertStringContainsString('[Contribution record](https://new.drupal.org/node/11507727)', $output);
    }

    public function testCommitMessageResult(): void
    {
        $output = (new MarkdownFormatter())->format(new CommitMessageResult('fix', 3583122, 'Tags & <labels>', ['kristen pol'], true, 'https://new.drupal.org/node/11507727'));

        self::assertStringStartsWith("```\nfix: #3583122 Tags & <labels>\n\nBy: kristen pol\n```", $output);
        self::assertStringContainsString('**Draft:** credit is not saved yet, so it can still change.', $output);
    }

    public function testWorkItemClosedResult(): void
    {
        self::assertSame(
            'Closed [project/tool#3583118](https://git.drupalcode.org/project/tool/-/work_items/3583118).',
            (new MarkdownFormatter())->format(new WorkItemClosedResult('project/tool', 3583118, false))
        );
    }

    public function testWorkItemLinkResult(): void
    {
        $formatter = new MarkdownFormatter();
        $output = $formatter->format(new WorkItemLinkResult('project/tool', 3583118, 'relates_to', 'project/tool', 3582968));

        self::assertSame(
            'Linked [project/tool#3583118](https://git.drupalcode.org/project/tool/-/work_items/3583118) `relates_to` [project/tool#3582968](https://git.drupalcode.org/project/tool/-/work_items/3582968).',
            $output,
        );
    }

    public function testWorkItemLinkResultAlreadyLinked(): void
    {
        $output = (new MarkdownFormatter())->format(new WorkItemLinkResult('project/tool', 3583118, 'relates_to', 'project/tool', 3582968, alreadyLinked: true));

        self::assertStringStartsWith('Already linked [project/tool#3583118]', $output);
    }

    public function testIssueForksResult(): void
    {
        $output = (new MarkdownFormatter())->format(new IssueForksResult([
            new IssueForkItem(
                gitLabProjectId: 257877,
                gitLabProjectPath: 'issue/canvas_tools-30',
                projectMachineName: 'canvas_tools',
                issueId: 30,
                lastActivityAt: '2026-11-25T21:45:24Z',
                state: IssueState::Closed,
                statusLabel: 'closed (state::needsReview)',
                issueUrl: 'https://git.drupalcode.org/project/canvas_tools/-/work_items/30',
            ),
        ]));

        self::assertStringContainsString('| Fork | Issue | Status | Last activity |', $output);
        self::assertStringContainsString(
            '| issue/canvas_tools-30 | [canvas_tools#30](https://git.drupalcode.org/project/canvas_tools/-/work_items/30) | closed (state::needsReview) | 2026-11-25T21:45:24Z |',
            $output
        );
    }

    public function testEmptyIssueForksResult(): void
    {
        self::assertStringContainsString('No issue forks found.', (new MarkdownFormatter())->format(new IssueForksResult([])));
    }

    public function testIssueForkLeftResult(): void
    {
        self::assertSame(
            'Left [issue/drupal-3383637](https://git.drupalcode.org/issue/drupal-3383637).',
            (new MarkdownFormatter())->format(new IssueForkLeftResult('issue/drupal-3383637'))
        );
    }

    private static function makeModuleItem(): ModuleItem
    {
        return new ModuleItem(
            nid: 17345,
            machineName: 'pathauto',
            title: 'Pathauto & <friends>',
            composerPackage: 'drupal/pathauto',
            activeInstalls: 381494,
            activeInstallsByBranch: ['8.x-1.x' => 381494],
            securityCoverage: 'covered',
            coreMinimum: 8,
            coreMaximum: 12,
            hasReleases: true,
            maintenanceStatus: 'Actively maintained',
            developmentStatus: 'Under active development',
            categories: ['Automation'],
            description: 'Generates URL aliases.',
            url: 'https://www.drupal.org/project/pathauto',
        );
    }

    private static function makeModuleResult(): ModuleResult
    {
        $release = new ModuleReleaseItem(
            version: '8.x-1.16',
            date: 1794138711,
            coreCompatibility: '^10.2 || ^11',
            securityCovered: true,
            releaseTypes: ['Bug fixes'],
            url: 'https://www.drupal.org/project/pathauto/releases/8.x-1.16',
        );
        return new ModuleResult(
            module: self::makeModuleItem(),
            creator: 'dave reid',
            supportedBranches: ['8.x-1.'],
            supportedReleases: [$release],
        );
    }

    public function testModuleSearchResult(): void
    {
        $result = new ModuleSearchResult(
            query: 'url alias',
            total: 287,
            minCore: 0,
            sort: 'usage',
            includeUnreleased: true,
            modules: [self::makeModuleItem()],
        );

        $output = (new MarkdownFormatter())->format($result);

        self::assertStringStartsWith("# Modules matching \"url alias\"\n\nShowing 1 of 287 matches (any core, sorted by usage).", $output);
        self::assertStringContainsString("## Pathauto & <friends> (`pathauto`)\n\nGenerates URL aliases.", $output);
        self::assertStringContainsString('- **Composer package:** `drupal/pathauto`', $output);
        self::assertStringContainsString('- **Active installs:** 381,494', $output);
        self::assertStringContainsString('- **Drupal core:** 8-12', $output);
        self::assertStringContainsString('- **Categories:** Automation', $output);
        self::assertStringEndsWith('- **Project page:** https://www.drupal.org/project/pathauto', $output);
    }

    public function testModuleSearchResultLeavesOutTotalThatCountsUnreleasedModules(): void
    {
        $result = new ModuleSearchResult(
            query: 'url alias',
            total: 287,
            minCore: 10,
            sort: 'relevance',
            includeUnreleased: false,
            modules: [self::makeModuleItem()],
        );

        $output = (new MarkdownFormatter())->format($result);

        self::assertStringStartsWith("# Modules matching \"url alias\"\n\nShowing 1 matches (Drupal 10+, with releases, sorted by relevance).", $output);
        self::assertStringNotContainsString('287', $output);
    }

    public function testModuleResult(): void
    {
        $output = (new MarkdownFormatter())->format(self::makeModuleResult());

        self::assertStringStartsWith('# Pathauto & <friends> (`pathauto`)', $output);
        self::assertStringContainsString('- **Install:** `composer require drupal/pathauto`', $output);
        self::assertStringContainsString('- **Supported branches:** 8.x-1.', $output);
        self::assertStringContainsString('- **Installs by branch:** 8.x-1.x: 381,494', $output);
        self::assertStringContainsString(
            '| [8.x-1.16](https://www.drupal.org/project/pathauto/releases/8.x-1.16) | ' . date('Y-m-d', 1794138711) . ' | ^10.2 \|\| ^11 | covered | Bug fixes |',
            $output
        );
        self::assertStringNotContainsString('## Recent releases', $output);
    }

    public function testModuleResultWithoutReleases(): void
    {
        $module = self::makeModuleItem();
        $result = new ModuleResult(
            module: new ModuleItem(
                nid: $module->nid,
                machineName: $module->machineName,
                title: $module->title,
                composerPackage: $module->composerPackage,
                activeInstalls: null,
                activeInstallsByBranch: [],
                securityCoverage: null,
                coreMinimum: null,
                coreMaximum: null,
                hasReleases: false,
                maintenanceStatus: null,
                developmentStatus: null,
                categories: [],
                description: '',
                url: $module->url,
            ),
            creator: null,
            supportedBranches: [],
            supportedReleases: [],
        );

        $output = (new MarkdownFormatter())->format($result);

        self::assertStringContainsString('- **Install:** no releases to install', $output);
        self::assertStringContainsString('- **Drupal core:** unknown', $output);
        self::assertStringEndsWith("## Supported releases\n\nNone", $output);
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\Issue;

use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\Issue\ListIssueForksAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Entity\Project;
use mglaman\DrupalOrg\Enum\IssueState;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\Entity\GitLabIssue;
use mglaman\DrupalOrg\Result\Issue\IssueForkItem;
use mglaman\DrupalOrg\Result\Issue\IssueForksResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(ListIssueForksAction::class)]
#[CoversClass(IssueForksResult::class)]
#[CoversClass(IssueForkItem::class)]
#[CoversClass(IssueState::class)]
class ListIssueForksActionTest extends TestCase
{
    private static function memberProject(int $id, string $path, string $lastActivityAt): \stdClass
    {
        $project = new \stdClass();
        $project->id = $id;
        $project->path_with_namespace = $path;
        $project->last_activity_at = $lastActivityAt;
        return $project;
    }

    private static function workItem(int $iid, string $state, array $labels = []): GitLabIssue
    {
        return new GitLabIssue($iid, 'Title', '', $state, $labels, '', '', '', 'author', []);
    }

    /**
     * Drupal.org answers each node URL with the given status and project.
     *
     * @param array<int, array{int, string}> $nodes
     *   Status and project machine name, keyed by nid.
     */
    private function drupalOrgClient(array $nodes, bool $hasIssueQueue = true): Client
    {
        $handler = static function (RequestInterface $request) use ($nodes): PromiseInterface {
            preg_match('#/node/(\d+)\.json$#', $request->getUri()->getPath(), $matches);
            [$status, $machineName] = $nodes[(int) $matches[1]];
            $body = json_encode([
                'nid' => $matches[1],
                'type' => 'project_issue',
                'field_issue_status' => (string) $status,
                'field_project' => ['id' => '1', 'machine_name' => $machineName],
            ], JSON_THROW_ON_ERROR);
            return Create::promiseFor(new Response(200, [], $body));
        };

        $client = $this->createMock(Client::class);
        $client->method('getGuzzleClient')->willReturn(new \GuzzleHttp\Client(['handler' => HandlerStack::create($handler)]));
        $client->method('getProject')->willReturnCallback(
            static fn(string $machineName) => new Project('1', $machineName, $machineName, $hasIssueQueue)
        );
        return $client;
    }

    /**
     * @param \stdClass[] $memberProjects
     */
    private function gitLabClient(array $memberProjects): GitLabClient
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('hasToken')->willReturn(true);
        $gitLabClient->method('getMemberProjects')->willReturn($memberProjects);
        return $gitLabClient;
    }

    public function testDrupalOrgIssueStatusesSortedByLastActivity(): void
    {
        $client = $this->drupalOrgClient([
            3383637 => [7, 'drupal'],
            3400000 => [8, 'drupal'],
        ]);
        $gitLabClient = $this->gitLabClient([
            self::memberProject(2, 'issue/drupal-3400000', '2026-11-01T00:00:00Z'),
            self::memberProject(1, 'issue/drupal-3383637', '2024-01-01T00:00:00Z'),
            self::memberProject(3, 'project/drupal', '2026-12-01T00:00:00Z'),
        ]);

        $result = (new ListIssueForksAction($client, $gitLabClient))();

        self::assertCount(2, $result->forks);
        [$closed, $open] = $result->forks;
        self::assertSame('issue/drupal-3383637', $closed->gitLabProjectPath);
        self::assertSame(IssueState::Closed, $closed->state);
        self::assertSame('Closed (fixed)', $closed->statusLabel);
        self::assertSame('https://www.drupal.org/node/3383637', $closed->issueUrl);
        self::assertSame(IssueState::Open, $open->state);
        self::assertSame('Needs Review', $open->statusLabel);
    }

    public function testNodeFromAnotherProjectIsUnknown(): void
    {
        $client = $this->drupalOrgClient([3383637 => [7, 'drupal']]);
        $gitLabClient = $this->gitLabClient([
            self::memberProject(1, 'issue/token-3383637', '2024-01-01T00:00:00Z'),
        ]);

        $result = (new ListIssueForksAction($client, $gitLabClient))();

        self::assertSame(IssueState::Unknown, $result->forks[0]->state);
    }

    public function testWorkItemStatuses(): void
    {
        $client = $this->drupalOrgClient([], false);
        $gitLabClient = $this->gitLabClient([
            self::memberProject(1, 'issue/canvas_tools-30', '2026-01-01T00:00:00Z'),
            self::memberProject(2, 'issue/canvas_tools-31', '2026-01-02T00:00:00Z'),
            self::memberProject(3, 'issue/canvas_tools-32', '2026-01-03T00:00:00Z'),
        ]);
        $gitLabClient->expects(self::never())->method('getIssuesByIid');
        $gitLabClient->expects(self::once())
            ->method('getIssuesByProject')
            ->with(['project/canvas_tools' => [30, 31, 32]])
            ->willReturn(['project/canvas_tools' => [
                30 => self::workItem(30, 'closed', ['category::task', 'state::fixed']),
                31 => self::workItem(31, 'closed', ['state::needsReview']),
                32 => self::workItem(32, 'opened'),
            ]]);

        $result = (new ListIssueForksAction($client, $gitLabClient))();

        self::assertSame(
            [IssueState::Fixed, IssueState::Closed, IssueState::Open],
            array_map(static fn(IssueForkItem $fork) => $fork->state, $result->forks)
        );
        self::assertSame('closed (state::needsReview)', $result->forks[1]->statusLabel);
        self::assertSame('https://git.drupalcode.org/project/canvas_tools/-/work_items/30', $result->forks[0]->issueUrl);
    }

    public function testFiltersByState(): void
    {
        $client = $this->drupalOrgClient([
            3383637 => [2, 'drupal'],
            3400000 => [8, 'drupal'],
            3500000 => [17, 'drupal'],
        ]);
        $gitLabClient = $this->gitLabClient([
            self::memberProject(1, 'issue/drupal-3383637', '2024-01-01T00:00:00Z'),
            self::memberProject(2, 'issue/drupal-3400000', '2024-01-02T00:00:00Z'),
            self::memberProject(3, 'issue/drupal-3500000', '2024-01-03T00:00:00Z'),
        ]);

        $result = (new ListIssueForksAction($client, $gitLabClient))([IssueState::Fixed, IssueState::Closed]);

        self::assertSame(
            ['issue/drupal-3383637', 'issue/drupal-3500000'],
            array_map(static fn(IssueForkItem $fork) => $fork->gitLabProjectPath, $result->forks)
        );
    }

    public function testRequiresAGitLabToken(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('hasToken')->willReturn(false);
        $gitLabClient->expects(self::never())->method('getMemberProjects');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('needs a GitLab token');
        (new ListIssueForksAction($this->createMock(Client::class), $gitLabClient))();
    }
}

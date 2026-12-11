<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\GitLab;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\GitLab\Client;
use mglaman\DrupalOrg\GitLab\Entity\GitLabIssue;
use mglaman\DrupalOrg\GitLab\IssueLinkType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(Client::class)]
class ClientTest extends TestCase
{
    private const TOKEN_ENV = 'DRUPALORG_GITLAB_TOKEN';

    private string|false $originalToken;

    private string|false $originalPath;

    /**
     * Every request the client sent, recorded by Guzzle's history middleware.
     *
     * @var array<int, array{request: RequestInterface}>
     */
    private array $history = [];

    private MockHandler $responses;

    protected function setUp(): void
    {
        $this->originalToken = getenv(self::TOKEN_ENV);
        $this->originalPath = getenv('PATH');
        putenv(self::TOKEN_ENV . '=test-token');
    }

    protected function tearDown(): void
    {
        self::restoreEnv(self::TOKEN_ENV, $this->originalToken);
        self::restoreEnv('PATH', $this->originalPath);
    }

    private static function restoreEnv(string $name, string|false $value): void
    {
        putenv($value === false ? $name : $name . '=' . $value);
    }

    private function client(Response|\Throwable ...$responses): Client
    {
        $this->responses = new MockHandler($responses);
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->history));
        return new Client($stack);
    }

    private static function json(mixed $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function sentRequest(int $index = 0): RequestInterface
    {
        self::assertArrayHasKey($index, $this->history, sprintf('Expected request %d to have been sent.', $index));
        return $this->history[$index]['request'];
    }

    /**
     * @return array<string, string>
     */
    private static function query(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);
        /** @var array<string, string> $query */
        return $query;
    }

    public function testSendsBearerTokenFromEnvironment(): void
    {
        $this->client(self::json(['id' => 1]))->getProject('project/drupal');

        $request = $this->sentRequest();
        self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));
        self::assertSame('DrupalOrgCli/0.0.1', $request->getHeaderLine('User-Agent'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function testSendsNoAuthorizationWhenNoTokenIsAvailable(): void
    {
        putenv(self::TOKEN_ENV);
        $emptyBinDir = sys_get_temp_dir() . '/drupalorg-cli-empty-bin';
        if (!is_dir($emptyBinDir)) {
            mkdir($emptyBinDir);
        }
        putenv('PATH=' . $emptyBinDir);

        $this->client(self::json(['id' => 1]))->getProject('project/drupal');

        self::assertFalse($this->sentRequest()->hasHeader('Authorization'));
    }

    public function testGetProjectUrlEncodesThePath(): void
    {
        $this->client(self::json(['id' => 1]))->getProject('project/drupal');

        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Fdrupal',
            (string) $this->sentRequest()->getUri()
        );
    }

    public function testGetIssueUrlEncodesThePath(): void
    {
        $this->client(self::json(['iid' => 3617735]))->getIssue('project/restrict_route_by_ip', 3617735);

        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Frestrict_route_by_ip/issues/3617735',
            (string) $this->sentRequest()->getUri()
        );
    }

    public function testPostIssueNoteSendsJsonBody(): void
    {
        $this->client(self::json(['id' => 7], 201))->postIssueNote('project/drupal', 12, '/do:fork');

        $request = $this->sentRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Fdrupal/issues/12/notes',
            (string) $request->getUri()
        );
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"body":"\/do:fork"}', (string) $request->getBody());
    }

    public function testCloseIssueSendsCloseStateEvent(): void
    {
        $this->client(self::json(['iid' => 3583118, 'state' => 'closed']))->closeIssue('project/tool', 3583118);

        $request = $this->sentRequest();
        self::assertSame('PUT', $request->getMethod());
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Ftool/issues/3583118',
            (string) $request->getUri()
        );
        self::assertSame('{"state_event":"close"}', (string) $request->getBody());
    }

    public function testCreateIssueSendsTitleDescriptionAndCommaSeparatedLabels(): void
    {
        $issue = $this->client(self::json(['iid' => 3590001], 201))
            ->createIssue('project/tool', 'Add a "dry run" flag', "## Problem\n\n`code`", ['category::feature', 'state::needsWork']);

        self::assertSame(3590001, $issue->iid);
        $request = $this->sentRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Ftool/issues',
            (string) $request->getUri()
        );
        self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(
            [
                'title' => 'Add a "dry run" flag',
                'description' => "## Problem\n\n`code`",
                'labels' => 'category::feature,state::needsWork',
            ],
            json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testCreateIssueOmitsEmptyDescriptionAndLabels(): void
    {
        $this->client(self::json(['iid' => 1], 201))->createIssue('project/tool', 'Title', '');

        self::assertSame('{"title":"Title"}', (string) $this->sentRequest()->getBody());
    }

    public function testCreateIssueSendsConfidential(): void
    {
        $this->client(self::json(['iid' => 1], 201))->createIssue('project/tool', 'Title', '', [], true);

        self::assertSame('{"title":"Title","confidential":true}', (string) $this->sentRequest()->getBody());
    }

    public function testGetIssueTemplateNames(): void
    {
        $names = $this->client(self::json([['key' => 'Default', 'name' => 'Default'], ['key' => 'Bug', 'name' => 'Bug']]))
            ->getIssueTemplateNames('project/tool');

        self::assertSame(['Default', 'Bug'], $names);
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Ftool/templates/issues?per_page=100',
            (string) $this->sentRequest()->getUri()
        );
    }

    public function testGetIssueTemplateEncodesName(): void
    {
        $content = $this->client(self::json(['name' => 'Bug report', 'content' => "## Steps\n"]))
            ->getIssueTemplate('project/tool', 'Bug report');

        self::assertSame("## Steps\n", $content);
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Ftool/templates/issues/Bug%20report',
            (string) $this->sentRequest()->getUri()
        );
    }

    public function testGetLabelNamesFollowsPaginationAndIncludesGroupLabels(): void
    {
        $page = static fn(int $count, int $first) => array_map(static fn(int $i) => ['name' => "label$i"], range($first, $first + $count - 1));
        $names = $this->client(self::json($page(100, 0)), self::json($page(2, 100)))->getLabelNames('project/tool');

        self::assertCount(102, $names);
        self::assertSame('label101', $names[101]);
        self::assertCount(2, $this->history);
        $query = self::query($this->sentRequest(1));
        self::assertSame('2', $query['page']);
        self::assertSame('true', $query['include_ancestor_groups']);
    }

    public function testGetIssueNotesStopsAfterAShortPage(): void
    {
        $notes = $this->client(self::json(self::notes(5)))->getIssueNotes('project/drupal', 12);

        self::assertCount(5, $notes);
        self::assertCount(1, $this->history);
        $query = self::query($this->sentRequest());
        self::assertSame('100', $query['per_page']);
        self::assertSame('1', $query['page']);
        self::assertSame('asc', $query['sort']);
        self::assertSame('created_at', $query['order_by']);
    }

    public function testGetIssueNotesFollowsPaginationWhileAPageIsFull(): void
    {
        $notes = $this->client(
            self::json(self::notes(100)),
            self::json(self::notes(3, 100)),
        )->getIssueNotes('project/drupal', 12);

        self::assertCount(103, $notes);
        self::assertCount(2, $this->history);
        self::assertSame('1', self::query($this->sentRequest(0))['page']);
        self::assertSame('2', self::query($this->sentRequest(1))['page']);
    }

    /**
     * @return array<int, array{id: int}>
     */
    private static function notes(int $count, int $firstId = 0): array
    {
        return array_map(static fn(int $id) => ['id' => $id], range($firstId, $firstId + $count - 1));
    }

    public function testGetMergeRequestNotesFollowsPagination(): void
    {
        $notes = $this->client(
            self::json(self::notes(100)),
            self::json(self::notes(1, 100)),
        )->getMergeRequestNotes(59858, 219);

        self::assertCount(101, $notes);
        self::assertCount(2, $this->history);
        $request = $this->sentRequest(1);
        self::assertSame('/api/v4/projects/59858/merge_requests/219/notes', $request->getUri()->getPath());
        $query = self::query($request);
        self::assertSame('100', $query['per_page']);
        self::assertSame('2', $query['page']);
        self::assertSame('asc', $query['sort']);
        self::assertSame('created_at', $query['order_by']);
    }

    public function testGetMergeRequestClosesIssues(): void
    {
        $issues = $this->client(self::json([['iid' => 3625000, 'state' => 'opened']]))
            ->getMergeRequestClosesIssues(59858, 219);

        self::assertCount(1, $issues);
        self::assertSame(3625000, $issues[0]->iid);
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/59858/merge_requests/219/closes_issues?per_page=100',
            (string) $this->sentRequest()->getUri()
        );
    }

    public function testGetCommitUrlEncodesThePath(): void
    {
        $commit = $this->client(self::json(['id' => 'd6ef1a7c']))->getCommit('project/tool', 'd6ef1a7');

        self::assertSame('d6ef1a7c', $commit->id);
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Ftool/repository/commits/d6ef1a7',
            (string) $this->sentRequest()->getUri()
        );
    }

    public function testGetCommitRefsRequestsBranchesAndTags(): void
    {
        $refs = $this->client(self::json(self::refs(2)))->getCommitRefs('project/tool', 'd6ef1a7c');

        self::assertCount(2, $refs);
        self::assertCount(1, $this->history);
        $request = $this->sentRequest();
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Ftool/repository/commits/d6ef1a7c/refs',
            (string) $request->getUri()->withQuery('')
        );
        $query = self::query($request);
        self::assertSame('all', $query['type']);
        self::assertSame('100', $query['per_page']);
        self::assertSame('1', $query['page']);
    }

    public function testGetCommitRefsFollowsPaginationWhileAPageIsFull(): void
    {
        $refs = $this->client(
            self::json(self::refs(100)),
            self::json(self::refs(3)),
        )->getCommitRefs('project/tool', 'd6ef1a7c');

        self::assertCount(103, $refs);
        self::assertCount(2, $this->history);
        self::assertSame('1', self::query($this->sentRequest(0))['page']);
        self::assertSame('2', self::query($this->sentRequest(1))['page']);
    }

    /**
     * @return array<int, array{type: string, name: string}>
     */
    private static function refs(int $count): array
    {
        return array_map(static fn(int $index) => ['type' => 'tag', 'name' => "1.0.$index"], range(0, $count - 1));
    }

    public function testGetIssuesByIidMapsFailuresToNull(): void
    {
        $issues = $this->client(
            self::json(['iid' => 1, 'title' => 'First']),
            new Response(404),
            new Response(200, ['Content-Type' => 'application/json'], 'not json'),
        )->getIssuesByIid('project/drupal', [1, 2, 3]);

        self::assertSame([1, 2, 3], array_keys($issues));
        self::assertInstanceOf(GitLabIssue::class, $issues[1]);
        self::assertSame('First', $issues[1]->title);
        self::assertNull($issues[2]);
        self::assertNull($issues[3]);
        self::assertCount(3, $this->history);
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Fdrupal/issues/2',
            (string) $this->sentRequest(1)->getUri()
        );
    }

    public function testGetIssuesByIidRetriesWithoutTokenAfterUnauthorized(): void
    {
        $issues = $this->client(
            new Response(401),
            self::json(['iid' => 1, 'title' => 'Public work item']),
        )->getIssuesByIid('project/drupal', [1]);

        self::assertInstanceOf(GitLabIssue::class, $issues[1]);
        self::assertSame('Public work item', $issues[1]->title);
        self::assertCount(2, $this->history);
        self::assertSame('Bearer test-token', $this->sentRequest(0)->getHeaderLine('Authorization'));
        $retry = $this->sentRequest(1);
        self::assertFalse($retry->hasHeader('Authorization'));
        self::assertSame('DrupalOrgCli/0.0.1', $retry->getHeaderLine('User-Agent'));
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Fdrupal/issues/1',
            (string) $retry->getUri()
        );
    }

    public function testGetIssuesByIidReturnsNullWhenAnonymousRetryFails(): void
    {
        $issues = $this->client(new Response(401), new Response(404))
            ->getIssuesByIid('project/drupal', [1]);

        self::assertNull($issues[1]);
        self::assertCount(2, $this->history);
    }

    public function testGetIssuesByIidReturnsNullWhenRequestFailsWithoutResponse(): void
    {
        $issues = $this->client(
            new RequestException('Request failed', new Request('GET', 'projects/project%2Fdrupal/issues/1')),
        )->getIssuesByIid('project/drupal', [1]);

        self::assertNull($issues[1]);
        self::assertCount(1, $this->history);
    }

    public function testGetIssuesByIidSendsNothingForNoIids(): void
    {
        self::assertSame([], $this->client()->getIssuesByIid('project/drupal', []));
        self::assertCount(0, $this->history);
    }

    public function testRetriesAfterServiceUnavailable(): void
    {
        $project = $this->client(
            new Response(503, ['Retry-After' => '0']),
            self::json(['id' => 1]),
        )->getProject('project/drupal');

        self::assertSame(1, $project->id);
        self::assertSame(0, $this->responses->count(), 'Both the 503 and the 200 should have been consumed.');
    }

    public function testPostIssueLinkUsesNumericProjectIds(): void
    {
        $this->client(self::json(['link_type' => 'blocks'], 201))
            ->postIssueLink(200, 3618722, 100, 3585914, IssueLinkType::Blocks);

        $request = $this->sentRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/200/issues/3618722/links',
            (string) $request->getUri()
        );
        self::assertSame(
            '{"target_project_id":100,"target_issue_iid":3585914,"link_type":"blocks"}',
            (string) $request->getBody()
        );
    }

    public function testGetMemberProjectsFollowsPagination(): void
    {
        $firstPage = array_map(static fn(int $id) => ['id' => $id], range(1, 100));
        $projects = $this->client(self::json($firstPage), self::json([['id' => 101]]))->getMemberProjects();

        self::assertCount(101, $projects);
        self::assertSame(
            ['membership' => 'true', 'simple' => 'true', 'per_page' => '100', 'page' => '1'],
            self::query($this->sentRequest(0))
        );
        self::assertSame('2', self::query($this->sentRequest(1))['page']);
    }

    public function testGetCurrentUserIdIsFetchedOnce(): void
    {
        $client = $this->client(self::json(['id' => 27012]));

        self::assertSame(27012, $client->getCurrentUserId());
        self::assertSame(27012, $client->getCurrentUserId());
        self::assertCount(1, $this->history);
        self::assertSame('https://git.drupalcode.org/api/v4/user', (string) $this->sentRequest()->getUri());
    }

    public function testDeleteProjectMemberAcceptsAnEmptyResponse(): void
    {
        $this->client(new Response(204))->deleteProjectMember('issue/drupal-3383637', 27012);

        $request = $this->sentRequest();
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/issue%2Fdrupal-3383637/members/27012',
            (string) $request->getUri()
        );
    }

    public function testGetIssuesByProjectKeysResultsByProjectAndIid(): void
    {
        $issues = $this->client(
            self::json(['iid' => 30, 'state' => 'closed']),
            self::json(['iid' => 4, 'state' => 'opened']),
            new Response(404),
        )->getIssuesByProject([
            'project/canvas_tools' => [30],
            'project/simple_oauth_consumer_plugin' => [4, 5],
        ]);

        self::assertSame('closed', $issues['project/canvas_tools'][30]?->state);
        self::assertSame('opened', $issues['project/simple_oauth_consumer_plugin'][4]?->state);
        self::assertNull($issues['project/simple_oauth_consumer_plugin'][5]);
        self::assertSame(
            'https://git.drupalcode.org/api/v4/projects/project%2Fsimple_oauth_consumer_plugin/issues/4',
            (string) $this->sentRequest(1)->getUri()
        );
    }
}

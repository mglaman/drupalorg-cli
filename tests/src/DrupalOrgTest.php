<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\DrupalOrg;
use mglaman\DrupalOrg\Entity\IssueNode;
use mglaman\DrupalOrg\Tests\Entity\ContributionRecordFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(DrupalOrg::class)]
class DrupalOrgTest extends TestCase
{
    /**
     * Every request sent, recorded by Guzzle's history middleware.
     *
     * The client pushes its retry middleware after this one, so retries
     * happen inside it: a retried request is recorded once.
     *
     * @var array<int, array{request: RequestInterface}>
     */
    private array $history = [];

    private MockHandler $responses;

    /**
     * Responses are handed out in the order requests are sent. A batch sends
     * every request before any response is handled, so a retry comes last.
     */
    private function drupalOrg(Response ...$responses): DrupalOrg
    {
        $this->responses = new MockHandler($responses);
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->history));
        return new DrupalOrg((new Client(false, $stack))->getGuzzleClient());
    }

    private static function json(mixed $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private static function malformedJson(): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], '{"data": [');
    }

    /**
     * A contribution record that credits everyone it lists.
     *
     * @param string[] $usernames
     */
    private static function contributionRecord(array $usernames): Response
    {
        $references = [];
        $included = [];
        foreach ($usernames as $index => $username) {
            $references[] = ['type' => 'paragraph--contributor', 'id' => "p{$index}"];
            $included[] = [
                'type' => 'paragraph--contributor',
                'id' => "p{$index}",
                'attributes' => ['field_credit_this_contributor' => true],
                'relationships' => ['field_contributor_user' => ['data' => ['type' => 'user--user', 'id' => "u{$index}"]]],
            ];
            $included[] = ['type' => 'user--user', 'id' => "u{$index}", 'attributes' => ['name' => $username]];
        }
        return self::json([
            'data' => [[
                'type' => 'node--contribution_record',
                'id' => 'f1b5f0b2',
                'attributes' => ['drupal_internal__nid' => 1, 'field_draft' => false],
                'relationships' => ['field_contributors' => ['data' => $references]],
            ]],
            'included' => $included,
        ]);
    }

    private static function issueNode(string $nid): Response
    {
        $node = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/issue_node.json'), true, 512, JSON_THROW_ON_ERROR);
        $node['nid'] = $nid;
        return self::json($node);
    }

    private function sentRequest(int $index): RequestInterface
    {
        self::assertArrayHasKey($index, $this->history, sprintf('Expected request %d to have been sent.', $index));
        return $this->history[$index]['request'];
    }

    /**
     * @return array<string, mixed>
     */
    private function sentQuery(int $index): array
    {
        parse_str($this->sentRequest($index)->getUri()->getQuery(), $query);
        return $query;
    }

    public function testContributionRecordIsRequestedBySourceLink(): void
    {
        $drupalOrg = $this->drupalOrg(new Response(200, ['Content-Type' => 'application/vnd.api+json'], ContributionRecordFixture::json()));

        $record = $drupalOrg->getContributionRecord('https://git.drupalcode.org/project/tool/-/work_items/3583122');

        self::assertSame(['f0ns', 'kristen pol'], $record?->creditedNames());
        self::assertSame('www.drupal.org', $this->sentRequest(0)->getUri()->getHost());
        self::assertSame('/jsonapi/node/contribution_record', $this->sentRequest(0)->getUri()->getPath());
        $query = $this->sentQuery(0);
        self::assertSame(
            ['field_source_link.uri' => 'https://git.drupalcode.org/project/tool/-/work_items/3583122'],
            $query['filter'] ?? null,
        );
        self::assertSame('field_contributors.field_contributor_user', $query['include'] ?? null);
        self::assertSame('name', $query['fields']['user--user'] ?? null);
    }

    public function testContributionRecordIsNullWhenDrupalOrgHasNone(): void
    {
        $drupalOrg = $this->drupalOrg(self::json(['data' => []]));

        self::assertNull($drupalOrg->getContributionRecord('https://git.drupalcode.org/project/tool/-/work_items/1'));
    }

    public function testContributorsSendOneJsonApiRequestPerSourceLink(): void
    {
        $sourceLinks = [
            '3383637' => 'https://www.drupal.org/node/3383637',
            '30' => 'https://git.drupalcode.org/project/canvas_tools/-/work_items/30',
        ];

        $this->drupalOrg(self::contributionRecord([]), self::contributionRecord([]))
            ->getContributorsFromJsonApi($sourceLinks);

        self::assertCount(2, $this->history);
        foreach (array_values($sourceLinks) as $index => $sourceLink) {
            $request = $this->sentRequest($index);
            self::assertSame('www.drupal.org', $request->getUri()->getHost());
            self::assertSame('/jsonapi/node/contribution_record', $request->getUri()->getPath());
            self::assertStringContainsString(urlencode($sourceLink), $request->getUri()->getQuery());
            $query = $this->sentQuery($index);
            self::assertSame($sourceLink, $query['filter']['field_source_link.uri']);
            self::assertSame(['field_source_link.uri' => $sourceLink], $query['filter']);
            self::assertSame('field_contributors.field_contributor_user', $query['include']);
            self::assertSame('name', $query['fields']['user--user']);
        }
    }

    public function testContributorsAreUsernamesWithoutSystemMessage(): void
    {
        $contributors = $this->drupalOrg(self::contributionRecord(['mglaman', 'System Message', 'larowlan']))
            ->getContributorsFromJsonApi(['3383637' => 'https://www.drupal.org/node/3383637']);

        self::assertSame(['3383637' => ['mglaman', 'larowlan']], $contributors);
    }

    public function testContributorsAreOnlyThePeopleTheRecordCredits(): void
    {
        $contributors = $this->drupalOrg(new Response(200, ['Content-Type' => 'application/vnd.api+json'], ContributionRecordFixture::json()))
            ->getContributorsFromJsonApi(['3583122' => 'https://git.drupalcode.org/project/tool/-/work_items/3583122']);

        self::assertSame(['3583122' => ['f0ns', 'kristen pol']], $contributors);
    }

    public function testContributorsAreEmptyWithoutARecord(): void
    {
        $contributors = $this->drupalOrg(self::json(['data' => []]))
            ->getContributorsFromJsonApi(['3583122' => 'https://git.drupalcode.org/project/tool/-/work_items/3583122']);

        self::assertSame(['3583122' => []], $contributors);
    }

    public function testContributorFailuresOnlyEmptyTheirOwnId(): void
    {
        $contributors = $this->drupalOrg(
            new Response(404),
            self::malformedJson(),
            self::contributionRecord(['mglaman']),
        )->getContributorsFromJsonApi([
            '1' => 'https://www.drupal.org/node/1',
            '2' => 'https://www.drupal.org/node/2',
            '3' => 'https://www.drupal.org/node/3',
        ]);

        self::assertSame(['1' => [], '2' => [], '3' => ['mglaman']], $contributors);
    }

    public function testContributorsRetryAServiceUnavailableResponse(): void
    {
        $contributors = $this->drupalOrg(
            new Response(503, ['Retry-After' => '0']),
            self::contributionRecord(['larowlan']),
            self::contributionRecord(['mglaman']),
        )->getContributorsFromJsonApi([
            '1' => 'https://www.drupal.org/node/1',
            '2' => 'https://www.drupal.org/node/2',
        ]);

        self::assertSame(['1' => ['mglaman'], '2' => ['larowlan']], $contributors);
        self::assertCount(0, $this->responses, 'The 503 should have been retried.');
    }

    public function testIssueDetailsRequestEachNode(): void
    {
        $issues = $this->drupalOrg(self::issueNode('3383637'), self::issueNode('3400000'))
            ->getIssueDetails(['3383637', '3400000']);

        self::assertSame('https://www.drupal.org/api-d7/node/3383637.json', (string) $this->sentRequest(0)->getUri());
        self::assertSame('https://www.drupal.org/api-d7/node/3400000.json', (string) $this->sentRequest(1)->getUri());
        self::assertInstanceOf(IssueNode::class, $issues['3383637']);
        self::assertSame('3400000', $issues['3400000']?->nid);
    }

    public function testIssueDetailFailuresOnlyNullTheirOwnNid(): void
    {
        $issues = $this->drupalOrg(new Response(404), self::malformedJson(), self::issueNode('3'))
            ->getIssueDetails(['1', '2', '3']);

        self::assertNull($issues['1']);
        self::assertNull($issues['2']);
        self::assertSame('3', $issues['3']?->nid);
    }

    public function testIssueDetailsRetryAServiceUnavailableResponse(): void
    {
        $issues = $this->drupalOrg(
            new Response(503, ['Retry-After' => '0']),
            self::issueNode('2'),
            self::issueNode('1'),
        )->getIssueDetails(['1', '2']);

        self::assertSame('1', $issues['1']?->nid);
        self::assertSame('2', $issues['2']?->nid);
        self::assertCount(0, $this->responses, 'The 503 should have been retried.');
    }

    public function testChangeRecordsFilterByProjectAndVersion(): void
    {
        $change = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/change_record.json'), true, 512, JSON_THROW_ON_ERROR);

        $records = $this->drupalOrg(self::json(['list' => [$change]]))->getChangeRecords('3060', '11.1.0+rc1');

        $request = $this->sentRequest(0);
        self::assertSame('/api-d7/node.json', $request->getUri()->getPath());
        self::assertSame(
            ['type' => 'changenotice', 'field_project' => '3060', 'field_change_to' => '11.1.0+rc1'],
            $this->sentQuery(0)
        );
        self::assertCount(1, $records);
        self::assertSame('Some API changed in this release', $records[0]->title);
    }

    public function testEmptyBatchesSendNoRequests(): void
    {
        $drupalOrg = $this->drupalOrg();

        self::assertSame([], $drupalOrg->getContributorsFromJsonApi([]));
        self::assertSame([], $drupalOrg->getIssueDetails([]));
        self::assertSame([], $this->history);
    }
}

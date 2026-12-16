<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\Issue;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\Issue\GetCommitMessageAction;
use mglaman\DrupalOrg\Action\Issue\GetIssueCreditsAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\CommitParser;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\WorkItemRef;
use mglaman\DrupalOrg\Result\Issue\CommitMessageResult;
use mglaman\DrupalOrg\Result\Issue\IssueCreditsResult;
use mglaman\DrupalOrg\Tests\Entity\ContributionRecordFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GetCommitMessageAction::class)]
#[CoversClass(GetIssueCreditsAction::class)]
#[CoversClass(CommitMessageResult::class)]
#[CoversClass(IssueCreditsResult::class)]
class GetCommitMessageActionTest extends TestCase
{
    private const TITLE = 'Give list items the widget of their declared type in the tool forms';

    private static function ref(): WorkItemRef
    {
        return new WorkItemRef('project/tool', 3583122);
    }

    /**
     * @param array<string, bool|null> $credit
     */
    private static function drupalOrg(bool $draft = false, array $credit = []): Client
    {
        $body = ContributionRecordFixture::json($draft, $credit);
        return new Client(false, HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/vnd.api+json'], $body),
        ])));
    }

    /**
     * @param string[] $labels
     */
    private function gitLab(array $labels = ['category::bug', 'state::fixed']): GitLabClient
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')
            ->with('project/tool', 3583122)
            ->willReturn((object) ['iid' => 3583122, 'title' => self::TITLE . ' ', 'labels' => $labels]);
        return $gitLabClient;
    }

    public function testBuildsTheMessageFromTheWorkItemAndCredit(): void
    {
        $result = (new GetCommitMessageAction(self::drupalOrg(), $this->gitLab()))(self::ref());

        self::assertSame(
            "fix: #3583122 " . self::TITLE . "\n\nBy: f0ns\nBy: kristen pol\n",
            $result->message(),
        );
        self::assertFalse($result->draft);
        self::assertSame('https://new.drupal.org/node/11507727', $result->recordUrl);
    }

    public function testCommitParserReadsTheMessageBack(): void
    {
        $message = (new GetCommitMessageAction(self::drupalOrg(), $this->gitLab()))(self::ref())->message();
        [$title, $body] = explode("\n", $message, 2);

        self::assertSame('3583122', CommitParser::getNid($title));
        self::assertSame('Bug', CommitParser::categoryFromConventionalCommit($title));
        self::assertSame(['f0ns', 'kristen pol'], CommitParser::extractUsernames((object) ['title' => $title, 'message' => $body]));
    }

    public function testTypeComesFromTheCategoryLabel(): void
    {
        $action = new GetCommitMessageAction(self::drupalOrg(), $this->gitLab(['category::feature']));

        self::assertSame('feat', $action(self::ref())->type);
    }

    public function testGivenTypeWinsOverTheLabel(): void
    {
        $result = (new GetCommitMessageAction(self::drupalOrg(), $this->gitLab()))(self::ref(), 'perf(api)!');

        self::assertStringStartsWith('perf(api)!: #3583122 ', $result->message());
    }

    public function testTypeScopeCanHoldSpaces(): void
    {
        $result = (new GetCommitMessageAction(self::drupalOrg(), $this->gitLab()))(self::ref(), 'feat(CLI Tool)');

        self::assertStringStartsWith('feat(CLI Tool): #3583122 ', $result->message());
    }

    public function testCreditsFallBackToTheDrupalOrgIssueRecord(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/vnd.api+json'], '{"data":[]}'),
            new Response(200, ['Content-Type' => 'application/vnd.api+json'], ContributionRecordFixture::json(false)),
        ]));
        $stack->push(Middleware::history($history));

        $result = (new GetIssueCreditsAction(new Client(false, $stack)))(self::ref());

        self::assertSame(['f0ns', 'kristen pol'], $result->record->creditedNames());
        self::assertCount(2, $history);
        parse_str($history[1]['request']->getUri()->getQuery(), $query);
        self::assertSame(['field_source_link.uri' => 'https://www.drupal.org/node/3583122'], $query['filter'] ?? null);
    }

    public function testDraftRecordStillGivesAMessage(): void
    {
        $result = (new GetCommitMessageAction(self::drupalOrg(draft: true), $this->gitLab()))(self::ref());

        self::assertTrue($result->draft);
        self::assertSame(['f0ns', 'kristen pol'], $result->creditedNames);
    }

    public function testRejectsAnInvalidType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid type "Fix it"');
        (new GetCommitMessageAction(self::drupalOrg(), $this->gitLab()))(self::ref(), 'Fix it');
    }

    public function testAsksForATypeWithoutACategoryToTakeItFrom(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Pass --type: project/tool#3583122 has no category::bug, category::feature or category::task label');
        (new GetCommitMessageAction(self::drupalOrg(), $this->gitLab(['category::support'])))(self::ref());
    }

    public function testFailsWhenNobodyIsCredited(): void
    {
        $nobody = ['f0ns' => false, 'kristen pol' => false];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'The contribution record for project/tool#3583122 credits nobody yet. Credit contributors at https://new.drupal.org/node/11507727'
        );
        (new GetCommitMessageAction(self::drupalOrg(credit: $nobody), $this->gitLab()))(self::ref());
    }

    public function testFailsWithoutAContributionRecord(): void
    {
        $drupalOrg = new Client(false, HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/vnd.api+json'], '{"data":[]}'),
            new Response(200, ['Content-Type' => 'application/vnd.api+json'], '{"data":[]}'),
        ])));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Drupal.org has no contribution record for project/tool#3583122.');
        (new GetCommitMessageAction($drupalOrg, $this->gitLab()))(self::ref());
    }

    public function testExplainsThatIssueQueueIssuesAreNotSupported(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willThrowException(new ClientException(
            '404 Not Found',
            new Request('GET', 'projects/project%2Fdrupal/issues/3412345'),
            new Response(404, [], '{"message":"404 Not found"}'),
        ));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('GitLab has no work item project/tool#3583122. issue:commit-message reads the title from the GitLab work item');
        (new GetCommitMessageAction(self::drupalOrg(), $gitLabClient))(self::ref());
    }
}

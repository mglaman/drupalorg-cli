<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\GitLab;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\GitLab\CloseWorkItemAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\ErrorMessage;
use mglaman\DrupalOrg\Result\Issue\WorkItemClosedResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CloseWorkItemAction::class)]
#[CoversClass(WorkItemClosedResult::class)]
#[CoversClass(ErrorMessage::class)]
class CloseWorkItemActionTest extends TestCase
{
    private static function workItem(string $state): \stdClass
    {
        return (object) ['iid' => 3583118, 'state' => $state];
    }

    public function testClosesAnOpenWorkItem(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects(self::never())->method('getNode');

        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->with('project/tool', 3583118)->willReturn(self::workItem('opened'));
        $gitLabClient->expects(self::once())
            ->method('closeIssue')
            ->with('project/tool', 3583118)
            ->willReturn(self::workItem('closed'));

        $result = (new CloseWorkItemAction($client, $gitLabClient))('tool#3583118');

        self::assertFalse($result->alreadyClosed);
        self::assertSame('project/tool', $result->projectPath);
        self::assertSame(3583118, $result->issueIid);
        self::assertSame('https://git.drupalcode.org/project/tool/-/work_items/3583118', $result->workItemUrl());
    }

    public function testLeavesAClosedWorkItemAlone(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willReturn(self::workItem('closed'));
        $gitLabClient->expects(self::never())->method('closeIssue');

        $result = (new CloseWorkItemAction($this->createMock(Client::class), $gitLabClient))('tool#3583118');

        self::assertTrue($result->alreadyClosed);
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function refusedCloses(): iterable
    {
        yield 'no token' => [
            401,
            '{"message":"401 Unauthorized"}',
            'GitLab needs a valid token to close project/tool#3583118. Set DRUPALORG_GITLAB_TOKEN',
        ];
        yield 'token without the api scope' => [
            403,
            '{"error":"insufficient_scope","error_description":"The request requires higher privileges than provided by the access token."}',
            'GitLab refused to close project/tool#3583118: your token needs the "api" scope. insufficient_scope: The request requires',
        ];
        yield 'account without access' => [
            403,
            '{"message":"403 Forbidden"}',
            'GitLab refused to close project/tool#3583118: your account cannot close work items in project/tool. 403 Forbidden',
        ];
        yield 'other error' => [
            422,
            '{"message":"Unprocessable"}',
            'Failed to close project/tool#3583118: Unprocessable',
        ];
    }

    #[DataProvider('refusedCloses')]
    public function testExplainsARefusedClose(int $status, string $body, string $message): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willReturn(self::workItem('opened'));
        $gitLabClient->method('closeIssue')->willThrowException(self::clientException('PUT', $status, $body));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode($status);
        $this->expectExceptionMessage($message);
        (new CloseWorkItemAction($this->createMock(Client::class), $gitLabClient))('tool#3583118');
    }

    public function testPointsAMissingWorkItemAtDrupalOrg(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willThrowException(self::clientException('GET', 404, '{"message":"404 Not found"}'));
        $gitLabClient->expects(self::never())->method('closeIssue');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'GitLab has no work item project/tool#3583118. If this project still uses a Drupal.org issue queue, change the status on Drupal.org instead.'
        );
        (new CloseWorkItemAction($this->createMock(Client::class), $gitLabClient))('tool#3583118');
    }

    public function testExplainsAFailureWithoutAResponse(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willThrowException(new \RuntimeException('Connection refused'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to close project/tool#3583118: Connection refused');
        (new CloseWorkItemAction($this->createMock(Client::class), $gitLabClient))('tool#3583118');
    }

    private static function clientException(string $method, int $status, string $body): ClientException
    {
        return new ClientException(
            "{$status} error",
            new Request($method, 'projects/project%2Ftool/issues/3583118'),
            new Response($status, ['Content-Type' => 'application/json'], $body)
        );
    }
}

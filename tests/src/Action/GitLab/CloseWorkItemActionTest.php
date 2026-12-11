<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\GitLab;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\GitLab\CloseWorkItemAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\Result\Issue\WorkItemClosedResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CloseWorkItemAction::class)]
#[CoversClass(WorkItemClosedResult::class)]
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

    public function testExplainsAFailedClose(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willReturn(self::workItem('opened'));
        $gitLabClient->method('closeIssue')->willThrowException(new ClientException(
            '403 Forbidden',
            new Request('PUT', 'projects/project%2Ftool/issues/3583118'),
            new Response(403)
        ));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to close project/tool#3583118: 403 Forbidden.');
        (new CloseWorkItemAction($this->createMock(Client::class), $gitLabClient))('tool#3583118');
    }
}

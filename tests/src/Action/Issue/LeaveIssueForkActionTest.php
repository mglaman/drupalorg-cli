<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\Issue;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\Issue\LeaveIssueForkAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\Result\Issue\IssueForkLeftResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LeaveIssueForkAction::class)]
#[CoversClass(IssueForkLeftResult::class)]
class LeaveIssueForkActionTest extends TestCase
{
    private function gitLabClient(): GitLabClient
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('hasToken')->willReturn(true);
        $gitLabClient->method('getCurrentUserId')->willReturn(27012);
        return $gitLabClient;
    }

    public function testRemovesTheCurrentUserFromTheFork(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects(self::never())->method('getNode');
        $gitLabClient = $this->gitLabClient();
        $gitLabClient->expects(self::once())
            ->method('deleteProjectMember')
            ->with('issue/canvas_tools-30', 27012);

        $result = (new LeaveIssueForkAction($client, $gitLabClient))('30', 'canvas_tools');

        self::assertSame('issue/canvas_tools-30', $result->gitLabProjectPath);
        self::assertSame('https://git.drupalcode.org/issue/canvas_tools-30', $result->forkUrl());
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function failureProvider(): array
    {
        return [
            'forbidden' => [403, 'GitLab refused to remove you from issue/drupal-3383637 (403 Forbidden).'],
            'not a member' => [404, 'issue/drupal-3383637 does not exist, or you are not a direct member of it (404 Not Found).'],
        ];
    }

    #[DataProvider('failureProvider')]
    public function testExplainsGitLabFailures(int $statusCode, string $message): void
    {
        $gitLabClient = $this->gitLabClient();
        $gitLabClient->method('deleteProjectMember')->willThrowException(new ClientException(
            'Client error',
            new Request('DELETE', 'projects/issue%2Fdrupal-3383637/members/27012'),
            new Response($statusCode)
        ));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);
        (new LeaveIssueForkAction($this->createMock(Client::class), $gitLabClient))('3383637', 'drupal');
    }

    public function testRequiresAGitLabToken(): void
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('hasToken')->willReturn(false);
        $gitLabClient->expects(self::never())->method('deleteProjectMember');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('needs a GitLab token');
        (new LeaveIssueForkAction($this->createMock(Client::class), $gitLabClient))('3383637', 'drupal');
    }
}

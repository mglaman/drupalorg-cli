<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Command\Issue;

use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrgCli\Command\Issue\Close;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Close::class)]
class CloseTest extends TestCase
{
    private function tester(string $state): CommandTester
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willReturn((object) ['iid' => 3583118, 'state' => $state]);
        $gitLabClient->method('closeIssue')->willReturn((object) ['iid' => 3583118, 'state' => 'closed']);

        $command = new class ($gitLabClient) extends Close {
            public function __construct(private readonly GitLabClient $gitLabClient)
            {
                parent::__construct();
            }

            protected function createGitLabClient(): GitLabClient
            {
                return $this->gitLabClient;
            }
        };
        return new CommandTester($command);
    }

    public function testClosesWorkItem(): void
    {
        $tester = $this->tester('opened');
        $tester->execute(['ref' => 'tool#3583118']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(
            "Closed project/tool#3583118: https://git.drupalcode.org/project/tool/-/work_items/3583118\n",
            $tester->getDisplay(),
        );
    }

    public function testReportsAlreadyClosed(): void
    {
        $tester = $this->tester('closed');
        $tester->execute(['ref' => 'tool#3583118', '--format' => 'json']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('"already_closed": true', $tester->getDisplay());
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Command\Issue;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Entity\Project;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\Entity\GitLabIssue;
use mglaman\DrupalOrgCli\Command\Issue\Forks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Forks::class)]
class ForksTest extends TestCase
{
    /**
     * Fork paths the command removed the current user from.
     *
     * @var string[]
     */
    private array $leftForks = [];

    /**
     * Two closed work item forks; GitLab refuses to remove you from the first.
     */
    private function tester(): CommandTester
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('hasToken')->willReturn(true);
        $gitLabClient->method('getCurrentUserId')->willReturn(27012);
        $gitLabClient->method('getMemberProjects')->willReturn([
            (object) ['id' => 1, 'path_with_namespace' => 'issue/canvas_tools-30', 'last_activity_at' => '2026-01-01T00:00:00Z'],
            (object) ['id' => 2, 'path_with_namespace' => 'issue/canvas_tools-31', 'last_activity_at' => '2026-01-02T00:00:00Z'],
        ]);
        $gitLabClient->method('getIssuesByProject')->willReturn(['project/canvas_tools' => [
            30 => new GitLabIssue(30, 'Title', '', 'closed', [], '', '', '', 'author', []),
            31 => new GitLabIssue(31, 'Title', '', 'closed', [], '', '', '', 'author', []),
        ]]);
        $gitLabClient->method('deleteProjectMember')
            ->willReturnCallback(function (string $projectPath): void {
                if ($projectPath === 'issue/canvas_tools-30') {
                    throw new ClientException('Forbidden', new Request('DELETE', $projectPath), new Response(403));
                }
                $this->leftForks[] = $projectPath;
            });

        $client = $this->createMock(Client::class);
        $client->method('getProject')->willReturn(new Project('1', 'Canvas tools', 'canvas_tools', false));

        $command = new class ($gitLabClient, $client) extends Forks {
            public function __construct(
                private readonly GitLabClient $gitLabClient,
                private readonly Client $drupalOrgClient,
            ) {
                parent::__construct();
            }

            protected function initialize(InputInterface $input, OutputInterface $output): void
            {
                parent::initialize($input, $output);
                $this->client = $this->drupalOrgClient;
            }

            protected function createGitLabClient(): GitLabClient
            {
                return $this->gitLabClient;
            }
        };
        $command->setHelperSet(new HelperSet([new QuestionHelper()]));
        return new CommandTester($command);
    }

    public function testListsForks(): void
    {
        $tester = $this->tester();
        $tester->execute(['--status' => 'closed']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('issue/canvas_tools-30', $tester->getDisplay());
        self::assertStringContainsString('issue/canvas_tools-31', $tester->getDisplay());
        self::assertSame([], $this->leftForks);
    }

    public function testLeaveRequiresStatus(): void
    {
        $this->expectExceptionMessage('--leave requires --status');
        $this->tester()->execute(['--leave' => true, '--yes' => true]);
    }

    public function testLeaveRefusesUnknownStatus(): void
    {
        $this->expectExceptionMessage('--leave cannot act on forks whose issue status is unknown.');
        $this->tester()->execute(['--leave' => true, '--yes' => true, '--status' => 'closed,unknown']);
    }

    public function testLeaveRefusesFormattedOutput(): void
    {
        $this->expectExceptionMessage('--leave only supports text output.');
        $this->tester()->execute(['--leave' => true, '--yes' => true, '--status' => 'closed', '--format' => 'json']);
    }

    public function testLeaveNeedsYesWhenNonInteractive(): void
    {
        $this->expectExceptionMessage('--leave needs --yes');
        $this->tester()->execute(['--leave' => true, '--status' => 'closed'], ['interactive' => false]);
    }

    public function testDecliningTheConfirmationLeavesNothing(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['n']);
        $tester->execute(['--leave' => true, '--status' => 'closed'], ['capture_stderr_separately' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame([], $this->leftForks);
        self::assertStringContainsString('Cancelled. No forks were left.', $tester->getErrorOutput());
    }

    public function testKeepsLeavingAfterAFailure(): void
    {
        $tester = $this->tester();
        $tester->execute(
            ['--leave' => true, '--yes' => true, '--status' => 'closed'],
            ['capture_stderr_separately' => true]
        );

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame(['issue/canvas_tools-31'], $this->leftForks);
        self::assertStringContainsString('GitLab refused to remove you from issue/canvas_tools-30', $tester->getErrorOutput());
        self::assertStringContainsString('Left 1 of 2 forks.', $tester->getDisplay());
    }
}

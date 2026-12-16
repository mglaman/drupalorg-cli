<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Command\Issue;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\Tests\Entity\ContributionRecordFixture;
use mglaman\DrupalOrgCli\Command\Issue\CommitMessage;
use mglaman\DrupalOrgCli\Command\Issue\Credits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CommitMessage::class)]
#[CoversClass(Credits::class)]
class CommitMessageTest extends TestCase
{
    /**
     * @param array<string, bool|null> $credit
     */
    private static function drupalOrg(bool $draft, array $credit = []): Client
    {
        return new Client(false, HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/vnd.api+json'], ContributionRecordFixture::json($draft, $credit)),
        ])));
    }

    /**
     * @param array<string, bool|null> $credit
     */
    private function commitMessage(bool $draft, array $credit = []): CommandTester
    {
        $gitLabClient = $this->createMock(GitLabClient::class);
        $gitLabClient->method('getIssue')->willReturn((object) [
            'title' => 'List inputs show no widget',
            'labels' => ['category::bug'],
        ]);

        $command = new class (self::drupalOrg($draft, $credit), $gitLabClient) extends CommitMessage {
            public function __construct(
                private readonly Client $drupalOrgClient,
                private readonly GitLabClient $gitLabClient,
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
        return new CommandTester($command);
    }

    public function testPrintsOnlyTheMessageOnStdout(): void
    {
        $tester = $this->commitMessage(draft: false);
        $tester->execute(['ref' => 'tool#3583122'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame("fix: #3583122 List inputs show no widget\n\nBy: f0ns\nBy: kristen pol\n", $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }

    public function testWarnsOnStderrAboutADraft(): void
    {
        $tester = $this->commitMessage(draft: true);
        $tester->execute(['ref' => 'tool#3583122'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringStartsWith('fix: #3583122 ', $tester->getDisplay());
        self::assertStringContainsString(
            'The contribution record is a draft, so credit can still change. Save it at https://new.drupal.org/node/11507727',
            $tester->getErrorOutput(),
        );
    }

    public function testExitsNonZeroWhenNobodyIsCredited(): void
    {
        $tester = $this->commitMessage(draft: true, credit: ['f0ns' => false, 'kristen pol' => false]);
        $tester->execute(['ref' => 'tool#3583122'], ['capture_stderr_separately' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('credits nobody yet', $tester->getErrorOutput());
    }

    public function testCreditsListsEveryContributor(): void
    {
        $command = new class (self::drupalOrg(draft: true)) extends Credits {
            public function __construct(private readonly Client $drupalOrgClient)
            {
                parent::__construct();
            }

            protected function initialize(InputInterface $input, OutputInterface $output): void
            {
                parent::initialize($input, $output);
                $this->client = $this->drupalOrgClient;
            }
        };
        $tester = new CommandTester($command);
        $tester->execute(['ref' => 'tool#3583122'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(
            "[x] f0ns\n[x] kristen pol\n[ ] vidit.anjaria\nContribution record: https://new.drupal.org/node/11507727\n",
            $tester->getDisplay(),
        );
        self::assertStringContainsString('credit is not saved yet', $tester->getErrorOutput());
    }
}

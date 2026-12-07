<?php

namespace mglaman\DrupalOrgCli\Command\Issue;

use mglaman\DrupalOrg\Action\Issue\LeaveIssueForkAction;
use mglaman\DrupalOrg\Action\Issue\ListIssueForksAction;
use mglaman\DrupalOrg\Enum\IssueState;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\Result\Issue\IssueForkItem;
use mglaman\DrupalOrgCli\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

class Forks extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('issue:forks')
            ->addOption(
                'status',
                's',
                InputOption::VALUE_REQUIRED,
                'Comma-separated issue states to keep: open, fixed, closed, unknown. "closed" includes Closed (fixed).'
            )
            ->addOption('leave', null, InputOption::VALUE_NONE, 'Leave every listed fork. Requires --status.')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Leave without asking for confirmation.')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('List the issue forks you are a member of, with the status of each issue.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $states = self::parseStates((string) $this->stdIn->getOption('status'));
        $leave = (bool) $this->stdIn->getOption('leave');
        $format = (string) $this->stdIn->getOption('format');

        if ($leave) {
            $this->assertCanLeave($states, $format);
        }

        $gitLabClient = $this->createGitLabClient();
        $result = (new ListIssueForksAction($this->client, $gitLabClient))($states);

        if ($this->writeFormatted($result, $format)) {
            return 0;
        }

        if ($result->forks === []) {
            $this->stdOut->writeln('No issue forks found.');
            return 0;
        }
        $this->renderTable($result->forks);

        if (!$leave) {
            return 0;
        }
        if (!$this->confirmLeave(count($result->forks))) {
            $this->stdErr->writeln('Cancelled. No forks were left.');
            return 1;
        }
        return $this->leaveForks($result->forks, new LeaveIssueForkAction($this->client, $gitLabClient));
    }

    protected function createGitLabClient(): GitLabClient
    {
        return new GitLabClient();
    }

    /**
     * @return IssueState[]
     */
    private static function parseStates(string $option): array
    {
        $states = [];
        foreach (array_filter(array_map('trim', explode(',', $option))) as $value) {
            $state = IssueState::tryFrom(strtolower($value));
            if ($state === null) {
                throw new \InvalidArgumentException(sprintf(
                    'Unknown status "%s". Use open, fixed, closed, or unknown.',
                    $value
                ));
            }
            $states[] = $state;
        }
        return $states;
    }

    /**
     * @param IssueState[] $states
     */
    private function assertCanLeave(array $states, string $format): void
    {
        if ($states === []) {
            throw new \InvalidArgumentException('--leave requires --status, such as --status=fixed,closed.');
        }
        if (in_array(IssueState::Unknown, $states, true)) {
            throw new \InvalidArgumentException('--leave cannot act on forks whose issue status is unknown.');
        }
        if ($format !== 'text') {
            throw new \InvalidArgumentException('--leave only supports text output. Use issue:leave-fork for each fork instead.');
        }
        if (!self::$interactive && !(bool) $this->stdIn->getOption('yes')) {
            throw new \InvalidArgumentException('--leave needs --yes when the command cannot ask for confirmation.');
        }
    }

    /**
     * @param IssueForkItem[] $forks
     */
    private function renderTable(array $forks): void
    {
        $table = new Table($this->stdOut);
        $table->setHeaders(['Fork', 'Status', 'Last activity']);
        foreach ($forks as $fork) {
            $table->addRow([$fork->gitLabProjectPath, $fork->statusLabel, $fork->lastActivityAt]);
        }
        $table->render();
    }

    private function confirmLeave(int $count): bool
    {
        if ((bool) $this->stdIn->getOption('yes')) {
            return true;
        }
        /** @var \Symfony\Component\Console\Helper\QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $question = new ConfirmationQuestion(
            sprintf('<comment>Leave these %d forks? [y/N]</comment> ', $count),
            false
        );
        return (bool) $helper->ask($this->stdIn, $this->stdOut, $question);
    }

    /**
     * @param IssueForkItem[] $forks
     */
    private function leaveForks(array $forks, LeaveIssueForkAction $leaveFork): int
    {
        $failures = 0;
        foreach ($forks as $fork) {
            try {
                $result = $leaveFork((string) $fork->issueId, $fork->projectMachineName);
                $this->stdOut->writeln(sprintf('Left %s', $result->gitLabProjectPath));
            } catch (\RuntimeException $e) {
                $failures++;
                $this->stdErr->writeln(sprintf('<error>%s</error>', $e->getMessage()));
            }
        }
        $this->stdOut->writeln(sprintf('Left %d of %d forks.', count($forks) - $failures, count($forks)));
        return $failures === 0 ? 0 : 1;
    }
}

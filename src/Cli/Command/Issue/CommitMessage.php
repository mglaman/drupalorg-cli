<?php

declare(strict_types=1);

namespace mglaman\DrupalOrgCli\Command\Issue;

use mglaman\DrupalOrg\Action\Issue\GetCommitMessageAction;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrg\GitLab\WorkItemRefResolver;
use mglaman\DrupalOrgCli\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CommitMessage extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('issue:commit-message')
            ->addArgument('ref', InputArgument::REQUIRED, 'Work item ref: NID, project#nid, or full URL')
            ->addOption(
                'type',
                't',
                InputOption::VALUE_REQUIRED,
                'Conventional-commits type, such as fix or feat. Defaults from the category:: label: bug is fix, feature is feat, task is task.'
            )
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('Prints the suggested commit message for a work item, crediting the people on its contribution record.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ref = (new WorkItemRefResolver($this->client))->resolve(
            $this->qualifyIssueRef((string) $this->stdIn->getArgument('ref'))
        );
        $type = $this->stdIn->getOption('type');

        try {
            $result = (new GetCommitMessageAction($this->client, $this->createGitLabClient()))(
                $ref,
                is_string($type) ? $type : null,
            );
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->stdErr->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return 1;
        }

        if ($result->draft) {
            $this->stdErr->writeln(sprintf(
                '<comment>The contribution record is a draft, so credit can still change. Save it at %s</comment>',
                $result->recordUrl,
            ));
        }

        if ($this->writeFormatted($result, (string) $this->stdIn->getOption('format'))) {
            return 0;
        }
        $this->stdOut->write($result->message(), false, OutputInterface::OUTPUT_RAW);
        return 0;
    }

    protected function createGitLabClient(): GitLabClient
    {
        return new GitLabClient();
    }
}

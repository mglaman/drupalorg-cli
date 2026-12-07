<?php

namespace mglaman\DrupalOrgCli\Command\Issue;

use mglaman\DrupalOrg\Action\Issue\LeaveIssueForkAction;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class LeaveFork extends IssueCommandBase
{
    protected bool $requiresRepository = false;

    protected function configure(): void
    {
        $this
            ->setName('issue:leave-fork')
            ->addArgument('nid', InputArgument::REQUIRED, 'Issue ref: NID, project#nid, or full URL')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('Remove your membership from an issue fork. The fork and its branches stay.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $action = new LeaveIssueForkAction($this->client, new GitLabClient());
        $result = $action($this->nid, $this->explicitProjectMachineName());

        if ($this->writeFormatted($result, (string) $this->stdIn->getOption('format'))) {
            return 0;
        }
        $this->stdOut->writeln(sprintf('Left %s.', $result->gitLabProjectPath));
        return 0;
    }
}

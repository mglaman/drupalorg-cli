<?php

namespace mglaman\DrupalOrgCli\Command\Issue;

use mglaman\DrupalOrg\Action\GitLab\CloseWorkItemAction;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrgCli\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Close extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('issue:close')
            ->addArgument('ref', InputArgument::REQUIRED, 'Work item ref: NID, project#nid, or full URL')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('Close a GitLab work item. Set its state:: and why:: labels with issue:label first.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ref = $this->qualifyIssueRef((string) $this->stdIn->getArgument('ref'));

        $action = new CloseWorkItemAction($this->client, $this->createGitLabClient());
        $result = $action($ref);

        $format = (string) $this->stdIn->getOption('format');
        if ($this->writeFormatted($result, $format)) {
            return 0;
        }
        $this->stdOut->writeln(sprintf(
            '%s %s#%d: %s',
            $result->alreadyClosed ? 'Already closed' : 'Closed',
            $result->projectPath,
            $result->issueIid,
            $result->workItemUrl(),
        ));
        return 0;
    }

    protected function createGitLabClient(): GitLabClient
    {
        return new GitLabClient();
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrgCli\Command\Issue;

use mglaman\DrupalOrg\Action\Issue\GetIssueCreditsAction;
use mglaman\DrupalOrg\GitLab\WorkItemRefResolver;
use mglaman\DrupalOrgCli\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Credits extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('issue:credits')
            ->addArgument('ref', InputArgument::REQUIRED, 'Work item ref: NID, project#nid, or full URL')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('Lists the contributors on an issue\'s contribution record and who is credited.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ref = (new WorkItemRefResolver($this->client))->resolve(
            $this->qualifyIssueRef((string) $this->stdIn->getArgument('ref'))
        );
        $result = (new GetIssueCreditsAction($this->client))($ref);

        if ($this->writeFormatted($result, (string) $this->stdIn->getOption('format'))) {
            return 0;
        }

        $record = $result->record;
        if ($record->draft) {
            $this->stdErr->writeln(sprintf(
                '<comment>The contribution record is a draft, so credit is not saved yet. Save it at %s</comment>',
                $record->url(),
            ));
        }
        foreach ($record->contributors as $contributor) {
            $this->stdOut->writeln(sprintf(
                '[%s] %s',
                $contributor->credited ? 'x' : ' ',
                OutputFormatter::escape($contributor->name),
            ));
        }
        $this->stdOut->writeln('Contribution record: ' . $record->url());
        return 0;
    }
}

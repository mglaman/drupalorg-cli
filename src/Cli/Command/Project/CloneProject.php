<?php

declare(strict_types=1);

namespace mglaman\DrupalOrgCli\Command\Project;

use mglaman\DrupalOrg\Action\Project\CloneProjectAction;
use mglaman\DrupalOrg\Enum\ProjectCloneOutcome;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CloneProject extends ProjectCommandBase
{
    protected function configure(): void
    {
        $this
            ->setName('project:clone')
            ->addArgument('project', InputArgument::REQUIRED, 'Project machine name')
            ->addOption(
                'reinstall',
                null,
                InputOption::VALUE_NONE,
                'Replace a downloaded copy with a git checkout. Local changes in its directory are lost.'
            )
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('Install a project into the current Composer site as a git checkout.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $siteDirectory = getcwd();
        if ($siteDirectory === false) {
            throw new \RuntimeException('Could not read the current directory.');
        }

        // Cloning can take longer than the default process timeout.
        $action = new CloneProjectAction(fn(array $command) => $this->runProcess($command, null));
        $result = $action(
            $this->projectData->machineName !== '' ? $this->projectData->machineName : $this->projectName,
            $siteDirectory,
            (bool) $this->stdIn->getOption('reinstall'),
        );

        if ($this->writeFormatted($result, (string) $this->stdIn->getOption('format'))) {
            return 0;
        }

        $this->stdOut->writeln(match ($result->outcome) {
            ProjectCloneOutcome::Cloned => sprintf('Cloned %s into %s.', $result->packageName, $result->path),
            ProjectCloneOutcome::Reinstalled => sprintf('Reinstalled %s as a git checkout in %s.', $result->packageName, $result->path),
            ProjectCloneOutcome::AlreadyCloned => sprintf('%s is already a git checkout in %s.', $result->packageName, $result->path),
        });
        $this->stdOut->writeln(sprintf(
            'To work on an issue, run "drupalorg issue:setup-remote <nid>" in %s.',
            $result->path
        ));
        return 0;
    }
}

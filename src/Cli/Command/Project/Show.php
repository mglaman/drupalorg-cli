<?php

declare(strict_types=1);

namespace mglaman\DrupalOrgCli\Command\Project;

use mglaman\DrupalOrg\Action\Project\GetModuleAction;
use mglaman\DrupalOrg\Result\Project\ModuleReleaseItem;
use mglaman\DrupalOrgCli\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Show extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('project:show')
            ->addArgument('machine_name', InputArgument::REQUIRED, 'The module machine name, such as "pathauto"')
            ->addOption(
                'format',
                'f',
                InputOption::VALUE_OPTIONAL,
                'Output options: text, json, md, llm. Defaults to text.',
                'text'
            )
            ->setDescription('Displays a contributed module: usage, maintenance, core support, supported releases and the composer command.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $result = (new GetModuleAction($this->client))((string) $this->stdIn->getArgument('machine_name'));
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->stdErr->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return 1;
        }

        if ($this->writeFormatted($result, (string) $this->stdIn->getOption('format'))) {
            return 0;
        }

        $module = $result->module;
        $installs = $module->activeInstalls === null ? '?' : number_format($module->activeInstalls);
        if ($module->activeInstallsByBranch !== []) {
            $branches = [];
            foreach ($module->activeInstallsByBranch as $branch => $count) {
                $branches[] = $branch . ': ' . number_format($count);
            }
            $installs .= ' (' . implode(', ', $branches) . ')';
        }

        $this->stdOut->writeln(sprintf('<info>%s</info> (%s)', OutputFormatter::escape($module->title), $module->machineName));
        $this->stdOut->writeln($module->url);
        $this->stdOut->writeln('');
        $this->writeField('Composer', $result->composerRequire() ?? 'No releases to install');
        $this->writeField('Installs', $installs);
        $this->writeField('Security', match ($module->securityCoverage) {
            'covered' => 'Covered by the security advisory policy',
            'not-covered' => 'Not covered by the security advisory policy',
            'revoked' => 'Security coverage revoked',
            default => '?',
        });
        $this->writeField('Core', $module->coreRange() ?? '?');
        $this->writeField('Maintenance', $module->maintenanceStatus ?? '?');
        $this->writeField('Development', $module->developmentStatus ?? '?');
        $this->writeField('Categories', $module->categories === [] ? 'None' : implode(', ', $module->categories));
        if ($result->creator !== null) {
            $this->writeField('Creator', $result->creator);
        }
        if ($result->supportedBranches !== []) {
            $this->writeField('Supported', implode(', ', $result->supportedBranches));
        }

        $this->stdOut->writeln('');
        $this->stdOut->writeln('<options=bold>Supported releases</>');
        $this->writeReleases($result->supportedReleases);

        if ($module->description !== '') {
            $this->stdOut->writeln('');
            $this->stdOut->writeln('<options=bold>Description</>');
            $this->stdOut->writeln($module->description, OutputInterface::OUTPUT_RAW);
        }
        return 0;
    }

    private function writeField(string $label, string $value): void
    {
        $this->stdOut->writeln(sprintf('<comment>%-12s</comment> %s', $label . ':', OutputFormatter::escape($value)));
    }

    /**
     * @param ModuleReleaseItem[] $releases
     */
    private function writeReleases(array $releases): void
    {
        if ($releases === []) {
            $this->stdOut->writeln('  None');
            return;
        }
        $table = new Table($this->stdOut);
        $table->setHeaders(['Version', 'Date', 'Core', 'Security', 'Type']);
        foreach ($releases as $release) {
            $table->addRow([
                OutputFormatter::escape($release->version),
                $release->date === null ? '?' : date('Y-m-d', $release->date),
                OutputFormatter::escape($release->coreCompatibility ?? '?'),
                $release->securityCovered ? '<info>✓ Covered</info>' : '<comment>Not covered</comment>',
                OutputFormatter::escape(implode(', ', $release->releaseTypes)),
            ]);
        }
        $table->render();
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrgCli\Command\Project;

use mglaman\DrupalOrg\Action\Project\SearchModulesAction;
use mglaman\DrupalOrg\Enum\ModuleDevelopmentStatus;
use mglaman\DrupalOrg\Enum\ModuleMaintenanceStatus;
use mglaman\DrupalOrg\Enum\ModuleSearchSort;
use mglaman\DrupalOrg\Result\Project\ModuleItem;
use mglaman\DrupalOrgCli\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Search extends Command
{
    private const DESCRIPTION_LENGTH = 160;

    protected function configure(): void
    {
        $this
            ->setName('project:search')
            ->setAliases(['ps'])
            ->addArgument(
                'keywords',
                InputArgument::REQUIRED | InputArgument::IS_ARRAY,
                'Keywords to search for, such as "commerce paypal". This is keyword search, not semantic search.'
            )
            ->addOption(
                'sort',
                null,
                InputOption::VALUE_REQUIRED,
                'Sort order: relevance, usage, newest or name.',
                ModuleSearchSort::Relevance->value
            )
            ->addOption(
                'min-core',
                null,
                InputOption::VALUE_REQUIRED,
                'Only modules with a release for this Drupal core major version or newer. 0 for any.',
                (string) SearchModulesAction::DEFAULT_MIN_CORE
            )
            ->addOption(
                'security-covered',
                null,
                InputOption::VALUE_NONE,
                'Only modules covered by the security advisory policy.'
            )
            ->addOption(
                'maintenance-status',
                null,
                InputOption::VALUE_REQUIRED,
                'Only these maintenance statuses, comma-separated: ' . self::statusNames(ModuleMaintenanceStatus::cases()) . '.'
            )
            ->addOption(
                'development-status',
                null,
                InputOption::VALUE_REQUIRED,
                'Only these development statuses, comma-separated: ' . self::statusNames(ModuleDevelopmentStatus::cases()) . '.'
            )
            ->addOption(
                'include-unmaintained',
                null,
                InputOption::VALUE_NONE,
                'Keep modules that are unsupported or seeking a new maintainer.'
            )
            ->addOption(
                'include-obsolete',
                null,
                InputOption::VALUE_NONE,
                'Keep obsolete modules.'
            )
            ->addOption(
                'include-unreleased',
                null,
                InputOption::VALUE_NONE,
                'Keep modules that have no releases.'
            )
            ->addOption(
                'limit',
                null,
                InputOption::VALUE_REQUIRED,
                'Maximum number of results.',
                (string) SearchModulesAction::DEFAULT_LIMIT
            )
            ->addOption(
                'format',
                'f',
                InputOption::VALUE_OPTIONAL,
                'Output options: text, json, md, llm. Defaults to text.',
                'text'
            )
            ->setDescription('Searches contributed modules by keyword, using the Project Browser search index.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $keywords = $this->stdIn->getArgument('keywords');
        $keywords = implode(' ', is_array($keywords) ? $keywords : []);

        $sort = ModuleSearchSort::tryFrom((string) $this->stdIn->getOption('sort'));
        if ($sort === null) {
            $this->stdErr->writeln('<error>--sort must be one of: relevance, usage, newest, name.</error>');
            return 1;
        }
        $minCore = (string) $this->stdIn->getOption('min-core');
        $limit = (string) $this->stdIn->getOption('limit');
        if (!ctype_digit($minCore) || !ctype_digit($limit)) {
            $this->stdErr->writeln('<error>--min-core and --limit must be whole numbers.</error>');
            return 1;
        }

        try {
            $result = (new SearchModulesAction($this->client))(
                keywords: $keywords,
                limit: (int) $limit,
                sort: $sort,
                minCore: (int) $minCore,
                securityCovered: (bool) $this->stdIn->getOption('security-covered'),
                maintenanceStatuses: $this->statusUuids('maintenance-status', ModuleMaintenanceStatus::uuidFor(...)),
                developmentStatuses: $this->statusUuids('development-status', ModuleDevelopmentStatus::uuidFor(...)),
                includeUnmaintained: (bool) $this->stdIn->getOption('include-unmaintained'),
                includeObsolete: (bool) $this->stdIn->getOption('include-obsolete'),
                includeUnreleased: (bool) $this->stdIn->getOption('include-unreleased'),
            );
        } catch (\InvalidArgumentException $e) {
            $this->stdErr->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return 1;
        }

        if ($this->writeFormatted($result, (string) $this->stdIn->getOption('format'))) {
            return 0;
        }

        $core = $result->minCore === 0 ? 'any core' : "Drupal {$result->minCore}+";
        if ($result->totalCountsShownModules()) {
            $this->stdOut->writeln(sprintf(
                'Showing <info>%d</info> of %d matches for <comment>%s</comment> (%s, sorted by %s)',
                count($result->modules),
                $result->total,
                OutputFormatter::escape($result->query),
                $core,
                $result->sort
            ));
        } else {
            $this->stdOut->writeln(sprintf(
                'Showing <info>%d</info> matches for <comment>%s</comment> (%s, with releases, sorted by %s)',
                count($result->modules),
                OutputFormatter::escape($result->query),
                $core,
                $result->sort
            ));
        }
        if ($result->modules === []) {
            $this->stdOut->writeln('No modules matched. Try other keywords, or loosen the filters with the --include-* options.');
            return 0;
        }

        $table = new Table($this->stdOut);
        $table->setHeaders(['Module', 'Installs', 'Security', 'Core', 'Status', 'Description']);
        $table->setColumnMaxWidth(5, 60);
        $count = count($result->modules);
        foreach ($result->modules as $i => $module) {
            $table->addRow([
                OutputFormatter::escape($module->title) . PHP_EOL . '<comment>' . $module->machineName . '</comment>',
                $module->activeInstalls === null ? '?' : number_format($module->activeInstalls),
                self::securityLabel($module),
                $module->coreRange() ?? '?',
                OutputFormatter::escape(implode(PHP_EOL, array_filter([$module->maintenanceStatus, $module->developmentStatus]))),
                OutputFormatter::escape(self::truncate($module->description)),
            ]);
            if ($i < $count - 1) {
                $table->addRow(new TableSeparator());
            }
        }
        $table->render();
        $this->stdOut->writeln('Run <info>drupalorg project:show ' . OutputFormatter::escape('<machine_name>') . '</info> for releases and the composer command.');
        return 0;
    }

    /**
     * Resolves a comma-separated status option to term UUIDs.
     *
     * @param callable(string): string $uuidFor
     *
     * @return string[]|null
     *   Null when the option was not given.
     */
    private function statusUuids(string $option, callable $uuidFor): ?array
    {
        $value = $this->stdIn->getOption($option);
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $names = array_filter(array_map('trim', explode(',', $value)), static fn(string $name) => $name !== '');
        return array_values(array_map($uuidFor, $names));
    }

    /**
     * @param array<int, ModuleMaintenanceStatus|ModuleDevelopmentStatus> $cases
     */
    private static function statusNames(array $cases): string
    {
        return implode(', ', array_map(static fn($case) => $case->value, $cases));
    }

    private static function securityLabel(ModuleItem $module): string
    {
        return match ($module->securityCoverage) {
            'covered' => '<info>✓ Covered</info>',
            'not-covered' => '<comment>Not covered</comment>',
            'revoked' => '<error>Revoked</error>',
            default => '?',
        };
    }

    private static function truncate(string $text): string
    {
        if (mb_strlen($text) <= self::DESCRIPTION_LENGTH) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, self::DESCRIPTION_LENGTH - 1)) . '…';
    }
}

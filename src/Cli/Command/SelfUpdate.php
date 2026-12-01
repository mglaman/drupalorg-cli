<?php

declare(strict_types=1);

namespace mglaman\DrupalOrgCli\Command;

use Composer\Semver\Comparator;
use Composer\Semver\VersionParser;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use mglaman\DrupalOrg\Action\SelfUpdate\FindPharReleaseAction;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Replaces the running phar with the newest GitHub release.
 */
class SelfUpdate extends Command
{
    private readonly ClientInterface $httpClient;

    public function __construct(?ClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new GuzzleClient(['timeout' => 120]);
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('self:update')
            ->setAliases(['update', 'self-update'])
            ->setDescription('Updates the drupalorg phar to the latest version.')
            ->addArgument('version_constraint', InputArgument::OPTIONAL, 'Apply version constraint')
            ->addOption('stable', null, InputOption::VALUE_NONE, 'Use stable releases (default)')
            ->addOption('preview', null, InputOption::VALUE_NONE, 'Preview unstable (e.g., alpha, beta, etc.) releases')
            ->addOption('compatible', null, InputOption::VALUE_NONE, 'Stay on current major version')
            ->setHelp('The <info>self:update</info> command checks GitHub for a newer release of the drupalorg phar and, if found, installs it.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (\Phar::running() === '') {
            $this->stdErr->writeln('<error>self:update only works when running the phar. Use Composer to update other installs.</error>');
            return self::FAILURE;
        }

        $preview = (bool) $input->getOption('preview');
        if ($preview && (bool) $input->getOption('stable')) {
            $this->stdErr->writeln('<error>Use either --stable or --preview, not both.</error>');
            return self::FAILURE;
        }

        $localFilename = realpath(\Phar::running(false));
        if ($localFilename === false) {
            $localFilename = \Phar::running(false);
        }
        $tempFilename = dirname($localFilename) . '/' . basename($localFilename, '.phar') . '-temp.phar';
        if (!is_writable(dirname($tempFilename))) {
            $this->stdErr->writeln(sprintf('<error>Cannot write the download to %s.</error>', dirname($tempFilename)));
            return self::FAILURE;
        }
        if (!is_writable($localFilename)) {
            $this->stdErr->writeln(sprintf('<error>Cannot write %s. Run the update with sudo.</error>', $localFilename));
            return self::FAILURE;
        }

        $currentVersion = (new VersionParser())->normalize((string) $this->getApplication()?->getVersion());
        $constraints = [];
        if ((bool) $input->getOption('compatible') && preg_match('/^(\d+)\./', $currentVersion, $matches) === 1) {
            $constraints[] = '^' . $matches[1];
        }
        $versionConstraint = $input->getArgument('version_constraint');
        if (is_string($versionConstraint) && $versionConstraint !== '') {
            $constraints[] = $versionConstraint;
        }

        $release = (new FindPharReleaseAction($this->httpClient))($preview, $constraints);
        if ($release === null || Comparator::greaterThanOrEqualTo($currentVersion, $release->version)) {
            $this->stdOut->writeln('No update available');
            return self::SUCCESS;
        }

        $this->stdOut->writeln(sprintf('Downloading drupalorg %s', $release->tagName));
        $this->httpClient->request('GET', $release->downloadUrl, ['sink' => $tempFilename]);
        $this->stdOut->writeln('Download finished');

        try {
            // Opening the phar checks its signature, so a corrupt download
            // never replaces the working one.
            $phar = new \Phar($tempFilename);
            unset($phar);
        } catch (\UnexpectedValueException $e) {
            @unlink($tempFilename);
            $this->stdErr->writeln(sprintf('<error>The download is corrupted (%s). Run self:update again.</error>', $e->getMessage()));
            return self::FAILURE;
        }

        @chmod($tempFilename, 0777 & ~umask());
        if (!rename($tempFilename, $localFilename)) {
            @unlink($tempFilename);
            $this->stdErr->writeln(sprintf('<error>Could not replace %s.</error>', $localFilename));
            return self::FAILURE;
        }
        $this->stdOut->writeln(sprintf('<info>Successfully updated to %s</info>', $release->tagName));

        // The running phar was replaced, so loading any more classes from it
        // would fail. Stop here instead of returning to the application.
        exit(self::SUCCESS);
    }
}

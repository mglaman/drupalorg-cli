<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Project;

use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Enum\ProjectCloneOutcome;
use mglaman\DrupalOrg\Result\Project\ProjectCloneResult;
use Symfony\Component\Process\Process;

/**
 * Installs a project into a Composer-managed site as a git checkout.
 *
 * `composer require --prefer-source` clones the project from
 * git.drupalcode.org, so issue:setup-remote and issue:checkout work inside its
 * directory. The option only applies when Composer installs a package, so a
 * project already present as a downloaded copy has to be reinstalled.
 */
class CloneProjectAction implements ActionInterface
{
    /**
     * @param \Closure(list<string>): Process $runProcess
     *   Runs a command to completion and returns the finished process.
     */
    public function __construct(
        private readonly \Closure $runProcess,
    ) {
    }

    /**
     * @param bool $reinstall
     *   Replace a downloaded copy with a git checkout. Local changes in the
     *   project's directory are lost.
     */
    public function __invoke(string $machineName, string $siteDirectory, bool $reinstall = false): ProjectCloneResult
    {
        if (!is_file($siteDirectory . '/composer.json')) {
            throw new \RuntimeException(sprintf(
                'No composer.json in %s. Run this from the root of a Composer-managed Drupal site.',
                $siteDirectory
            ));
        }

        $packageName = 'drupal/' . $machineName;
        $path = $this->installedPath($packageName, $siteDirectory);

        if ($path !== null && self::isGitCheckout($path)) {
            return new ProjectCloneResult($packageName, $path, ProjectCloneOutcome::AlreadyCloned);
        }

        if ($path !== null && !$reinstall) {
            throw new \RuntimeException(sprintf(
                '%1$s is installed at %2$s as a downloaded copy, not a git checkout. '
                . 'Run "composer reinstall %1$s --prefer-source", or run this command again with --reinstall. '
                . 'Reinstalling replaces the directory, so local changes in it are lost.',
                $packageName,
                $path
            ));
        }

        $this->composer([$path === null ? 'require' : 'reinstall', $packageName, '--prefer-source'], $siteDirectory);

        $installedPath = $this->installedPath($packageName, $siteDirectory);
        if ($installedPath === null || !self::isGitCheckout($installedPath)) {
            throw new \RuntimeException(sprintf(
                'Composer installed %s, but not as a git checkout%s. A Composer plugin may have removed the .git directory.',
                $packageName,
                $installedPath === null ? '' : ' at ' . $installedPath
            ));
        }

        return new ProjectCloneResult(
            $packageName,
            $installedPath,
            $path === null ? ProjectCloneOutcome::Cloned : ProjectCloneOutcome::Reinstalled,
        );
    }

    /**
     * Where Composer installed the package, or null when it is not installed.
     */
    private function installedPath(string $packageName, string $siteDirectory): ?string
    {
        $process = ($this->runProcess)(self::composerCommand(['show', $packageName, '--path'], $siteDirectory));
        if (!$process->isSuccessful()) {
            return null;
        }
        // Composer prints "<package> <path>", and the path can contain spaces.
        // A plugin or a PHP notice can print lines before it.
        $prefix = $packageName . ' ';
        $lines = explode("\n", trim($process->getOutput()));
        foreach (array_reverse($lines) as $line) {
            $line = rtrim($line, "\r");
            if (str_starts_with($line, $prefix)) {
                $path = trim(substr($line, strlen($prefix)));
                return $path === '' ? null : $path;
            }
        }
        return null;
    }

    /**
     * In a git worktree or submodule, .git is a file instead of a directory.
     */
    private static function isGitCheckout(string $path): bool
    {
        return file_exists($path . '/.git');
    }

    /**
     * @param list<string> $arguments
     */
    private function composer(array $arguments, string $siteDirectory): void
    {
        $process = ($this->runProcess)(self::composerCommand($arguments, $siteDirectory));
        if (!$process->isSuccessful()) {
            $error = trim($process->getErrorOutput());
            throw new \RuntimeException(sprintf(
                '"composer %s" failed: %s',
                implode(' ', $arguments),
                $error !== '' ? $error : trim($process->getOutput())
            ));
        }
    }

    /**
     * @param list<string> $arguments
     * @return list<string>
     */
    private static function composerCommand(array $arguments, string $siteDirectory): array
    {
        return ['composer', ...$arguments, '--no-interaction', '--working-dir=' . $siteDirectory];
    }
}

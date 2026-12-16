<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\Project;

use mglaman\DrupalOrg\Action\Project\CloneProjectAction;
use mglaman\DrupalOrg\Enum\ProjectCloneOutcome;
use mglaman\DrupalOrg\Result\Project\ProjectCloneResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(CloneProjectAction::class)]
#[CoversClass(ProjectCloneResult::class)]
class CloneProjectActionTest extends TestCase
{
    private string $siteDirectory;

    private string $modulePath;

    /**
     * Composer commands the action ran, without the trailing global options.
     *
     * @var list<list<string>>
     */
    private array $commands = [];

    /**
     * What a Composer plugin or PHP notice prints before `show --path` output.
     */
    private string $showNoise = '';

    protected function setUp(): void
    {
        $this->siteDirectory = sys_get_temp_dir() . '/drupalorg-cli-site ' . uniqid();
        $this->modulePath = $this->siteDirectory . '/web/modules/contrib/token';
        mkdir($this->siteDirectory, 0777, true);
        file_put_contents($this->siteDirectory . '/composer.json', '{}');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->siteDirectory]))->mustRun();
    }

    /**
     * Fakes Composer: `show --path` reports the module once its directory
     * exists, and `require` or `reinstall` runs $install.
     *
     * @param \Closure(): void $install
     */
    private function action(\Closure $install, bool $installSucceeds = true): CloneProjectAction
    {
        return new CloneProjectAction(function (array $command) use ($install, $installSucceeds): Process {
            self::assertSame(['--no-interaction', '--working-dir=' . $this->siteDirectory], array_slice($command, -2));
            $arguments = array_slice($command, 1, -2);
            $this->commands[] = $arguments;

            $process = $this->createStub(Process::class);
            if ($arguments[0] === 'show') {
                $installed = is_dir($this->modulePath);
                $process->method('isSuccessful')->willReturn($installed);
                $process->method('getOutput')->willReturn($installed ? "{$this->showNoise}drupal/token {$this->modulePath}\n" : '');
                return $process;
            }
            if ($installSucceeds) {
                $install();
            }
            $process->method('isSuccessful')->willReturn($installSucceeds);
            $process->method('getErrorOutput')->willReturn($installSucceeds ? '' : 'Could not find package drupal/token.');
            return $process;
        });
    }

    private function cloneModule(): void
    {
        mkdir($this->modulePath . '/.git', 0777, true);
    }

    private function downloadModule(): void
    {
        mkdir($this->modulePath, 0777, true);
    }

    public function testRequiresFromSourceWhenNotInstalled(): void
    {
        $result = ($this->action($this->cloneModule(...)))('token', $this->siteDirectory);

        self::assertSame(ProjectCloneOutcome::Cloned, $result->outcome);
        self::assertSame('drupal/token', $result->packageName);
        self::assertSame($this->modulePath, $result->path);
        self::assertContains(['require', 'drupal/token', '--prefer-source'], $this->commands);
    }

    public function testExistingGitCheckoutIsLeftAlone(): void
    {
        $this->cloneModule();

        $result = ($this->action(static fn() => self::fail('Composer should not install anything.')))('token', $this->siteDirectory);

        self::assertSame(ProjectCloneOutcome::AlreadyCloned, $result->outcome);
        self::assertSame([['show', 'drupal/token', '--path']], $this->commands);
    }

    public function testWorktreeCheckoutIsLeftAlone(): void
    {
        mkdir($this->modulePath, 0777, true);
        file_put_contents($this->modulePath . '/.git', "gitdir: /elsewhere/.git/worktrees/token\n");

        $result = ($this->action(static fn() => self::fail('Composer should not install anything.')))('token', $this->siteDirectory, true);

        self::assertSame(ProjectCloneOutcome::AlreadyCloned, $result->outcome);
        self::assertSame([['show', 'drupal/token', '--path']], $this->commands);
    }

    public function testPathIsReadPastOtherComposerOutput(): void
    {
        $this->cloneModule();
        $this->showNoise = "Deprecated: Creation of dynamic property in vendor/plugin/Plugin.php on line 12\n";

        $result = ($this->action(static fn() => self::fail('Composer should not install anything.')))('token', $this->siteDirectory);

        self::assertSame(ProjectCloneOutcome::AlreadyCloned, $result->outcome);
        self::assertSame($this->modulePath, $result->path);
    }

    public function testDownloadedCopyIsRefusedWithoutReinstall(): void
    {
        $this->downloadModule();

        $this->expectExceptionMessage('Run "composer reinstall drupal/token --prefer-source", or run this command again with --reinstall.');
        ($this->action(static fn() => self::fail('Composer should not install anything.')))('token', $this->siteDirectory);
    }

    public function testDownloadedCopyIsReinstalledFromSource(): void
    {
        $this->downloadModule();

        $result = ($this->action(fn() => mkdir($this->modulePath . '/.git')))('token', $this->siteDirectory, true);

        self::assertSame(ProjectCloneOutcome::Reinstalled, $result->outcome);
        self::assertContains(['reinstall', 'drupal/token', '--prefer-source'], $this->commands);
    }

    public function testComposerFailureIsReported(): void
    {
        $this->expectExceptionMessage('"composer require drupal/token --prefer-source" failed: Could not find package drupal/token.');
        ($this->action($this->cloneModule(...), false))('token', $this->siteDirectory);
    }

    public function testInstallWithoutGitMetadataIsReported(): void
    {
        $this->expectExceptionMessage('Composer installed drupal/token, but not as a git checkout at ' . $this->modulePath . '.');
        ($this->action($this->downloadModule(...)))('token', $this->siteDirectory);
    }

    public function testRequiresAComposerSite(): void
    {
        unlink($this->siteDirectory . '/composer.json');

        $this->expectExceptionMessage('Run this from the root of a Composer-managed Drupal site.');
        ($this->action(static fn() => null))('token', $this->siteDirectory);
    }
}

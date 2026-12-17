<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Command\Skill;

use mglaman\DrupalOrgCli\Command\Skill\Install;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

#[CoversClass(Install::class)]
class InstallTest extends TestCase
{
    private string $previousDirectory;

    private string $projectDirectory;

    protected function setUp(): void
    {
        $this->previousDirectory = (string) getcwd();
        $this->projectDirectory = sys_get_temp_dir() . '/drupalorg-cli-skill-install-' . uniqid();
        mkdir($this->projectDirectory);
        chdir($this->projectDirectory);
    }

    protected function tearDown(): void
    {
        chdir($this->previousDirectory);
        (new Process(['rm', '-rf', $this->projectDirectory]))->mustRun();
    }

    public function testClassExists(): void
    {
        $command = new Install();
        self::assertInstanceOf(Install::class, $command);
        self::assertSame('skill:install', $command->getName());
    }

    public function testStillInstallsTheStubAndPointsToNpxSkills(): void
    {
        $tester = new CommandTester(new Install());
        $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertFileExists($this->projectDirectory . '/.claude/skills/drupalorg-cli/SKILL.md');
        self::assertStringContainsString('skill:install is deprecated', $tester->getErrorOutput());
        self::assertStringContainsString('npx skills add mglaman/drupalorg-cli', $tester->getErrorOutput());
    }
}

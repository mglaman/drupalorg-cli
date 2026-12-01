<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Command;

use mglaman\DrupalOrgCli\Application;
use mglaman\DrupalOrgCli\Command\SelfUpdate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SelfUpdate::class)]
class SelfUpdateTest extends TestCase
{
    public function testKeepsCommandNameAndAliases(): void
    {
        $command = (new Application())->find('self-update');

        self::assertInstanceOf(SelfUpdate::class, $command);
        self::assertSame('self:update', $command->getName());
        self::assertSame(['update', 'self-update'], $command->getAliases());
    }

    public function testRefusesToRunOutsideThePhar(): void
    {
        $tester = new CommandTester((new Application())->find('self:update'));

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('only works when running the phar', $tester->getDisplay());
    }
}

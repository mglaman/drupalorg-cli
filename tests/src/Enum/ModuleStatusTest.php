<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Enum;

use mglaman\DrupalOrg\Enum\ModuleDevelopmentStatus;
use mglaman\DrupalOrg\Enum\ModuleMaintenanceStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleMaintenanceStatus::class)]
#[CoversClass(ModuleDevelopmentStatus::class)]
class ModuleStatusTest extends TestCase
{
    public function testResolvesNamesCaseInsensitively(): void
    {
        self::assertSame('089406ad-304d-4737-80d1-2f08527ae49e', ModuleMaintenanceStatus::uuidFor('Actively Maintained'));
        self::assertSame('09a378d2-fd35-41f3-bff0-10d9801741a4', ModuleMaintenanceStatus::uuidFor('seeking co-maintainer(s)'));
        self::assertSame('f42e375f-de53-40fc-ad5e-25c422b05fa7', ModuleDevelopmentStatus::uuidFor('OBSOLETE'));
    }

    public function testIgnoresSurroundingWhitespace(): void
    {
        // MCP clients pass the names as given, such as " actively maintained".
        self::assertSame('089406ad-304d-4737-80d1-2f08527ae49e', ModuleMaintenanceStatus::uuidFor(' actively maintained '));
    }

    public function testPassesRawUuidsThrough(): void
    {
        self::assertSame('01beb22a-d9b2-4fa7-9497-e480a6706680', ModuleMaintenanceStatus::uuidFor('01beb22a-d9b2-4fa7-9497-e480a6706680'));
        // An id no case knows still filters, in case Drupal.org adds a term.
        self::assertSame('12345678-90ab-cdef-1234-567890abcdef', ModuleDevelopmentStatus::uuidFor('12345678-90AB-CDEF-1234-567890ABCDEF'));
    }

    public function testRejectsUnknownNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown status "abandoned". Expected one of: under active development, maintenance fixes only, no further development, obsolete.');
        ModuleDevelopmentStatus::uuidFor('abandoned');
    }
}

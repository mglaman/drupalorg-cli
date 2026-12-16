<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Entity;

use mglaman\DrupalOrg\Entity\ContributionRecord;
use mglaman\DrupalOrg\Entity\IssueContributor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContributionRecord::class)]
#[CoversClass(IssueContributor::class)]
class ContributionRecordTest extends TestCase
{
    private static function record(bool $draft = true, array $credit = []): ContributionRecord
    {
        $document = json_decode(ContributionRecordFixture::json($draft, $credit), false, 512, JSON_THROW_ON_ERROR);
        $record = ContributionRecord::fromJsonApi($document);
        self::assertNotNull($record);
        return $record;
    }

    public function testListsContributorsInRecordOrderWithoutSystemMessage(): void
    {
        $record = self::record();

        self::assertSame(11507727, $record->nid);
        self::assertTrue($record->draft);
        self::assertSame('https://new.drupal.org/node/11507727', $record->url());
        self::assertEquals([
            new IssueContributor('f0ns', true),
            new IssueContributor('kristen pol', true),
            new IssueContributor('vidit.anjaria', false),
        ], $record->contributors);
        self::assertSame(['f0ns', 'kristen pol'], $record->creditedNames());
    }

    public function testOnlyTrueCountsAsCredited(): void
    {
        self::assertSame(['kristen pol'], self::record(credit: ['f0ns' => null])->creditedNames());
    }

    public function testSavedRecordIsNotADraft(): void
    {
        self::assertFalse(self::record(draft: false)->draft);
    }

    public function testReturnsNullWithoutARecord(): void
    {
        self::assertNull(ContributionRecord::fromJsonApi((object) ['data' => []]));
    }
}

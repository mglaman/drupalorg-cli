<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\SelfUpdate;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\SelfUpdate\FindPharReleaseAction;
use mglaman\DrupalOrg\Result\SelfUpdate\PharRelease;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FindPharReleaseAction::class)]
#[CoversClass(PharRelease::class)]
class FindPharReleaseActionTest extends TestCase
{
    /**
     * Releases as GitHub lists them, newest first.
     *
     * @return list<array<string, mixed>>
     */
    private static function releases(): array
    {
        return [
            self::release('2.0.0-beta1', prerelease: true),
            self::release('1.3.0', withPhar: false),
            self::release('not-a-version'),
            self::release('1.2.0'),
            self::release('0.16.0'),
            self::release('1.10.0-rc1'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function release(string $tag, bool $prerelease = false, bool $withPhar = true): array
    {
        $assets = [[
            'name' => 'checksums.txt',
            'browser_download_url' => "https://github.com/mglaman/drupalorg-cli/releases/download/$tag/checksums.txt",
        ]];
        if ($withPhar) {
            $assets[] = [
                'name' => 'drupalorg.phar',
                'browser_download_url' => "https://github.com/mglaman/drupalorg-cli/releases/download/$tag/drupalorg.phar",
            ];
        }
        return ['tag_name' => $tag, 'prerelease' => $prerelease, 'draft' => false, 'assets' => $assets];
    }

    /**
     * @param list<array<string, mixed>> $releases
     * @param array<int, array<string, mixed>> $history
     */
    private static function action(array $releases, array &$history = []): FindPharReleaseAction
    {
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode($releases, JSON_THROW_ON_ERROR)),
        ]));
        $stack->push(Middleware::history($history));
        return new FindPharReleaseAction(new Client(['handler' => $stack]));
    }

    public function testReturnsNewestStableReleaseWithPhar(): void
    {
        $history = [];
        $release = self::action(self::releases(), $history)();

        self::assertNotNull($release);
        self::assertSame('1.2.0', $release->tagName);
        self::assertSame('1.2.0.0', $release->version);
        self::assertSame('https://github.com/mglaman/drupalorg-cli/releases/download/1.2.0/drupalorg.phar', $release->downloadUrl);
        self::assertSame(
            'https://api.github.com/repos/mglaman/drupalorg-cli/releases?per_page=100',
            (string) $history[0]['request']->getUri()
        );
    }

    public function testPreviewIncludesPrereleases(): void
    {
        $release = self::action(self::releases())(includePrereleases: true);

        self::assertNotNull($release);
        self::assertSame('2.0.0-beta1', $release->tagName);
    }

    public function testConstraintsLimitTheRelease(): void
    {
        $release = self::action(self::releases())(constraints: ['^0']);

        self::assertNotNull($release);
        self::assertSame('0.16.0', $release->tagName);
    }

    public function testAllConstraintsMustMatch(): void
    {
        $release = self::action(self::releases())(includePrereleases: true, constraints: ['^1', '<1.2']);

        self::assertNull($release);
    }

    public function testDraftsAreSkipped(): void
    {
        $draft = self::release('3.0.0');
        $draft['draft'] = true;
        $release = self::action([$draft, self::release('1.2.0')])();

        self::assertNotNull($release);
        self::assertSame('1.2.0', $release->tagName);
    }

    public function testReturnsNullWithoutAMatchingRelease(): void
    {
        self::assertNull(self::action([self::release('1.3.0', withPhar: false)])());
    }
}

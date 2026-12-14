<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\Project;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\Project\GetModuleAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Result\Project\ModuleReleaseItem;
use mglaman\DrupalOrg\Result\Project\ModuleResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(GetModuleAction::class)]
#[CoversClass(ModuleResult::class)]
#[CoversClass(ModuleReleaseItem::class)]
class GetModuleActionTest extends TestCase
{
    /**
     * @var array<int, array{request: RequestInterface}>
     */
    private array $history = [];

    /**
     * Answers each request by host, whichever order they are sent in.
     */
    private function client(string $jsonApiBody, string $releaseHistoryBody): Client
    {
        $route = static fn(RequestInterface $request) => $request->getUri()->getHost() === 'updates.drupal.org'
            ? new Response(200, ['Content-Type' => 'application/xml'], $releaseHistoryBody)
            : new Response(200, ['Content-Type' => 'application/vnd.api+json'], $jsonApiBody);
        $stack = HandlerStack::create(new MockHandler([$route, $route]));
        $stack->push(Middleware::history($this->history));
        return new Client(false, $stack);
    }

    private static function moduleDocument(): string
    {
        $index = json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/project_modules_index.json'), true, 512, JSON_THROW_ON_ERROR);
        $index['data'] = [$index['data'][0]];
        unset($index['links'], $index['meta']);
        return json_encode($index, JSON_THROW_ON_ERROR);
    }

    private static function releaseHistory(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../fixtures/release_history.xml');
    }

    /**
     * @param ModuleReleaseItem[] $releases
     *
     * @return string[]
     */
    private static function versions(array $releases): array
    {
        return array_map(static fn(ModuleReleaseItem $release) => $release->version, $releases);
    }

    public function testCombinesProjectDataAndReleaseHistory(): void
    {
        $result = (new GetModuleAction($this->client(self::moduleDocument(), self::releaseHistory())))('pathauto');

        self::assertCount(2, $this->history);
        $uris = array_map(static fn(array $entry) => (string) $entry['request']->getUri(), $this->history);
        self::assertContains('https://updates.drupal.org/release-history/pathauto/current', $uris);
        $jsonApi = array_values(array_filter($uris, static fn(string $uri) => str_starts_with($uri, 'https://www.drupal.org/jsonapi/node/project_module?')));
        self::assertCount(1, $jsonApi);
        parse_str((string) parse_url($jsonApi[0], PHP_URL_QUERY), $query);
        self::assertSame(['field_project_machine_name' => 'pathauto'], $query['filter']);

        self::assertSame('pathauto', $result->module->machineName);
        self::assertSame('Actively maintained', $result->module->maintenanceStatus);
        self::assertSame('dave reid', $result->creator);
        self::assertSame(['8.x-1.', '2.0.'], $result->supportedBranches);
        // A branch's stable release wins over its newer dev snapshot, and a
        // pre-release stands in for a branch without a stable release.
        self::assertSame(['8.x-1.16', '2.0.0-beta1'], self::versions($result->supportedReleases));
        self::assertSame('composer require drupal/pathauto', $result->composerRequire());

        $stable = $result->supportedReleases[0];
        self::assertSame(1794138711, $stable->date);
        self::assertSame('^10.2 || ^11 || ^12', $stable->coreCompatibility);
        self::assertTrue($stable->securityCovered);
        self::assertTrue($stable->isStable());
        self::assertSame(['Bug fixes'], $stable->releaseTypes);
        self::assertSame('https://www.drupal.org/project/pathauto/releases/8.x-1.16', $stable->url);

        $beta = $result->supportedReleases[1];
        self::assertFalse($beta->securityCovered);
        self::assertFalse($beta->isStable());
        self::assertSame(['New features'], $beta->releaseTypes);
    }

    public function testJsonSerialize(): void
    {
        $result = (new GetModuleAction($this->client(self::moduleDocument(), self::releaseHistory())))('pathauto');
        $decoded = json_decode((string) json_encode($result), true);

        self::assertSame('pathauto', $decoded['module']['machine_name']);
        self::assertSame('composer require drupal/pathauto', $decoded['composer_require']);
        self::assertSame(['8.x-1.', '2.0.'], $decoded['supported_branches']);
        self::assertSame('8.x-1.16', $decoded['supported_releases'][0]['version']);
        self::assertTrue($decoded['supported_releases'][0]['stable']);
        self::assertArrayNotHasKey('recent_releases', $decoded);
    }

    public function testModuleWithoutReleaseHistory(): void
    {
        $document = json_decode(self::moduleDocument(), true, 512, JSON_THROW_ON_ERROR);
        $document['data'][0]['attributes']['field_project_has_releases'] = false;
        $noHistory = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<error>No release history was found for the requested project (pathauto).</error>';

        $result = (new GetModuleAction($this->client(json_encode($document, JSON_THROW_ON_ERROR), $noHistory)))('pathauto');

        self::assertNull($result->creator);
        self::assertSame([], $result->supportedBranches);
        self::assertSame([], $result->supportedReleases);
        self::assertNull($result->composerRequire());
    }

    public function testUnknownModule(): void
    {
        $action = new GetModuleAction($this->client('{"data": []}', self::releaseHistory()));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Module olivero was not found on Drupal.org.');
        $action('olivero');
    }

    public function testUnreadableReleaseHistory(): void
    {
        $action = new GetModuleAction($this->client(self::moduleDocument(), '<html>Bad gateway'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The release history for pathauto could not be read.');
        $action('pathauto');
    }

    public function testRejectsAnInvalidMachineNameWithoutRequests(): void
    {
        $action = new GetModuleAction($this->client('{}', ''));

        try {
            $action('../pathauto');
            self::fail('Expected an invalid machine name to be rejected.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Invalid module machine name: ../pathauto', $e->getMessage());
        }
        self::assertSame([], $this->history);
    }
}

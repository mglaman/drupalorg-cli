<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Action\Project;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use mglaman\DrupalOrg\Action\Project\SearchModulesAction;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Enum\ModuleMaintenanceStatus;
use mglaman\DrupalOrg\Enum\ModuleSearchSort;
use mglaman\DrupalOrg\Result\Project\ModuleItem;
use mglaman\DrupalOrg\Result\Project\ModuleSearchResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(SearchModulesAction::class)]
#[CoversClass(ModuleSearchResult::class)]
#[CoversClass(ModuleItem::class)]
class SearchModulesActionTest extends TestCase
{
    /**
     * @var array<int, array{request: RequestInterface}>
     */
    private array $history = [];

    private function client(Response ...$responses): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        return new Client(false, $stack);
    }

    private static function indexPage(): Response
    {
        return new Response(200, ['Content-Type' => 'application/vnd.api+json'], (string) file_get_contents(__DIR__ . '/../../../fixtures/project_modules_index.json'));
    }

    private static function lastPage(): Response
    {
        return new Response(200, [], json_encode(['data' => [], 'meta' => ['count' => 287], 'links' => []], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function sentQuery(int $index): array
    {
        self::assertArrayHasKey($index, $this->history, sprintf('Expected request %d to have been sent.', $index));
        parse_str($this->history[$index]['request']->getUri()->getQuery(), $query);
        return $query;
    }

    public function testSearchesTheProjectBrowserIndexWithDefaultFilters(): void
    {
        $action = new SearchModulesAction($this->client(self::indexPage(), self::lastPage()));
        $result = $action('  url alias  ');

        $request = $this->history[0]['request'];
        self::assertSame('https://www.drupal.org/jsonapi/index/project_modules', (string) $request->getUri()->withQuery(''));
        self::assertSame('application/vnd.api+json', $request->getHeaderLine('Accept'));

        $query = $this->sentQuery(0);
        self::assertSame('url alias', $query['filter']['fulltext']);
        self::assertSame('project_module', $query['filter']['type']);
        self::assertSame('full', $query['filter']['project_type']);
        self::assertSame(['path' => 'security_coverage', 'operator' => 'NOT IN', 'value' => ['revoked']], $query['filter']['n_security_coverage']);
        self::assertArrayNotHasKey('security_coverage', $query['filter']);
        // The stored maximum is exclusive, so supporting Drupal 10 means > 10000000.
        self::assertSame(['path' => 'core_semver_maximum', 'operator' => '>', 'value' => '10000000'], $query['filter']['core']);
        self::assertSame([
            ModuleMaintenanceStatus::Unsupported->uuid(),
            ModuleMaintenanceStatus::SeekingNewMaintainer->uuid(),
        ], $query['filter']['n_maintenance_status_uuid']['value']);
        self::assertSame('NOT IN', $query['filter']['n_development_status_uuid']['operator']);
        self::assertSame(['f42e375f-de53-40fc-ad5e-25c422b05fa7'], $query['filter']['n_development_status_uuid']['value']);
        self::assertArrayNotHasKey('sort', $query);
        // The limit plus a buffer for modules dropped for having no releases.
        self::assertSame('30', $query['page']['limit']);

        // Too few released modules on the first page, so the next one is read.
        self::assertCount(2, $this->history);
        self::assertSame(
            'https://www.drupal.org/jsonapi/index/project_modules?page%5Blimit%5D=16&page%5Boffset%5D=16',
            (string) $this->history[1]['request']->getUri()
        );

        self::assertSame('url alias', $result->query);
        self::assertSame(287, $result->total);
        self::assertFalse($result->includeUnreleased);
        self::assertFalse($result->totalCountsShownModules());
        self::assertSame(10, $result->minCore);
        self::assertSame('relevance', $result->sort);
        self::assertSame(['pathauto'], array_map(static fn(ModuleItem $module) => $module->machineName, $result->modules));
    }

    public function testExplicitFiltersReplaceTheDefaults(): void
    {
        $action = new SearchModulesAction($this->client(self::indexPage()));
        $result = $action(
            keywords: 'path',
            limit: 2,
            sort: ModuleSearchSort::Usage,
            minCore: 0,
            securityCovered: true,
            maintenanceStatuses: [ModuleMaintenanceStatus::ActivelyMaintained->uuid()],
            developmentStatuses: ['e767288c-9800-4fb4-aeb8-8c311533838a'],
            includeUnreleased: true,
        );

        $query = $this->sentQuery(0);
        self::assertSame(['path' => 'security_coverage', 'operator' => 'IN', 'value' => ['covered']], $query['filter']['security_coverage']);
        self::assertArrayNotHasKey('core', $query['filter']);
        self::assertSame('IN', $query['filter']['maintenance_status_uuid']['operator']);
        self::assertSame([ModuleMaintenanceStatus::ActivelyMaintained->uuid()], $query['filter']['maintenance_status_uuid']['value']);
        self::assertArrayNotHasKey('n_maintenance_status_uuid', $query['filter']);
        self::assertSame(['e767288c-9800-4fb4-aeb8-8c311533838a'], $query['filter']['development_status_uuid']['value']);
        self::assertArrayNotHasKey('n_development_status_uuid', $query['filter']);
        self::assertSame('-active_installs_total', $query['sort']);
        self::assertSame('2', $query['page']['limit']);

        // Both modules fill the limit, so no further page is read.
        self::assertCount(1, $this->history);
        self::assertSame(['pathauto', 'path_sandbox'], array_map(static fn(ModuleItem $module) => $module->machineName, $result->modules));
        self::assertSame(0, $result->minCore);
        self::assertSame('usage', $result->sort);
    }

    public function testIncludeFlagsDropTheDefaultExclusions(): void
    {
        $action = new SearchModulesAction($this->client(self::indexPage()));
        $action('path', limit: 1, includeUnmaintained: true, includeObsolete: true);

        $query = $this->sentQuery(0);
        self::assertArrayNotHasKey('n_maintenance_status_uuid', $query['filter']);
        self::assertArrayNotHasKey('maintenance_status_uuid', $query['filter']);
        self::assertArrayNotHasKey('n_development_status_uuid', $query['filter']);
        self::assertArrayNotHasKey('development_status_uuid', $query['filter']);
        self::assertCount(1, $this->history);
    }

    public function testParsesModuleResources(): void
    {
        $action = new SearchModulesAction($this->client(self::indexPage()));
        $result = $action('path', limit: 2, includeUnreleased: true);

        // Nothing was dropped, so the index total counts what is shown.
        self::assertTrue($result->totalCountsShownModules());
        $pathauto = $result->modules[0];
        self::assertSame(17345, $pathauto->nid);
        self::assertSame('Pathauto', $pathauto->title);
        self::assertSame('drupal/pathauto', $pathauto->composerPackage);
        self::assertSame(381494, $pathauto->activeInstalls);
        self::assertSame(['8.x-1.x' => 381494], $pathauto->activeInstallsByBranch);
        self::assertSame('covered', $pathauto->securityCoverage);
        self::assertSame(8, $pathauto->coreMinimum);
        self::assertSame(12, $pathauto->coreMaximum);
        self::assertSame('8-12', $pathauto->coreRange());
        self::assertTrue($pathauto->hasReleases);
        self::assertSame('Actively maintained', $pathauto->maintenanceStatus);
        self::assertSame('Under active development', $pathauto->developmentStatus);
        self::assertSame(['Automation', 'Search engine optimization (SEO)'], $pathauto->categories);
        self::assertSame(
            'The Pathauto module automatically generates URL/path aliases like /category/my-node-title. Token Ctools & friends',
            $pathauto->description
        );
        self::assertSame('https://www.drupal.org/project/pathauto', $pathauto->url);

        $sandbox = $result->modules[1];
        self::assertSame('drupal/path_sandbox', $sandbox->composerPackage);
        self::assertNull($sandbox->activeInstalls);
        self::assertSame([], $sandbox->activeInstallsByBranch);
        self::assertNull($sandbox->coreRange());
        self::assertFalse($sandbox->hasReleases);
        self::assertNull($sandbox->maintenanceStatus);
        self::assertSame([], $sandbox->categories);
        self::assertSame('Just an idea.', $sandbox->description);
    }

    public function testJsonSerialize(): void
    {
        $action = new SearchModulesAction($this->client(self::indexPage()));
        $decoded = json_decode((string) json_encode($action('path', limit: 1)), true);

        self::assertSame('path', $decoded['query']);
        self::assertSame(287, $decoded['total']);
        self::assertFalse($decoded['include_unreleased']);
        self::assertSame('pathauto', $decoded['modules'][0]['machine_name']);
        self::assertSame('8-12', $decoded['modules'][0]['core_range']);
        self::assertSame(['Automation', 'Search engine optimization (SEO)'], $decoded['modules'][0]['categories']);
    }

    public function testRejectsEmptyKeywords(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SearchModulesAction($this->client()))('   ');
    }

    public function testRejectsALimitOutOfRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SearchModulesAction($this->client()))('path', limit: 0);
    }

    public function testKeepsFetchedPagesWhenTheNextLinkLeavesTheJsonApi(): void
    {
        $page = json_decode((string) self::indexPage()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $page['links']['next']['href'] = 'https://example.com/jsonapi/index/project_modules?page%5Boffset%5D=16';
        $action = new SearchModulesAction($this->client(new Response(200, [], json_encode($page, JSON_THROW_ON_ERROR))));

        $result = $action('url alias');

        // Too few released modules to fill the limit, but the next link is not
        // followed: no second request is sent.
        self::assertCount(1, $this->history);
        self::assertSame(['pathauto'], array_map(static fn(ModuleItem $module) => $module->machineName, $result->modules));
    }
}

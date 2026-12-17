<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Project;

use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Enum\ModuleDevelopmentStatus;
use mglaman\DrupalOrg\Enum\ModuleMaintenanceStatus;
use mglaman\DrupalOrg\Enum\ModuleSearchSort;
use mglaman\DrupalOrg\Result\Project\ModuleItem;
use mglaman\DrupalOrg\Result\Project\ModuleSearchResult;

/**
 * Searches contributed modules by keyword, the way core's Project Browser does.
 *
 * The project_modules index is Solr-backed, so results are ranked by keyword
 * relevance. It is not a semantic search: a sentence matches worse than a few
 * meaningful terms.
 */
class SearchModulesAction implements ActionInterface
{
    public const DEFAULT_LIMIT = 15;
    public const MAX_LIMIT = 100;
    public const DEFAULT_MIN_CORE = 10;

    /**
     * Drupal.org encodes core versions as MAJOR * 1000000 + MINOR * 1000.
     */
    private const CORE_MAJOR = 1000000;

    /**
     * The index cannot filter on field_project_has_releases, so modules without
     * releases are dropped here. Fetching this many extra keeps the first page
     * likely to fill the limit anyway.
     */
    private const RELEASE_BUFFER = 15;

    /**
     * The most results Drupal.org's JSON:API returns per page.
     */
    private const PAGE_SIZE = 50;

    /**
     * Stops paging through a query whose matches mostly lack releases.
     */
    private const MAX_PAGES = 5;

    private const MODULE_FIELDS = [
        'title',
        'body',
        'drupal_internal__nid',
        'field_project_machine_name',
        'field_composer_namespace',
        'field_active_installs',
        'field_active_installs_total',
        'field_security_advisory_coverage',
        'field_project_has_releases',
        'field_core_semver_minimum',
        'field_core_semver_maximum',
        'field_maintenance_status',
        'field_development_status',
        'field_module_categories',
    ];

    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @param int $minCore
     *   Only modules with a release for this Drupal core major version or a
     *   newer one; 0 for any.
     * @param string[]|null $maintenanceStatuses
     *   Maintenance status term UUIDs to keep. When null, modules that are
     *   unsupported or seeking a new maintainer are left out, unless
     *   $includeUnmaintained is set.
     * @param string[]|null $developmentStatuses
     *   Development status term UUIDs to keep. When null, obsolete modules are
     *   left out, unless $includeObsolete is set.
     *
     * @throws \InvalidArgumentException
     *   When the keywords are empty or the limit is out of range.
     */
    public function __invoke(
        string $keywords,
        int $limit = self::DEFAULT_LIMIT,
        ModuleSearchSort $sort = ModuleSearchSort::Relevance,
        int $minCore = self::DEFAULT_MIN_CORE,
        bool $securityCovered = false,
        ?array $maintenanceStatuses = null,
        ?array $developmentStatuses = null,
        bool $includeUnmaintained = false,
        bool $includeObsolete = false,
        bool $includeUnreleased = false,
    ): ModuleSearchResult {
        $keywords = trim($keywords);
        if ($keywords === '') {
            throw new \InvalidArgumentException('Search keywords are required.');
        }
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new \InvalidArgumentException(sprintf('The limit must be between 1 and %d.', self::MAX_LIMIT));
        }
        if ($minCore < 0) {
            throw new \InvalidArgumentException('The minimum core version cannot be negative.');
        }

        $filter = [
            'status' => 1,
            'type' => 'project_module',
            'project_type' => 'full',
            'fulltext' => $keywords,
            'n_security_coverage' => self::condition('security_coverage', 'NOT IN', ['revoked']),
        ];
        if ($securityCovered) {
            $filter['security_coverage'] = self::condition('security_coverage', 'IN', ['covered']);
        }
        if ($minCore > 0) {
            // The stored maximum is exclusive: support for ^10 is stored as
            // 11000000, so a module that stops at Drupal 9 stores 10000000.
            $filter['core'] = [
                'path' => 'core_semver_maximum',
                'operator' => '>',
                'value' => $minCore * self::CORE_MAJOR,
            ];
        }
        if ($maintenanceStatuses !== null && $maintenanceStatuses !== []) {
            $filter['maintenance_status_uuid'] = self::condition('maintenance_status_uuid', 'IN', $maintenanceStatuses);
        } elseif (!$includeUnmaintained) {
            $filter['n_maintenance_status_uuid'] = self::condition('maintenance_status_uuid', 'NOT IN', [
                ModuleMaintenanceStatus::Unsupported->uuid(),
                ModuleMaintenanceStatus::SeekingNewMaintainer->uuid(),
            ]);
        }
        if ($developmentStatuses !== null && $developmentStatuses !== []) {
            $filter['development_status_uuid'] = self::condition('development_status_uuid', 'IN', $developmentStatuses);
        } elseif (!$includeObsolete) {
            $filter['n_development_status_uuid'] = self::condition('development_status_uuid', 'NOT IN', [
                ModuleDevelopmentStatus::Obsolete->uuid(),
            ]);
        }

        $query = [
            'filter' => $filter,
            'include' => 'field_maintenance_status,field_development_status,field_module_categories',
            'fields' => [
                'node--project_module' => implode(',', self::MODULE_FIELDS),
                'taxonomy_term--maintenance_status' => 'name',
                'taxonomy_term--development_status' => 'name',
                'taxonomy_term--module_categories' => 'name',
            ],
            'page' => [
                'limit' => min($includeUnreleased ? $limit : $limit + self::RELEASE_BUFFER, self::PAGE_SIZE),
            ],
        ];
        $sortParameter = $sort->sortParameter();
        if ($sortParameter !== null) {
            $query['sort'] = $sortParameter;
        }

        // Pages are fetched one after another: each depends on the last one's
        // next link, and it keeps the load on Drupal.org's search server low.
        $document = $this->client->getJsonApi('index/project_modules', $query);
        $total = (int) ($document->meta->count ?? 0);
        $modules = [];
        for ($page = 1;; $page++) {
            $termNames = ModuleItem::includedTermNames($document);
            foreach ((array) ($document->data ?? []) as $resource) {
                $module = ModuleItem::fromJsonApi($resource, $termNames);
                if ($includeUnreleased || $module->hasReleases) {
                    $modules[] = $module;
                }
            }
            $next = $document->links->next->href ?? null;
            if (count($modules) >= $limit || !is_string($next) || $page >= self::MAX_PAGES) {
                break;
            }
            try {
                $document = $this->client->getJsonApi($next);
            } catch (\InvalidArgumentException) {
                // The next link points outside Drupal.org's JSON:API, so the
                // client refuses it. Keep the pages already fetched.
                break;
            }
        }

        return new ModuleSearchResult(
            query: $keywords,
            total: $total,
            minCore: $minCore,
            sort: $sort->value,
            includeUnreleased: $includeUnreleased,
            modules: array_slice($modules, 0, $limit),
        );
    }

    /**
     * Builds a multi-value JSON:API filter condition.
     *
     * @param string[] $values
     *
     * @return array{path: string, operator: string, value: string[]}
     */
    private static function condition(string $path, string $operator, array $values): array
    {
        return [
            'path' => $path,
            'operator' => $operator,
            'value' => array_values($values),
        ];
    }
}

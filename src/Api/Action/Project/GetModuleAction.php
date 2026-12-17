<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\Project;

use GuzzleHttp\Promise\Utils;
use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Client;
use mglaman\DrupalOrg\Result\Project\ModuleItem;
use mglaman\DrupalOrg\Result\Project\ModuleReleaseItem;
use mglaman\DrupalOrg\Result\Project\ModuleResult;

/**
 * Describes one contributed module: its project data and its releases.
 *
 * The project data comes from Drupal.org's JSON:API and the releases from the
 * updates.drupal.org release history, which also names the supported branches
 * and each release's core compatibility.
 */
class GetModuleAction implements ActionInterface
{
    private const DUBLIN_CORE = 'http://purl.org/dc/elements/1.1/';

    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @throws \InvalidArgumentException
     *   When the machine name is not one Drupal.org would accept.
     * @throws \RuntimeException
     *   When no module has the machine name, or its release history is not XML.
     */
    public function __invoke(string $machineName): ModuleResult
    {
        if (preg_match('/^[a-z0-9_]+$/', $machineName) !== 1) {
            throw new \InvalidArgumentException(sprintf('Invalid module machine name: %s', $machineName));
        }

        // The two requests do not depend on each other, so send them together.
        [$document, $releaseHistory] = Utils::unwrap([
            $this->client->getJsonApiAsync('node/project_module', [
                'filter' => ['field_project_machine_name' => $machineName],
                'include' => 'field_maintenance_status,field_development_status,field_module_categories',
            ]),
            $this->client->getReleaseHistoryAsync($machineName),
        ]);
        assert($document instanceof \stdClass && is_string($releaseHistory));

        $resource = ((array) ($document->data ?? []))[0] ?? null;
        if (!$resource instanceof \stdClass) {
            throw new \RuntimeException(sprintf(
                'Module %s was not found on Drupal.org. Themes, distributions and sandboxes are not modules.',
                $machineName
            ));
        }
        $module = ModuleItem::fromJsonApi($resource, ModuleItem::includedTermNames($document));

        $history = new \DOMDocument();
        if ($releaseHistory === '' || !$history->loadXML($releaseHistory, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new \RuntimeException(sprintf('The release history for %s could not be read.', $machineName));
        }
        $root = $history->documentElement;
        // A project without releases answers with an <error> root instead.
        if ($root === null || $root->localName !== 'project') {
            return new ModuleResult(
                module: $module,
                creator: null,
                supportedBranches: [],
                supportedReleases: [],
            );
        }

        $releases = [];
        foreach ($root->getElementsByTagName('release') as $release) {
            if (self::childText($release, 'status') === 'published') {
                $releases[] = ModuleReleaseItem::fromXml($release);
            }
        }
        $supportedBranches = array_values(array_filter(
            array_map('trim', explode(',', self::childText($root, 'supported_branches') ?? '')),
            static fn(string $branch) => $branch !== ''
        ));
        $creator = $root->getElementsByTagNameNS(self::DUBLIN_CORE, 'creator')->item(0);

        return new ModuleResult(
            module: $module,
            creator: $creator === null ? null : trim($creator->textContent),
            supportedBranches: $supportedBranches,
            supportedReleases: self::supportedReleases($releases, $supportedBranches),
        );
    }

    /**
     * Picks the newest release of each supported branch.
     *
     * A stable release wins over a pre-release, and a pre-release over a dev
     * snapshot. A branch with no releases at all is left out.
     *
     * @param ModuleReleaseItem[] $releases
     *   Newest first, as the release history lists them.
     * @param string[] $branches
     *
     * @return ModuleReleaseItem[]
     */
    private static function supportedReleases(array $releases, array $branches): array
    {
        $picked = [];
        foreach ($branches as $branch) {
            $best = null;
            $bestRank = PHP_INT_MAX;
            foreach ($releases as $release) {
                if (!str_starts_with($release->version, $branch)) {
                    continue;
                }
                $rank = match (true) {
                    $release->isStable() => 0,
                    !str_ends_with($release->version, '-dev') => 1,
                    default => 2,
                };
                if ($rank < $bestRank) {
                    $best = $release;
                    $bestRank = $rank;
                }
            }
            if ($best !== null) {
                $picked[] = $best;
            }
        }
        return $picked;
    }

    private static function childText(\DOMElement $parent, string $name): ?string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $name && $child->namespaceURI === null) {
                $text = trim($child->textContent);
                return $text === '' ? null : $text;
            }
        }
        return null;
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Action\SelfUpdate;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use GuzzleHttp\ClientInterface;
use mglaman\DrupalOrg\Action\ActionInterface;
use mglaman\DrupalOrg\Result\SelfUpdate\PharRelease;

/**
 * Finds the newest GitHub release of this CLI that ships a phar.
 */
class FindPharReleaseAction implements ActionInterface
{
    public const REPOSITORY = 'mglaman/drupalorg-cli';

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly string $repository = self::REPOSITORY,
    ) {
    }

    /**
     * @param bool $includePrereleases
     *   Whether alpha, beta, and RC releases can be returned.
     * @param list<string> $constraints
     *   Composer version constraints the release must satisfy, such as "^1".
     */
    public function __invoke(bool $includePrereleases = false, array $constraints = []): ?PharRelease
    {
        $parser = new VersionParser();
        $candidates = [];
        foreach ($this->fetchReleases() as $release) {
            $tagName = $release['tag_name'] ?? null;
            if (!is_string($tagName) || ($release['draft'] ?? false) === true) {
                continue;
            }
            try {
                $version = $parser->normalize($tagName);
            } catch (\UnexpectedValueException) {
                // Tags that are not versions cannot be compared.
                continue;
            }
            if (!$includePrereleases && (($release['prerelease'] ?? false) === true || VersionParser::parseStability($version) !== 'stable')) {
                continue;
            }
            foreach ($constraints as $constraint) {
                if (!Semver::satisfies($version, $constraint)) {
                    continue 2;
                }
            }
            $downloadUrl = self::pharDownloadUrl($release['assets'] ?? []);
            if ($downloadUrl === null) {
                continue;
            }
            $candidates[$version] = new PharRelease($version, $tagName, $downloadUrl);
        }

        if ($candidates === []) {
            return null;
        }
        $newest = Semver::rsort(array_keys($candidates))[0];
        return $candidates[$newest];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchReleases(): array
    {
        $response = $this->httpClient->request('GET', "https://api.github.com/repos/{$this->repository}/releases?per_page=100", [
            'headers' => [
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'drupalorg-cli self-update',
            ],
        ]);
        $releases = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($releases) || !array_is_list($releases)) {
            throw new \RuntimeException("Unexpected response listing releases of {$this->repository}.");
        }
        return array_values(array_filter($releases, 'is_array'));
    }

    private static function pharDownloadUrl(mixed $assets): ?string
    {
        if (!is_array($assets)) {
            return null;
        }
        foreach ($assets as $asset) {
            if (!is_array($asset) || !is_string($asset['name'] ?? null) || !is_string($asset['browser_download_url'] ?? null)) {
                continue;
            }
            if (str_ends_with($asset['name'], '.phar')) {
                return $asset['browser_download_url'];
            }
        }
        return null;
    }
}

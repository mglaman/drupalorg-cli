<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Project;

/**
 * One release from a project's updates.drupal.org release history.
 */
class ModuleReleaseItem implements \JsonSerializable
{
    /**
     * @param int|null $date
     *   The release's Unix timestamp.
     * @param string|null $coreCompatibility
     *   A Composer constraint on drupal/core, such as "^10.3 || ^11".
     * @param string[] $releaseTypes
     *   Such as "Bug fixes", "New features" or "Security update".
     */
    public function __construct(
        public readonly string $version,
        public readonly ?int $date,
        public readonly ?string $coreCompatibility,
        public readonly bool $securityCovered,
        public readonly array $releaseTypes,
        public readonly string $url,
    ) {
    }

    public static function fromXml(\DOMElement $release): self
    {
        $date = self::childText($release, 'date');
        $security = $release->getElementsByTagName('security')->item(0);

        $releaseTypes = [];
        foreach ($release->getElementsByTagName('term') as $term) {
            if (self::childText($term, 'name') === 'Release type') {
                $releaseTypes[] = (string) self::childText($term, 'value');
            }
        }

        return new self(
            version: (string) self::childText($release, 'version'),
            date: $date !== null && ctype_digit($date) ? (int) $date : null,
            coreCompatibility: self::childText($release, 'core_compatibility'),
            securityCovered: $security instanceof \DOMElement && $security->getAttribute('covered') === '1',
            releaseTypes: $releaseTypes,
            url: (string) self::childText($release, 'release_link'),
        );
    }

    /**
     * Whether the release is a stable one, not a dev snapshot or pre-release.
     */
    public function isStable(): bool
    {
        return preg_match('/-(dev|alpha|beta|rc)/i', $this->version) !== 1;
    }

    /**
     * Reads a direct child element's text, or null when it is absent or empty.
     */
    private static function childText(\DOMElement $parent, string $name): ?string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $name) {
                $text = trim($child->textContent);
                return $text === '' ? null : $text;
            }
        }
        return null;
    }

    public function jsonSerialize(): mixed
    {
        return [
            'version' => $this->version,
            'date' => $this->date,
            'core_compatibility' => $this->coreCompatibility,
            'security_covered' => $this->securityCovered,
            'stable' => $this->isStable(),
            'release_types' => $this->releaseTypes,
            'url' => $this->url,
        ];
    }
}

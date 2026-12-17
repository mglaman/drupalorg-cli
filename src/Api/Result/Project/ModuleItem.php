<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Project;

/**
 * A contributed module, as Drupal.org's JSON:API describes it.
 */
class ModuleItem implements \JsonSerializable
{
    /**
     * Drupal.org encodes core versions as MAJOR * 1000000 + MINOR * 1000.
     */
    private const CORE_MAJOR = 1000000;

    /**
     * @param array<string, int> $activeInstallsByBranch
     *   Keyed by release branch, such as "8.x-1.x" or "2.0.x".
     * @param string|null $securityCoverage
     *   One of "covered", "not-covered" or "revoked".
     * @param int|null $coreMinimum
     *   The oldest Drupal core major version any release supports.
     * @param int|null $coreMaximum
     *   The newest Drupal core major version any release supports.
     * @param string[] $categories
     * @param string $description
     *   The project page body as plain text.
     */
    public function __construct(
        public readonly int $nid,
        public readonly string $machineName,
        public readonly string $title,
        public readonly string $composerPackage,
        public readonly ?int $activeInstalls,
        public readonly array $activeInstallsByBranch,
        public readonly ?string $securityCoverage,
        public readonly ?int $coreMinimum,
        public readonly ?int $coreMaximum,
        public readonly bool $hasReleases,
        public readonly ?string $maintenanceStatus,
        public readonly ?string $developmentStatus,
        public readonly array $categories,
        public readonly string $description,
        public readonly string $url,
    ) {
    }

    /**
     * @param \stdClass $resource
     *   A node--project_module resource object.
     * @param array<string, string> $termNames
     *   Names of the document's included taxonomy terms, keyed by UUID.
     */
    public static function fromJsonApi(\stdClass $resource, array $termNames): self
    {
        $attributes = $resource->attributes ?? new \stdClass();
        $relationships = $resource->relationships ?? new \stdClass();
        $machineName = (string) ($attributes->field_project_machine_name ?? '');
        $composerPackage = $attributes->field_composer_namespace ?? null;
        $activeInstalls = $attributes->field_active_installs_total ?? null;

        return new self(
            nid: (int) ($attributes->drupal_internal__nid ?? 0),
            machineName: $machineName,
            title: (string) ($attributes->title ?? ''),
            composerPackage: is_string($composerPackage) && $composerPackage !== '' ? $composerPackage : 'drupal/' . $machineName,
            activeInstalls: is_int($activeInstalls) ? $activeInstalls : null,
            activeInstallsByBranch: self::installsByBranch($attributes->field_active_installs ?? null),
            securityCoverage: isset($attributes->field_security_advisory_coverage) ? (string) $attributes->field_security_advisory_coverage : null,
            coreMinimum: self::coreMajor($attributes->field_core_semver_minimum ?? null, false),
            coreMaximum: self::coreMajor($attributes->field_core_semver_maximum ?? null, true),
            hasReleases: (bool) ($attributes->field_project_has_releases ?? false),
            maintenanceStatus: self::termNames($relationships->field_maintenance_status ?? null, $termNames)[0] ?? null,
            developmentStatus: self::termNames($relationships->field_development_status ?? null, $termNames)[0] ?? null,
            categories: self::termNames($relationships->field_module_categories ?? null, $termNames),
            description: self::plainText($attributes->body ?? null),
            url: 'https://www.drupal.org/project/' . $machineName,
        );
    }

    /**
     * The supported Drupal core majors as a range, such as "10-11".
     */
    public function coreRange(): ?string
    {
        if ($this->coreMinimum === null || $this->coreMaximum === null) {
            return null;
        }
        if ($this->coreMinimum === $this->coreMaximum) {
            return (string) $this->coreMinimum;
        }
        return "{$this->coreMinimum}-{$this->coreMaximum}";
    }

    /**
     * Names a JSON:API document's included taxonomy terms.
     *
     * @return array<string, string>
     *   Term names keyed by UUID, as fromJsonApi() takes them.
     */
    public static function includedTermNames(\stdClass $document): array
    {
        $names = [];
        foreach ((array) ($document->included ?? []) as $resource) {
            $type = (string) ($resource->type ?? '');
            $id = $resource->id ?? null;
            $name = $resource->attributes->name ?? null;
            if (str_starts_with($type, 'taxonomy_term--') && is_string($id) && is_string($name)) {
                $names[$id] = $name;
            }
        }
        return $names;
    }

    /**
     * Converts an encoded core version to its major version.
     *
     * The maximum is exclusive: a module whose newest release supports ^12
     * stores 13000000, so the last supported major is 12.
     */
    private static function coreMajor(mixed $value, bool $exclusive): ?int
    {
        if (!is_int($value) || $value <= 0) {
            return null;
        }
        if ($exclusive) {
            $value--;
        }
        return intdiv($value, self::CORE_MAJOR);
    }

    /**
     * @return array<string, int>
     */
    private static function installsByBranch(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!is_array($decoded)) {
            return [];
        }
        $installs = [];
        foreach ($decoded as $branch => $count) {
            if (is_int($count)) {
                $installs[(string) $branch] = $count;
            }
        }
        return $installs;
    }

    /**
     * Names the taxonomy terms a relationship points to.
     *
     * @param array<string, string> $termNames
     *
     * @return string[]
     */
    private static function termNames(mixed $relationship, array $termNames): array
    {
        $data = $relationship instanceof \stdClass ? ($relationship->data ?? null) : null;
        if ($data instanceof \stdClass) {
            $data = [$data];
        }
        if (!is_array($data)) {
            return [];
        }
        $names = [];
        foreach ($data as $reference) {
            $id = $reference->id ?? null;
            if (is_string($id) && isset($termNames[$id])) {
                $names[] = $termNames[$id];
            }
        }
        return $names;
    }

    private static function plainText(mixed $body): string
    {
        if (!$body instanceof \stdClass) {
            return '';
        }
        $html = (string) ($body->value ?? '');
        if ($html === '') {
            $html = (string) ($body->summary ?? '');
        }
        // Keep words in adjacent blocks apart before the tags go.
        $html = (string) preg_replace('#<(?:br|/?(?:p|div|li|ul|ol|dl|dt|dd|h[1-6]|table|tr|td|th|blockquote|pre))\b[^>]*>#i', ' ', $html);
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public function jsonSerialize(): mixed
    {
        return [
            'nid' => $this->nid,
            'machine_name' => $this->machineName,
            'title' => $this->title,
            'composer_package' => $this->composerPackage,
            'active_installs' => $this->activeInstalls,
            'active_installs_by_branch' => $this->activeInstallsByBranch,
            'security_coverage' => $this->securityCoverage,
            'core_minimum' => $this->coreMinimum,
            'core_maximum' => $this->coreMaximum,
            'core_range' => $this->coreRange(),
            'has_releases' => $this->hasReleases,
            'maintenance_status' => $this->maintenanceStatus,
            'development_status' => $this->developmentStatus,
            'categories' => $this->categories,
            'description' => $this->description,
            'url' => $this->url,
        ];
    }
}

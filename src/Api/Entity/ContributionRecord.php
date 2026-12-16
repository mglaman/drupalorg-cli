<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Entity;

/**
 * The Drupal.org contribution record that holds an issue's credit.
 */
final class ContributionRecord
{
    /**
     * @param list<IssueContributor> $contributors
     *   In the order the record lists them.
     */
    public function __construct(
        public readonly int $nid,
        public readonly bool $draft,
        public readonly array $contributors,
    ) {
    }

    /**
     * Reads the first record from a JSON:API document that includes
     * field_contributors and field_contributors.field_contributor_user.
     *
     * Returns null when the document has no record.
     */
    public static function fromJsonApi(\stdClass $document): ?self
    {
        $record = ((array) ($document->data ?? []))[0] ?? null;
        if (!$record instanceof \stdClass) {
            return null;
        }

        $paragraphs = [];
        $userNames = [];
        foreach ((array) ($document->included ?? []) as $resource) {
            if (!$resource instanceof \stdClass || !is_string($resource->id ?? null)) {
                continue;
            }
            if (($resource->type ?? null) === 'paragraph--contributor') {
                $paragraphs[$resource->id] = $resource;
            } elseif (($resource->type ?? null) === 'user--user' && is_string($resource->attributes->name ?? null)) {
                $userNames[$resource->id] = $resource->attributes->name;
            }
        }

        $contributors = [];
        foreach ((array) ($record->relationships->field_contributors->data ?? []) as $reference) {
            $paragraph = $paragraphs[$reference->id ?? ''] ?? null;
            $userId = $paragraph->relationships->field_contributor_user->data->id ?? null;
            $name = is_string($userId) ? ($userNames[$userId] ?? null) : null;
            if ($name === null || $name === 'System Message') {
                continue;
            }
            $contributors[] = new IssueContributor(
                name: $name,
                credited: ($paragraph->attributes->field_credit_this_contributor ?? null) === true,
            );
        }

        return new self(
            nid: (int) ($record->attributes->drupal_internal__nid ?? 0),
            draft: ($record->attributes->field_draft ?? false) === true,
            contributors: $contributors,
        );
    }

    public function url(): string
    {
        return 'https://new.drupal.org/node/' . $this->nid;
    }

    /**
     * @return list<string>
     */
    public function creditedNames(): array
    {
        return array_values(array_map(
            static fn(IssueContributor $contributor) => $contributor->name,
            array_filter($this->contributors, static fn(IssueContributor $contributor) => $contributor->credited),
        ));
    }
}

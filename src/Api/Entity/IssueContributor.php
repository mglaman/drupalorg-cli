<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Entity;

/**
 * A person listed on an issue's contribution record.
 */
final class IssueContributor implements \JsonSerializable
{
    public function __construct(
        public readonly string $name,
        public readonly bool $credited,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'name' => $this->name,
            'credited' => $this->credited,
        ];
    }
}

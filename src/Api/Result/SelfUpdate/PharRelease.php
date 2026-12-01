<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\SelfUpdate;

/**
 * A GitHub release that ships a phar.
 */
final class PharRelease implements \JsonSerializable
{
    public function __construct(
        public readonly string $version,
        public readonly string $tagName,
        public readonly string $downloadUrl,
    ) {
    }

    public function jsonSerialize(): mixed
    {
        return [
            'version' => $this->version,
            'tag_name' => $this->tagName,
            'download_url' => $this->downloadUrl,
        ];
    }
}

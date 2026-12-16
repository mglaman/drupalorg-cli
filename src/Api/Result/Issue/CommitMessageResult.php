<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Result\Issue;

use mglaman\DrupalOrg\Result\ResultInterface;

class CommitMessageResult implements ResultInterface
{
    /**
     * @param list<string> $creditedNames
     *   Drupal.org usernames, in the order the contribution record lists them.
     * @param bool $draft
     *   Whether the contribution record is still a draft, so its credit can
     *   change before it is saved.
     */
    public function __construct(
        public readonly string $type,
        public readonly int $issueIid,
        public readonly string $title,
        public readonly array $creditedNames,
        public readonly bool $draft,
        public readonly string $recordUrl,
    ) {
    }

    public function message(): string
    {
        $lines = [sprintf('%s: #%d %s', $this->type, $this->issueIid, $this->title), ''];
        foreach ($this->creditedNames as $name) {
            $lines[] = 'By: ' . $name;
        }
        return implode("\n", $lines) . "\n";
    }

    public function jsonSerialize(): mixed
    {
        return [
            'message' => $this->message(),
            'type' => $this->type,
            'issue_iid' => $this->issueIid,
            'title' => $this->title,
            'credited' => $this->creditedNames,
            'draft' => $this->draft,
            'record_url' => $this->recordUrl,
        ];
    }
}

<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Enum;

/**
 * Maps a project status name to the taxonomy term UUID that filters on it.
 *
 * Shared by the maintenance and development status enums, whose cases are
 * keyed by the lowercase status name shown on Drupal.org.
 */
trait ModuleStatusTrait
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    abstract public function uuid(): string;

    /**
     * Resolves a status name, case-insensitively, or a raw term UUID.
     *
     * A UUID is passed through unchanged even when no case knows it, so the
     * filter keeps working if Drupal.org ever adds or replaces a term.
     *
     * @throws \InvalidArgumentException
     *   When the value is neither a known name nor a UUID.
     */
    public static function uuidFor(string $nameOrUuid): string
    {
        $key = strtolower(trim($nameOrUuid));
        $status = self::tryFrom($key);
        if ($status !== null) {
            return $status->uuid();
        }
        if (preg_match(self::UUID_PATTERN, $key) === 1) {
            return $key;
        }
        throw new \InvalidArgumentException(sprintf(
            'Unknown status "%s". Expected one of: %s.',
            $nameOrUuid,
            implode(', ', array_map(static fn(self $case) => $case->value, self::cases()))
        ));
    }
}

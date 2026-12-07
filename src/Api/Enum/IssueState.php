<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Enum;

/**
 * Whether an issue is still being worked on, for Drupal.org issues and GitLab
 * work items alike.
 *
 * Unknown marks an issue whose status could not be looked up. Nothing should
 * act on it.
 */
enum IssueState: string
{
    case Open = 'open';
    case Fixed = 'fixed';
    case Closed = 'closed';
    case Unknown = 'unknown';

    /**
     * Maps a Drupal.org field_issue_status value.
     */
    public static function fromDrupalOrgStatus(int $status): self
    {
        return match ($status) {
            1, 4, 8, 13, 14, 15, 16 => self::Open,
            2 => self::Fixed,
            3, 5, 6, 7, 17, 18 => self::Closed,
            default => self::Unknown,
        };
    }

    /**
     * Maps a GitLab work item's state and its Drupal.org state:: label.
     *
     * @param string[] $labels
     */
    public static function fromWorkItem(string $state, array $labels): self
    {
        if (in_array('state::fixed', $labels, true)) {
            return self::Fixed;
        }
        return match ($state) {
            'opened' => self::Open,
            'closed' => self::Closed,
            default => self::Unknown,
        };
    }
}

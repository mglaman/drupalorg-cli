<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\Tests\Entity;

/**
 * A contribution record JSON:API document, shaped like Drupal.org's answer.
 *
 * The record lists f0ns, kristen pol, vidit.anjaria and System Message, in
 * that order. "included" lists them in another order, as JSON:API allows.
 */
final class ContributionRecordFixture
{
    /**
     * @param array<string, bool|null> $credit
     *   Overrides field_credit_this_contributor by username.
     *
     * @return array<string, mixed>
     */
    public static function document(bool $draft = true, array $credit = []): array
    {
        $people = [
            'p-f0ns' => ['u-f0ns', 'f0ns', true],
            'p-kepol' => ['u-kepol', 'kristen pol', true],
            'p-vidit' => ['u-vidit', 'vidit.anjaria', false],
            'p-system' => ['u-system', 'System Message', true],
        ];

        $references = [];
        $paragraphs = [];
        $users = [];
        foreach ($people as $paragraphId => [$userId, $name, $credited]) {
            $references[] = ['type' => 'paragraph--contributor', 'id' => $paragraphId];
            $paragraphs[] = [
                'type' => 'paragraph--contributor',
                'id' => $paragraphId,
                'attributes' => ['field_credit_this_contributor' => array_key_exists($name, $credit) ? $credit[$name] : $credited],
                'relationships' => ['field_contributor_user' => ['data' => ['type' => 'user--user', 'id' => $userId]]],
            ];
            $users[] = ['type' => 'user--user', 'id' => $userId, 'attributes' => ['name' => $name]];
        }

        return [
            'data' => [[
                'type' => 'node--contribution_record',
                'id' => 'record-uuid',
                'attributes' => ['drupal_internal__nid' => 11507727, 'field_draft' => $draft],
                'relationships' => ['field_contributors' => ['data' => $references]],
            ]],
            'included' => [...array_reverse($users), ...array_reverse($paragraphs)],
        ];
    }

    public static function json(bool $draft = true, array $credit = []): string
    {
        return json_encode(self::document($draft, $credit), JSON_THROW_ON_ERROR);
    }
}

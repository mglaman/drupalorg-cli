<?php

namespace mglaman\DrupalOrg;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use mglaman\DrupalOrg\Entity\ChangeRecord;
use mglaman\DrupalOrg\Entity\ContributionRecord;
use mglaman\DrupalOrg\Entity\IssueNode;
use mglaman\DrupalOrg\Entity\Project;
use Psr\Http\Message\ResponseInterface;

final class DrupalOrg
{
    public function __construct(
        private readonly ClientInterface $client
    ) {
    }

    /**
     * Get project ID from project machine name.
     *
     * @param string $machineName The project machine name (e.g., "redis")
     * @return string|null The project ID (nid), or null if not found
     */
    public function getProjectId(string $machineName): ?string
    {
        try {
            $url = sprintf(
                'https://www.drupal.org/api-d7/node.json?field_project_machine_name=%s',
                urlencode($machineName)
            );
            $response = $this->client->request('GET', $url);
            $data = \json_decode((string) $response->getBody());
            if ($data === null || !isset($data->list) || count($data->list) === 0) {
                return null;
            }
            return $data->list[0]->nid ?? null;
        } catch (RequestException) {
            return null;
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * Get the project entity (nid + issue queue type) from a machine name.
     *
     * Reads field_project_has_issue_queue so callers can tell whether issues
     * live on the legacy Drupal.org queue or on GitLab work items.
     */
    public function getProject(string $machineName): ?Project
    {
        try {
            $url = sprintf(
                'https://www.drupal.org/api-d7/node.json?field_project_machine_name=%s',
                urlencode($machineName)
            );
            $response = $this->client->request('GET', $url);
            $data = \json_decode((string) $response->getBody());
            if ($data === null || !isset($data->list) || count($data->list) === 0) {
                return null;
            }
            return Project::fromStdClass($data->list[0]);
        } catch (RequestException) {
            return null;
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * Fetch the credited contributors for multiple issues concurrently.
     *
     * @param array<string, string> $sourceLinks Map of id => contribution source URI
     *   (a Drupal.org node URL for legacy issues, or a GitLab work item URL).
     * @return array<string, list<string>> Map of id => credited Drupal.org
     *   usernames, empty when the record is missing, credits nobody, or
     *   could not be fetched.
     */
    public function getContributorsFromJsonApi(array $sourceLinks): array
    {
        $promises = array_map($this->requestContributionRecord(...), $sourceLinks);
        $contributors = [];
        foreach (Utils::settle($promises)->wait() as $id => $result) {
            $record = $result['state'] === PromiseInterface::FULFILLED ? $result['value'] : null;
            $contributors[$id] = $record instanceof ContributionRecord ? $record->creditedNames() : [];
        }
        return $contributors;
    }

    /**
     * Fetch the contribution record for one issue, or null when it has none.
     *
     * @param string $sourceLink
     *   The issue the record was created for: a GitLab work item URL, or a
     *   Drupal.org node URL for an issue created in a Drupal.org issue queue.
     *
     * @throws \GuzzleHttp\Exception\GuzzleException
     * @throws \JsonException
     */
    public function getContributionRecord(string $sourceLink): ?ContributionRecord
    {
        $record = $this->requestContributionRecord($sourceLink)->wait();
        return $record instanceof ContributionRecord ? $record : null;
    }

    /**
     * @return PromiseInterface
     *   Resolves to the ContributionRecord, or null when Drupal.org has none.
     */
    private function requestContributionRecord(string $sourceLink): PromiseInterface
    {
        $url = 'https://www.drupal.org/jsonapi/node/contribution_record?' . http_build_query([
            'filter' => ['field_source_link.uri' => $sourceLink],
            'include' => 'field_contributors.field_contributor_user',
            'fields' => [
                'node--contribution_record' => 'drupal_internal__nid,field_draft,field_contributors',
                'paragraph--contributor' => 'field_contributor_user,field_credit_this_contributor',
                'user--user' => 'name',
            ],
        ], '', '&', PHP_QUERY_RFC3986);
        return $this->client->requestAsync('GET', $url, ['headers' => ['Accept' => 'application/vnd.api+json']])
            ->then(static function (ResponseInterface $response): ?ContributionRecord {
                $document = \json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
                return $document instanceof \stdClass ? ContributionRecord::fromJsonApi($document) : null;
            });
    }

    /**
     * Fetch issue details for multiple issues concurrently.
     *
     * @param list<string> $nids Array of issue node IDs
     * @return array<string, IssueNode|null> Associative array mapping nid => IssueNode (or null)
     */
    public function getIssueDetails(array $nids): array
    {
        if ($nids === []) {
            return [];
        }

        $issues = [];
        $promises = [];

        try {
            foreach ($nids as $nid) {
                $url = sprintf('https://www.drupal.org/api-d7/node/%s.json', $nid);
                $promises[$nid] = $this->client->requestAsync('GET', $url);
            }

            $results = Utils::settle($promises)->wait();

            foreach ($results as $nid => $result) {
                if ($result['state'] === PromiseInterface::FULFILLED) {
                    try {
                        $data = \json_decode((string) $result['value']->getBody(), false, 512, JSON_THROW_ON_ERROR);
                        $issues[$nid] = IssueNode::fromStdClass($data);
                    } catch (\JsonException) {
                        $issues[$nid] = null;
                    }
                } else {
                    $issues[$nid] = null;
                }
            }
        } catch (\Throwable) {
            // Silently continue on failure
        }

        return $issues;
    }

    /**
     * Fetch change records for a project and version.
     *
     * @param string $projectId The Drupal.org project ID
     * @param string $version The version to filter by (e.g., "8.x-1.9")
     * @return ChangeRecord[] Array of change record objects
     */
    public function getChangeRecords(string $projectId, string $version): array
    {
        try {
            $url = sprintf(
                'https://www.drupal.org/api-d7/node.json?type=changenotice&field_project=%s&field_change_to=%s',
                urlencode($projectId),
                urlencode($version)
            );
            $response = $this->client->request('GET', $url);
            $data = \json_decode((string) $response->getBody());
            if ($data === null || !isset($data->list)) {
                return [];
            }
            return array_map(
                static fn(\stdClass $record) => ChangeRecord::fromStdClass($record),
                (array) $data->list
            );
        } catch (RequestException) {
            return [];
        } catch (\JsonException) {
            return [];
        }
    }
}

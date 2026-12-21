<?php

namespace mglaman\DrupalOrg;

use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleRetry\GuzzleRetryMiddleware;
use mglaman\DrupalOrg\Entity\File;
use mglaman\DrupalOrg\Entity\IssueNode;
use mglaman\DrupalOrg\Entity\Project;
use mglaman\DrupalOrg\Entity\Release;
use mglaman\DrupalOrg\GitLab\WorkItemRef;
use Psr\Http\Message\ResponseInterface;

class Client
{

    /**
     * @var \GuzzleHttp\Client
     */
    protected \GuzzleHttp\Client $client;

    /**
     * @var string
     */
    public const API_URL = 'https://www.drupal.org/api-d7/';

    /**
     * Drupal.org's JSON:API, which also serves the Project Browser search index.
     */
    public const JSONAPI_URL = 'https://www.drupal.org/jsonapi/';

    /**
     * The update status feed that Drupal sites read to check for new releases.
     */
    public const RELEASE_HISTORY_URL = 'https://updates.drupal.org/release-history/';

    /**
     * @param \GuzzleHttp\HandlerStack<mixed>|null $handler
     *   Tests pass a stack built around a MockHandler so they can assert on the
     *   requests this client sends. Production callers pass nothing.
     */
    public function __construct(bool $noCache = false, ?HandlerStack $handler = null)
    {
        $stack = $handler ?? HandlerStack::create();
        $stack->push(GuzzleRetryMiddleware::factory([
            'max_retry_attempts' => 5,
            'retry_on_status' => [429, 503],
            'default_retry_multiplier' => 1.5,
        ]), 'retry');

        $headers = [
            'User-Agent' => 'DrupalOrgCli/0.0.1',
            'Accept' => 'application/json',
            'Accept-Encoding' => '*',
        ];
        if ($noCache) {
            $headers['Cache-Control'] = 'no-cache, no-store, max-age=0';
            $headers['Pragma'] = 'no-cache';
        }

        $this->client = new \GuzzleHttp\Client(
            [
                'base_uri' => self::API_URL,
                'cookies' => true,
                'handler' => $stack,
                'headers' => $headers,
            ]
        );
    }

    public function getGuzzleClient(): \GuzzleHttp\Client
    {
        return $this->client;
    }

    /**
     * @throws \Exception
     */
    private function request(Request $request): \stdClass
    {
        $res = $this->client->request('GET', $request->getUrl());
        if ($res->getStatusCode() === 200) {
            return \json_decode($res->getBody()->getContents(), false, 512, JSON_THROW_ON_ERROR);
        }

        throw new \Exception('Error code', $res->getStatusCode());
    }

    /**
     * Perform a raw request and return the decoded JSON response.
     *
     * @throws \Exception
     */
    public function requestRaw(Request $request): \stdClass
    {
        return $this->request($request);
    }

    /**
     * Drupal.org answers unknown node IDs with HTTP 200 and a stub body, and
     * serves every node type from the same endpoint, so both cases are checked
     * here rather than surfacing as empty issue fields downstream.
     *
     * @throws MigratedIssueException
     *   When the issue moved to a GitLab work item.
     * @throws \RuntimeException
     *   When the node does not exist or is not an issue.
     */
    public function getNode(string $nid): IssueNode
    {
        $data = $this->request(new Request('node/' . $nid));
        $type = $data->type ?? null;
        if (!is_string($type)) {
            $newUrl = $data->new_url ?? null;
            $ref = is_string($newUrl) ? WorkItemRef::tryParse($newUrl) : null;
            if ($newUrl !== null && $ref !== null) {
                throw new MigratedIssueException($nid, $ref, $newUrl);
            }
            throw new \RuntimeException(sprintf('Node %s was not found on Drupal.org.', $nid));
        }
        if ($type !== 'project_issue') {
            throw new \RuntimeException(sprintf('Node %s is a %s, not an issue.', $nid, $type));
        }
        return IssueNode::fromStdClass($data);
    }

    public function getFile(string $fid): File
    {
        return File::fromStdClass($this->request(new Request('file/' . $fid)));
    }

    public function getProject(string $machineName): ?Project
    {
        $data = $this->request(
            new Request(
                'node.json',
                [
                    'field_project_machine_name' => $machineName,
                ]
            )
        );
        $list = (array) ($data->list ?? []);
        if ($list === []) {
            return null;
        }
        return Project::fromStdClass($list[0]);
    }

    /**
     * Requests a Drupal.org JSON:API document.
     *
     * @param string $pathOrUrl
     *   A path below the JSON:API root, such as "node/project_module", or a
     *   full JSON:API URL, such as a document's links.next.href.
     * @param array<string, mixed> $query
     *   Query parameters; nested arrays build JSON:API filter[...] keys.
     *
     * @throws \InvalidArgumentException
     *   When a full URL points outside Drupal.org's JSON:API.
     * @throws \JsonException
     */
    public function getJsonApi(string $pathOrUrl, array $query = []): \stdClass
    {
        $document = $this->getJsonApiAsync($pathOrUrl, $query)->wait();
        assert($document instanceof \stdClass);
        return $document;
    }

    /**
     * Requests a Drupal.org JSON:API document without waiting for it.
     *
     * @param array<string, mixed> $query
     *
     * @return \GuzzleHttp\Promise\PromiseInterface
     *   Resolves to the decoded document as a \stdClass.
     *
     * @see self::getJsonApi()
     */
    public function getJsonApiAsync(string $pathOrUrl, array $query = []): PromiseInterface
    {
        if (preg_match('#^https?://#', $pathOrUrl) === 1) {
            if (!str_starts_with($pathOrUrl, self::JSONAPI_URL)) {
                throw new \InvalidArgumentException(sprintf('Not a Drupal.org JSON:API URL: %s', $pathOrUrl));
            }
            $url = $pathOrUrl;
        } else {
            $url = self::JSONAPI_URL . ltrim($pathOrUrl, '/');
        }
        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $this->client->requestAsync('GET', $url, [
            'headers' => ['Accept' => 'application/vnd.api+json'],
        ])->then(
            static fn(ResponseInterface $res): \stdClass => \json_decode((string) $res->getBody(), false, 512, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Fetches a project's release history XML from updates.drupal.org.
     *
     * An unknown project still answers HTTP 200, with an <error> root element.
     */
    public function getReleaseHistory(string $machineName): string
    {
        $xml = $this->getReleaseHistoryAsync($machineName)->wait();
        assert(is_string($xml));
        return $xml;
    }

    /**
     * Fetches a project's release history XML without waiting for it.
     *
     * @return \GuzzleHttp\Promise\PromiseInterface
     *   Resolves to the XML document as a string.
     *
     * @see self::getReleaseHistory()
     */
    public function getReleaseHistoryAsync(string $machineName): PromiseInterface
    {
        return $this->client->requestAsync('GET', self::RELEASE_HISTORY_URL . rawurlencode($machineName) . '/current', [
            'headers' => ['Accept' => 'application/xml'],
        ])->then(
            static fn(ResponseInterface $res): string => (string) $res->getBody()
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return Release[]
     */
    public function getProjectReleases(
        string $projectNid,
        array $options = []
    ): array {
        $options += [
            'field_release_project' => $projectNid,
            'type' => 'project_release',
            // No `dev` by default.
            'field_release_build_type' => 'static',
            'sort' => 'nid',
            'direction' => 'DESC',
            'limit' => 20,
        ];

        $data = $this->request(new Request('node.json', $options));
        return array_map(
            static fn(\stdClass $release) => Release::fromStdClass($release),
            (array) ($data->list ?? [])
        );
    }
}

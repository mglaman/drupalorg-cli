<?php

namespace mglaman\DrupalOrg\GitLab;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use GuzzleRetry\GuzzleRetryMiddleware;
use mglaman\DrupalOrg\GitLab\Entity\GitLabIssue;
use Symfony\Component\Process\Process;

class Client
{
    public const API_URL = 'https://git.drupalcode.org/api/v4/';

    private const DEFAULT_HEADERS = [
        'User-Agent' => 'DrupalOrgCli/0.0.1',
        'Accept' => 'application/json',
    ];

    private \GuzzleHttp\Client $client;

    private bool $sendsToken = false;

    private ?int $currentUserId = null;

    /**
     * @param \GuzzleHttp\HandlerStack<mixed>|null $handler
     *   Tests pass a stack built around a MockHandler so they can assert on the
     *   requests this client sends. Production callers pass nothing.
     */
    public function __construct(?HandlerStack $handler = null)
    {
        $stack = $handler ?? HandlerStack::create();
        $stack->push(GuzzleRetryMiddleware::factory([
            'max_retry_attempts' => 5,
            'retry_on_status' => [429, 503],
            'default_retry_multiplier' => 1.5,
        ]), 'retry');

        $headers = self::DEFAULT_HEADERS;

        $token = self::resolveToken();
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
            $this->sendsToken = true;
        }

        $this->client = new \GuzzleHttp\Client([
            'base_uri' => self::API_URL,
            'handler' => $stack,
            'headers' => $headers,
        ]);
    }

    /**
     * Resolve a GitLab token from env or, as a fallback, the glab CLI.
     */
    private static function resolveToken(): ?string
    {
        $token = getenv('DRUPALORG_GITLAB_TOKEN');
        if ($token !== false && $token !== '') {
            return $token;
        }
        try {
            $process = new Process(['glab', 'config', 'get', 'token', '--host', 'git.drupalcode.org']);
            $process->run();
            if ($process->isSuccessful()) {
                $output = trim($process->getOutput());
                if ($output !== '') {
                    return $output;
                }
            }
        } catch (\Throwable) {
            // glab not installed or failed; treat as unauthenticated.
        }
        return null;
    }

    /**
     * @param array<string, mixed> $query
     * @throws \Exception
     */
    private function get(string $path, array $query = []): mixed
    {
        $options = [];
        if ($query !== []) {
            $options['query'] = $query;
        }
        $res = $this->client->request('GET', $path, $options);
        if ($res->getStatusCode() === 200) {
            return \json_decode($res->getBody()->getContents(), false, 512, JSON_THROW_ON_ERROR);
        }
        throw new \Exception('GitLab API error', $res->getStatusCode());
    }

    /**
     * Fetches every note at a notes endpoint, oldest first, page by page.
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    private function getAllNotes(string $path): array
    {
        $notes = [];
        $page = 1;
        do {
            $result = $this->get($path, ['per_page' => 100, 'page' => $page, 'sort' => 'asc', 'order_by' => 'created_at']);
            $batch = is_array($result) ? $result : [];
            $notes = [...$notes, ...$batch];
            $page++;
        } while (count($batch) === 100);
        return $notes;
    }

    /**
     * @param array<string, mixed> $body
     * @throws \Exception
     */
    private function post(string $path, array $body): mixed
    {
        $res = $this->client->request('POST', $path, ['json' => $body]);
        $status = $res->getStatusCode();
        if ($status === 200 || $status === 201) {
            return \json_decode($res->getBody()->getContents(), false, 512, JSON_THROW_ON_ERROR);
        }
        throw new \Exception('GitLab API error', $status);
    }

    /**
     * Whether requests carry a token. Without one, GitLab treats every call as
     * anonymous: membership filters return nothing and writes fail.
     */
    public function hasToken(): bool
    {
        return $this->sendsToken;
    }

    /**
     * GET /user
     *
     * The ID of the user the token belongs to, fetched once per client.
     *
     * @throws \Exception
     */
    public function getCurrentUserId(): int
    {
        if ($this->currentUserId === null) {
            $user = $this->get('user');
            if (!is_object($user) || !isset($user->id) || !is_numeric($user->id)) {
                throw new \RuntimeException('GitLab did not return the current user.');
            }
            $this->currentUserId = (int) $user->id;
        }
        return $this->currentUserId;
    }

    /**
     * GET /projects?membership=true&simple=true
     *
     * Returns every project the current user is a member of, following
     * pagination. Without a token, GitLab returns an empty list.
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getMemberProjects(): array
    {
        $projects = [];
        $page = 1;
        do {
            $result = $this->get('projects', [
                'membership' => 'true',
                'simple' => 'true',
                'per_page' => 100,
                'page' => $page,
            ]);
            $batch = is_array($result) ? $result : [];
            $projects = [...$projects, ...$batch];
            $page++;
        } while (count($batch) === 100);
        return $projects;
    }

    /**
     * DELETE /projects/{path}/members/{user_id}
     *
     * Removes a direct member from a project. GitLab answers 204 with no body.
     *
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function deleteProjectMember(string $projectPath, int $userId): void
    {
        $this->client->request('DELETE', 'projects/' . urlencode($projectPath) . '/members/' . $userId);
    }

    /**
     * POST /projects/{path}/issues/{iid}/notes
     *
     * Posts a note (comment) to a GitLab issue or work item. Used to send
     * Drupal.org bot slash commands such as `/do:fork`, `/do:assign me`, and
     * `/do:label ~state::needsReview` on projects whose issue queue lives on
     * GitLab work items.
     *
     * @throws \Exception
     */
    public function postIssueNote(string $projectPath, int $iid, string $body): \stdClass
    {
        /** @var \stdClass $result */
        $result = $this->post(
            'projects/' . urlencode($projectPath) . '/issues/' . $iid . '/notes',
            ['body' => $body],
        );
        return $result;
    }

    /**
     * POST /projects/{path}/issues
     *
     * Creates a GitLab issue (work item) in a project. Labels are sent as a
     * comma-separated list, as the API expects. Without a description, GitLab
     * fills in the project's Default issue template, if it has one.
     *
     * @param string[] $labels
     * @throws \Exception
     */
    public function createIssue(string $projectPath, string $title, string $description, array $labels = [], bool $confidential = false): \stdClass
    {
        $body = ['title' => $title];
        if ($description !== '') {
            $body['description'] = $description;
        }
        if ($labels !== []) {
            $body['labels'] = implode(',', $labels);
        }
        if ($confidential) {
            $body['confidential'] = true;
        }
        /** @var \stdClass $result */
        $result = $this->post('projects/' . urlencode($projectPath) . '/issues', $body);
        return $result;
    }

    /**
     * PUT /projects/{path}/issues/{iid} with state_event=close
     *
     * Closes a GitLab issue or work item. drupalbot does not close a work
     * item when it applies the state::closed label, so this is a separate
     * call.
     *
     * @throws \Exception
     */
    public function closeIssue(string $projectPath, int $iid): \stdClass
    {
        $res = $this->client->request(
            'PUT',
            'projects/' . urlencode($projectPath) . '/issues/' . $iid,
            ['json' => ['state_event' => 'close']],
        );
        if ($res->getStatusCode() !== 200) {
            throw new \Exception('GitLab API error', $res->getStatusCode());
        }
        /** @var \stdClass $result */
        $result = \json_decode($res->getBody()->getContents(), false, 512, JSON_THROW_ON_ERROR);
        return $result;
    }

    /**
     * POST /projects/{id}/issues/{iid}/links
     *
     * The links endpoint only accepts numeric project IDs. A URL-encoded
     * project path returns "404 Project Not Found".
     *
     * @throws \Exception
     */
    public function postIssueLink(int $projectId, int $iid, int $targetProjectId, int $targetIid, IssueLinkType $linkType): \stdClass
    {
        /** @var \stdClass $result */
        $result = $this->post(
            'projects/' . $projectId . '/issues/' . $iid . '/links',
            [
                'target_project_id' => $targetProjectId,
                'target_issue_iid' => $targetIid,
                'link_type' => $linkType->value,
            ],
        );
        return $result;
    }

    /**
     * GET /projects/{path}/issues/{iid}/notes
     *
     * Returns every note on a GitLab issue or work item in chronological order,
     * following pagination. Callers decide whether to keep system notes.
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getIssueNotes(string $projectPath, int $iid): array
    {
        return $this->getAllNotes('projects/' . urlencode($projectPath) . '/issues/' . $iid . '/notes');
    }

    /**
     * GET /projects/{path}
     *
     * @throws \Exception
     */
    public function getProject(string $path): \stdClass
    {
        /** @var \stdClass $result */
        $result = $this->get('projects/' . urlencode($path));
        return $result;
    }

    /**
     * GET /projects/{path}/repository/commits/{sha}
     *
     * Accepts a full or abbreviated SHA. GitLab responds 404 when the project
     * has no matching commit.
     *
     * @throws \Exception
     */
    public function getCommit(string $projectPath, string $sha): \stdClass
    {
        /** @var \stdClass $result */
        $result = $this->get('projects/' . urlencode($projectPath) . '/repository/commits/' . urlencode($sha));
        return $result;
    }

    /**
     * GET /projects/{path}/repository/commits/{sha}/refs?type=all
     *
     * Returns every branch and tag that contains the commit, following
     * pagination. Each ref has only a `type` (branch or tag) and a `name`.
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getCommitRefs(string $projectPath, string $sha): array
    {
        $path = 'projects/' . urlencode($projectPath) . '/repository/commits/' . urlencode($sha) . '/refs';
        $refs = [];
        $page = 1;
        do {
            $result = $this->get($path, ['type' => 'all', 'per_page' => 100, 'page' => $page]);
            $batch = is_array($result) ? $result : [];
            $refs = [...$refs, ...$batch];
            $page++;
        } while (count($batch) === 100);
        return $refs;
    }

    /**
     * GET /projects/{id}/repository/branches
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getBranches(string|int $projectId): array
    {
        $result = $this->get('projects/' . $projectId . '/repository/branches', ['per_page' => 100]);
        return is_array($result) ? $result : [];
    }

    /**
     * GET /projects/{id}/merge_requests
     *
     * @param array<string, mixed> $params
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getMergeRequests(string|int $projectId, array $params = []): array
    {
        $result = $this->get('projects/' . $projectId . '/merge_requests', $params);
        return is_array($result) ? $result : [];
    }

    /**
     * GET /projects/{id}/merge_requests/{iid}
     *
     * @param array<string, mixed> $params
     * @throws \Exception
     */
    public function getMergeRequest(string|int $projectId, int $mrIid, array $params = []): \stdClass
    {
        /** @var \stdClass $result */
        $result = $this->get('projects/' . $projectId . '/merge_requests/' . $mrIid, $params);
        return $result;
    }

    /**
     * GET /projects/{id}/merge_requests/{iid}/diffs
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getMergeRequestDiffs(string|int $projectId, int $mrIid): array
    {
        $result = $this->get('projects/' . $projectId . '/merge_requests/' . $mrIid . '/diffs');
        return is_array($result) ? $result : [];
    }

    /**
     * GET /projects/{id}/merge_requests/{iid}/pipelines
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getMergeRequestPipelines(string|int $projectId, int $mrIid): array
    {
        $result = $this->get('projects/' . $projectId . '/merge_requests/' . $mrIid . '/pipelines');
        return is_array($result) ? $result : [];
    }

    /**
     * GET /projects/{id}/merge_requests/{iid}/closes_issues
     *
     * Returns the issues and work items GitLab closes when the merge request
     * merges. A title such as "Issue #N:" does not add N to this list.
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getMergeRequestClosesIssues(string|int $projectId, int $mrIid): array
    {
        $result = $this->get('projects/' . $projectId . '/merge_requests/' . $mrIid . '/closes_issues', ['per_page' => 100]);
        return is_array($result) ? $result : [];
    }

    /**
     * GET /projects/{id}/merge_requests/{iid}/notes
     *
     * Returns every note on a merge request in chronological order, following
     * pagination. Callers decide whether to keep system notes.
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getMergeRequestNotes(string|int $projectId, int $mrIid): array
    {
        return $this->getAllNotes('projects/' . $projectId . '/merge_requests/' . $mrIid . '/notes');
    }

    /**
     * GET /projects/{id}/pipelines/{pipeline_id}/jobs
     *
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getPipelineJobs(string|int $projectId, int $pipelineId): array
    {
        $result = $this->get('projects/' . $projectId . '/pipelines/' . $pipelineId . '/jobs');
        return is_array($result) ? $result : [];
    }

    /**
     * GET /projects/{path}/templates/issues
     *
     * Lists the names of a project's issue description templates, which live
     * in the repository under `.gitlab/issue_templates/`.
     *
     * @return string[]
     * @throws \Exception
     */
    public function getIssueTemplateNames(string $projectPath): array
    {
        $result = $this->get('projects/' . urlencode($projectPath) . '/templates/issues', ['per_page' => 100]);
        $names = [];
        foreach (is_array($result) ? $result : [] as $template) {
            if (is_object($template) && isset($template->name) && is_string($template->name)) {
                $names[] = $template->name;
            }
        }
        return $names;
    }

    /**
     * GET /projects/{path}/templates/issues/{name}
     *
     * @throws \Exception
     */
    public function getIssueTemplate(string $projectPath, string $name): string
    {
        $result = $this->get('projects/' . urlencode($projectPath) . '/templates/issues/' . rawurlencode($name));
        return is_object($result) && isset($result->content) && is_string($result->content) ? $result->content : '';
    }

    /**
     * GET /projects/{path}/labels
     *
     * Lists every label available to a project, including inherited group
     * labels. Requires authentication on git.drupalcode.org.
     *
     * @return string[]
     * @throws \Exception
     */
    public function getLabelNames(string $projectPath): array
    {
        $names = [];
        $page = 1;
        do {
            $result = $this->get('projects/' . urlencode($projectPath) . '/labels', [
                'per_page' => 100,
                'page' => $page,
                'include_ancestor_groups' => 'true',
            ]);
            $batch = is_array($result) ? $result : [];
            foreach ($batch as $label) {
                if (is_object($label) && isset($label->name) && is_string($label->name)) {
                    $names[] = $label->name;
                }
            }
            $page++;
        } while (count($batch) === 100);
        return $names;
    }

    /**
     * GET /projects/{path}/issues/{iid}
     *
     * @throws \Exception
     */
    public function getIssue(string $projectPath, int $iid): \stdClass
    {
        /** @var \stdClass $result */
        $result = $this->get('projects/' . urlencode($projectPath) . '/issues/' . $iid);
        return $result;
    }

    /**
     * GET /projects/{path}/issues
     *
     * @param array<string, mixed> $params
     * @return \stdClass[]
     * @throws \Exception
     */
    public function getIssues(string $projectPath, array $params = []): array
    {
        $result = $this->get('projects/' . urlencode($projectPath) . '/issues', $params);
        return is_array($result) ? $result : [];
    }

    /**
     * Fetch multiple work items in one project concurrently, keyed by iid.
     *
     * Work item iids are unique only within a project, so this fetches each iid
     * from the same project path. Failed or non-decodable responses map to null.
     *
     * GitLab rejects an expired or revoked token with a 401 even for public work
     * items, so iids rejected that way are fetched again without the token.
     *
     * @param int[] $iids
     * @return array<int, GitLabIssue|null>
     */
    public function getIssuesByIid(string $projectPath, array $iids): array
    {
        $path = 'projects/' . urlencode($projectPath) . '/issues/';
        $paths = [];
        foreach ($iids as $iid) {
            $paths[$iid] = $path . $iid;
        }
        return $this->fetchIssues($paths);
    }

    /**
     * Fetch work items across projects concurrently.
     *
     * Failed or non-decodable responses map to null, as in getIssuesByIid().
     *
     * @param array<string, int[]> $iidsByProject
     *   Iids keyed by project path.
     * @return array<string, array<int, GitLabIssue|null>>
     *   Work items keyed by project path, then iid.
     */
    public function getIssuesByProject(array $iidsByProject): array
    {
        $paths = [];
        foreach ($iidsByProject as $projectPath => $iids) {
            foreach ($iids as $iid) {
                $paths[$projectPath . '#' . $iid] = 'projects/' . urlencode($projectPath) . '/issues/' . $iid;
            }
        }
        $issues = $this->fetchIssues($paths);

        $issuesByProject = array_fill_keys(array_keys($iidsByProject), []);
        foreach ($iidsByProject as $projectPath => $iids) {
            foreach ($iids as $iid) {
                $issuesByProject[$projectPath][$iid] = $issues[$projectPath . '#' . $iid];
            }
        }
        return $issuesByProject;
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, string> $paths
     *   API paths of single work items.
     * @return array<TKey, GitLabIssue|null>
     */
    private function fetchIssues(array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        $promises = [];
        foreach ($paths as $key => $path) {
            $promises[$key] = $this->client->requestAsync('GET', $path);
        }
        $results = Utils::settle($promises)->wait();

        if ($this->sendsToken) {
            $anonymousPromises = [];
            foreach ($results as $key => $result) {
                if (self::isUnauthorized($result)) {
                    $anonymousPromises[$key] = $this->client->sendAsync(
                        new Request('GET', $paths[$key], self::DEFAULT_HEADERS),
                        // Dropping the client's default headers leaves out the token.
                        ['headers' => null]
                    );
                }
            }
            $results = array_replace($results, Utils::settle($anonymousPromises)->wait());
        }

        $issues = [];
        foreach ($results as $key => $result) {
            if ($result['state'] !== PromiseInterface::FULFILLED) {
                $issues[$key] = null;
                continue;
            }
            try {
                $data = \json_decode((string) $result['value']->getBody(), false, 512, JSON_THROW_ON_ERROR);
                $issues[$key] = GitLabIssue::fromStdClass($data);
            } catch (\JsonException) {
                $issues[$key] = null;
            }
        }

        return $issues;
    }

    /**
     * @param array{state: string, value?: mixed, reason?: mixed} $result
     */
    private static function isUnauthorized(array $result): bool
    {
        $reason = $result['reason'] ?? null;
        return $reason instanceof BadResponseException && $reason->getResponse()->getStatusCode() === 401;
    }

    /**
     * GET /projects/{id}/jobs/{job_id}/trace
     *
     * @throws \Exception
     */
    public function getJobTrace(string|int $projectId, int $jobId): string
    {
        $res = $this->client->request('GET', 'projects/' . $projectId . '/jobs/' . $jobId . '/trace');
        if ($res->getStatusCode() === 200) {
            return $res->getBody()->getContents();
        }
        throw new \Exception('GitLab API error fetching job trace', $res->getStatusCode());
    }

    /**
     * GET {job web_url}/raw
     *
     * The web endpoint serves a job log without a token, unlike the API trace
     * endpoint. GitLab redirects to object storage; Guzzle follows the redirect
     * and drops the Authorization header when the origin changes.
     *
     * @throws \Exception
     */
    public function getJobRawLog(string $jobWebUrl): string
    {
        $res = $this->client->request('GET', $jobWebUrl . '/raw');
        if ($res->getStatusCode() === 200) {
            return $res->getBody()->getContents();
        }
        throw new \Exception('GitLab error fetching raw job log', $res->getStatusCode());
    }
}

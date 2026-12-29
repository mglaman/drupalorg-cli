<?php

namespace mglaman\DrupalOrgCli\Command\Issue;

use mglaman\DrupalOrg\Action\GitLab\CreateWorkItemAction;
use mglaman\DrupalOrg\Enum\ProjectIssueCategory;
use mglaman\DrupalOrg\GitLab\Client as GitLabClient;
use mglaman\DrupalOrgCli\Command\Command;
use mglaman\DrupalOrgCli\Command\ReadsBodyTrait;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Create extends Command
{
    use ReadsBodyTrait;

    protected function configure(): void
    {
        $categories = implode(', ', array_map(static fn(ProjectIssueCategory $c) => $c->value, ProjectIssueCategory::cases()));
        $this
            ->setName('issue:create')
            ->addArgument('project', InputArgument::REQUIRED, 'Project machine name (e.g. tool or project/tool)')
            ->addOption('title', 't', InputOption::VALUE_REQUIRED, 'Issue title.')
            ->addOption('message', 'm', InputOption::VALUE_REQUIRED, 'Issue description (Markdown).')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Read the description from a file. Use - to read from stdin.')
            ->addOption('category', 'c', InputOption::VALUE_REQUIRED, "Issue category: $categories.")
            ->addOption('label', 'l', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Extra GitLab label to add (repeatable), e.g. state::needsReview.')
            ->addOption('confidential', null, InputOption::VALUE_NONE, 'Create a confidential issue, e.g. for a potential security problem.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print what would be created, possible duplicates, and the template GitLab would apply, without creating it.')
            ->addOption('allow-duplicate', null, InputOption::VALUE_NONE, 'Create the issue even if an open issue has a near-identical title.')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: text, json, md, llm.', 'text')
            ->setDescription('Create an issue (GitLab work item) for a project.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $project = (string) $this->stdIn->getArgument('project');
        $title = (string) $this->stdIn->getOption('title');
        $description = $this->readBody($input, 'issue description', false);
        $hasDescriptionOption = $this->stdIn->getOption('message') !== null || $this->stdIn->getOption('file') !== null;
        if ($hasDescriptionOption && trim($description) === '') {
            throw new \InvalidArgumentException('Pass a non-empty issue description with --message or --file.');
        }

        $categoryOption = $this->stdIn->getOption('category');
        $category = null;
        if ($categoryOption !== null) {
            $category = ProjectIssueCategory::tryFrom((string) $categoryOption);
            if ($category === null) {
                throw new \InvalidArgumentException(sprintf(
                    'Unknown category "%s". Expected one of: %s.',
                    $categoryOption,
                    implode(', ', array_map(static fn(ProjectIssueCategory $c) => $c->value, ProjectIssueCategory::cases())),
                ));
            }
        }
        /** @var string[] $labels */
        $labels = $this->stdIn->getOption('label');
        $dryRun = (bool) $this->stdIn->getOption('dry-run');
        $confidential = (bool) $this->stdIn->getOption('confidential');
        $allowDuplicate = (bool) $this->stdIn->getOption('allow-duplicate');

        $action = new CreateWorkItemAction($this->client, $this->createGitLabClient());
        $result = $action($project, $title, $description, $category, $labels, $dryRun, $confidential, $allowDuplicate);

        $format = (string) $this->stdIn->getOption('format');
        if ($this->writeFormatted($result, $format)) {
            return 0;
        }
        $notice = $result->templateNotice();
        if ($result->isDryRun()) {
            $this->stdOut->writeln(sprintf('Dry run: would create an issue in %s.', $result->projectPath));
            $this->stdOut->writeln(sprintf('Title: %s', $result->title));
            $this->stdOut->writeln(sprintf('Labels: %s', $result->labels === [] ? '(none)' : implode(', ', $result->labels)));
            if ($result->confidential) {
                $this->stdOut->writeln('Confidential: yes');
            }
            if ($result->possibleDuplicates !== []) {
                $this->stdOut->writeln('Possible duplicates (open issues with a near-identical title):');
                foreach ($result->possibleDuplicates as $issue) {
                    $this->stdOut->writeln(sprintf('  #%d %s %s', $issue->iid, $issue->title, $issue->webUrl), OutputInterface::OUTPUT_RAW);
                }
            }
            if ($notice !== null) {
                $this->stdOut->writeln($notice, OutputInterface::OUTPUT_RAW);
            }
            if ($result->description !== '') {
                $this->stdOut->writeln('Description:');
                $this->stdOut->writeln($result->description, OutputInterface::OUTPUT_RAW);
            }
            return 0;
        }
        $this->stdOut->writeln(sprintf('Created %s: %s', $result->ref(), $result->workItemUrl()));
        if ($notice !== null) {
            $this->stdErr->writeln(sprintf('<comment>%s</comment>', $notice));
        }
        return 0;
    }

    protected function createGitLabClient(): GitLabClient
    {
        return new GitLabClient();
    }
}

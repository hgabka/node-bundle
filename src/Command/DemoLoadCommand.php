<?php

namespace Hgabka\NodeBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Exception;
use Hgabka\NodeBundle\Demo\DemoException;
use Hgabka\NodeBundle\Demo\DemoGenerator;
use Hgabka\NodeBundle\Demo\DemoOptions;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Random\RandomException;
use ReflectionClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;

use function count;
use function is_string;

/**
 * hgabka:demo:load --pages="App\Entity\Pages\ContentPage:10,App\Entity\Pages\NewsPage:5" --parent=homepage
 */
#[AsCommand(name: 'hgabka:demo:load', description: 'Makes demo (test) content: pages of your types with sample content and pageparts')]
class DemoLoadCommand extends Command
{
    public function __construct(
        private readonly DemoGenerator $generator,
        private readonly EntityManagerInterface $em,
        private readonly HgabkaUtils $utils,
        private readonly string $environment = 'dev',
    ) {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this
            ->setHelp(<<<'HELP'
                Makes pages of the types of the project, in every language, with sample values in their fields and pageparts in their
                regions, under a page of the tree. The pages are marked ("demo-<run>-<number>" internal name), so
                <info>hgabka:demo:clean</info> removes exactly these and nothing else. The same <info>--seed</info> gives the same content.

                  <info>bin/console hgabka:demo:load --list</info>                                   the page types of the project
                  <info>bin/console hgabka:demo:load --pages="App\Entity\Pages\ContentPage:10" --dry-run</info>
                  <info>bin/console hgabka:demo:load --pages="App\Entity\Pages\ContentPage:10,App\Entity\Pages\NewsPage:5" --seed=42</info>
                HELP)
            ->addOption('list', null, InputOption::VALUE_NONE, 'List the page types of the project and stop')
            ->addOption('pages', 'p', InputOption::VALUE_REQUIRED, 'The page types and how many of each: Class:count,Class:count')
            ->addOption('parent', null, InputOption::VALUE_REQUIRED, 'The id or the internal name of the page they go under', 'homepage')
            ->addOption('locales', 'l', InputOption::VALUE_REQUIRED, 'The languages of the pages, comma separated (default: every enabled one)')
            ->addOption('parts', null, InputOption::VALUE_REQUIRED, 'How many pageparts go into a region: from-to', '1-3')
            ->addOption('seed', null, InputOption::VALUE_REQUIRED, 'The same seed gives the same content')
            ->addOption('run', null, InputOption::VALUE_REQUIRED, 'The name of the run (default: the date and a random part); hgabka:demo:clean --run removes it')
            ->addOption('offline', null, InputOption::VALUE_NONE, 'Leave the pages offline')
            ->addOption('creator', null, InputOption::VALUE_REQUIRED, 'The username of the user the pages are made by', 'admin')
            ->addOption('ignore-child-types', null, InputOption::VALUE_NONE, 'Do not check that the parent allows the page type')
            ->addOption('no-media', null, InputOption::VALUE_NONE, 'No demo images in the media fields')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the pages that would be made, make none')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Run in the prod environment (it is refused otherwise)')
        ;
    }

    /**
     * @throws InvalidArgumentException
     * @throws RandomException
     * @throws Exception
     * @throws ORMException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('list')) {
            return $this->listTypes($io);
        }

        if ('prod' === $this->environment && !$input->getOption('force') && !$input->getOption('dry-run')) {
            $io->error('This is the prod environment: demo content does not belong here. (--force, if you really mean it.)');

            return Command::FAILURE;
        }

        try {
            $options = $this->options($input);
            $plan = $this->generator->plan($options);

            $rows = [];
            foreach ($plan->pages as $page) {
                $rows[] = [$page->internalName, $page->class, implode(' | ', $page->titles)];
            }
            $io->title(sprintf('Demo run "%s" under "%s"', $options->runId, $plan->parent->getInternalName() ?? '#' . $plan->parent->getId()));
            $io->table(['Internal name', 'Type', 'Titles'], $rows);

            if ($input->getOption('dry-run')) {
                $io->note('Dry run: nothing was made.');

                return Command::SUCCESS;
            }

            if ($input->isInteractive() && !$io->confirm(sprintf('Make these %d pages in %s?', count($plan->pages), implode(', ', $options->locales)), true)) {
                return Command::SUCCESS;
            }

            $report = $this->generator->build($plan, static function (string $message) use ($io): void {
                $io->writeln(' + ' . $message);
            });
        } catch (DemoException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%d pages (%d translations), %d pageparts%s.',
            $report->get('pages'),
            $report->get('translations'),
            $report->get('pageparts'),
            $report->get('images') > 0 ? sprintf(', %d demo images', $report->get('images')) : '',
        ));
        $io->text(sprintf('Remove it with: <info>bin/console hgabka:demo:clean --run=%s</info>', $options->runId));

        return Command::SUCCESS;
    }

    /**
     * @throws DemoException
     * @throws InvalidArgumentException
     * @throws RandomException
     * @throws ParameterNotFoundException
     */
    private function options(InputInterface $input): DemoOptions
    {
        $pages = $input->getOption('pages');
        if (!is_string($pages) || '' === trim($pages)) {
            throw new DemoException('Which pages? --pages="App\Entity\Pages\ContentPage:5" (the types of the project: --list).');
        }

        $parts = (string) $input->getOption('parts');
        if (1 !== preg_match('/^(\d+)(?:-(\d+))?$/', $parts, $match)) {
            throw new DemoException(sprintf('"%s" is not a number of pageparts: use "2" or "1-3".', $parts));
        }

        $locales = $input->getOption('locales');
        $seed = $input->getOption('seed');
        $parent = (string) $input->getOption('parent');

        return new DemoOptions(
            DemoOptions::parsePages($pages),
            is_string($locales) && '' !== $locales ? array_values(array_filter(array_map('trim', explode(',', $locales)))) : $this->utils->getAvailableLocales(),
            is_string($input->getOption('run')) && '' !== $input->getOption('run') ? (string) $input->getOption('run') : date('ymd') . '-' . bin2hex(random_bytes(2)),
            ctype_digit($parent) ? (int) $parent : $parent,
            (int) $match[1],
            (int) ($match[2] ?? $match[1]),
            null === $seed ? null : (int) $seed,
            !$input->getOption('offline'),
            (string) $input->getOption('creator'),
            (bool) $input->getOption('ignore-child-types'),
            !$input->getOption('no-media'),
        );
    }

    private function listTypes(SymfonyStyle $io): int
    {
        $rows = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            $class = $metadata->getName();
            if (is_a($class, HasNodeInterface::class, true) && new ReflectionClass($class)->isInstantiable()) {
                $rows[] = [$class, implode(', ', array_map(static fn (array $type): string => (string) ($type['class'] ?? ''), new $class()->getPossibleChildTypes()))];
            }
        }
        sort($rows);

        $io->table(['Page type', 'Can have under it'], $rows);

        return Command::SUCCESS;
    }
}

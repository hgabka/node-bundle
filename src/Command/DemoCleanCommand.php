<?php

namespace Hgabka\NodeBundle\Command;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Demo\DemoException;
use Hgabka\NodeBundle\Demo\DemoPurger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_string;

/**
 * hgabka:demo:clean [--run=<name>]
 */
#[AsCommand(name: 'hgabka:demo:clean', description: 'Removes the demo content of hgabka:demo:load (and nothing else)')]
class DemoCleanCommand extends Command
{
    public function __construct(
        private readonly DemoPurger $purger,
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
            ->setHelp('Removes the pages the demo run made (the ones with a "demo-" internal name), with their pageparts, versions, SEO and ACL, and really removes them (not "deleted" as the admin does). Without <info>--run</info> every demo run goes, and the demo images with their media folder (files too).')
            ->addOption('run', null, InputOption::VALUE_REQUIRED, 'Only this run (the name hgabka:demo:load told)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would be removed, remove nothing')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Run in the prod environment (it is refused otherwise)')
        ;
    }

    /**
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws \InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        if ('prod' === $this->environment && !$input->getOption('force') && !$dryRun) {
            $io->error('This is the prod environment. (--force, if you really mean it.)');

            return Command::FAILURE;
        }

        $run = $input->getOption('run');
        $run = is_string($run) && '' !== $run ? $run : null;

        try {
            $count = $this->purger->purge($run, true);
            if (0 === $count->get('nodes') && 0 === $count->get('images')) {
                $io->success($run ? sprintf('No demo content of the run "%s".', $run) : 'No demo content.');

                return Command::SUCCESS;
            }

            $io->text(sprintf(
                '%d pages (with the ones under them), %d translations, %d versions, %d pageparts%s.',
                $count->get('nodes'),
                $count->get('translations'),
                $count->get('versions'),
                $count->get('pageparts'),
                $count->get('images') > 0 ? sprintf(', %d demo images', $count->get('images')) : '',
            ));
            if ($dryRun) {
                $io->note('Dry run: nothing was removed.');

                return Command::SUCCESS;
            }

            if ($input->isInteractive() && !$io->confirm('Remove them for good?', false)) {
                return Command::SUCCESS;
            }

            $report = $this->purger->purge($run);
        } catch (DemoException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Removed: %d pages, %d translations, %d versions, %d pageparts%s.',
            $report->get('nodes'),
            $report->get('translations'),
            $report->get('versions'),
            $report->get('pageparts'),
            $report->get('images') > 0 ? sprintf(', %d demo images', $report->get('images')) : '',
        ));

        return Command::SUCCESS;
    }
}

<?php

namespace Hgabka\NodeBundle\Command;

use Hgabka\NodeBundle\LinkCheck\BrokenLinkFinder;
use Hgabka\NodeBundle\LinkCheck\LinksCheckedEvent;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:links:check', description: 'Lists the broken links of the content')]
#[AsCronJob(schedule: '30 3 * * *', description: 'hg_node.cron.check_links', title: 'hg_node.cron.check_links_title')]
#[AsCronJob(schedule: '0 4 * * 0', options: '--external', name: 'hgabka:links:check --external', timeout: 7200, requires: 'Symfony\\Component\\HttpClient\\HttpClient', description: 'hg_node.cron.check_links_external', title: 'hg_node.cron.check_links_external_title')]
class CheckLinksCommand extends Command
{
    public function __construct(private readonly BrokenLinkFinder $finder, private readonly ?EventDispatcherInterface $dispatcher = null)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addOption('external', null, InputOption::VALUE_NONE, 'Request the addresses of other sites too (slow); the result is shown in the admin');
    }

    /**
     * @throws InvalidArgumentException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('external')) {
            if (!$this->finder->canCheckExternalLinks()) {
                $io->error('The external links need an HTTP client: composer require symfony/http-client');

                return Command::FAILURE;
            }
            $io->comment(sprintf('%d external addresses checked', $this->finder->checkExternalLinks()));
        }

        $broken = $this->finder->find();
        $this->dispatcher?->dispatch(new LinksCheckedEvent($broken, (bool) $input->getOption('external')));
        if ([] === $broken) {
            $io->success('No broken links');

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($broken as $link) {
            $rows[] = [$link->place->type, $link->place->label, $link->place->status, $link->link, $link->problem->value];
        }
        $io->table(['Type', 'Where', 'Status', 'Link', 'Problem'], $rows);
        $io->warning(sprintf('%d broken links', count($broken)));

        return Command::SUCCESS;
    }
}

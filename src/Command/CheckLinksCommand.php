<?php

namespace Hgabka\NodeBundle\Command;

use Hgabka\NodeBundle\LinkCheck\BrokenLinkFinder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:links:check', description: 'Lists the broken links of the content')]
class CheckLinksCommand extends Command
{
    public function __construct(private readonly BrokenLinkFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('external', null, InputOption::VALUE_NONE, 'Request the addresses of other sites too (slow); the result is shown in the admin');
    }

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

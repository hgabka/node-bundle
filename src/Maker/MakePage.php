<?php

namespace Hgabka\NodeBundle\Maker;

use Hgabka\AutoTranslationBundle\Attribute\Translate;
use Hgabka\HttpCacheBundle\Attribute\HttpCache;
use Hgabka\PagePartBundle\Maker\FieldDefinition;
use Hgabka\PagePartBundle\Maker\FieldPrompter;
use InvalidArgumentException;
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

use function is_string;
use function strlen;

use const PREG_SPLIT_NO_EMPTY;

/**
 * bin/console make:hgabka:page Product
 *
 * Makes a page type: the entity, the admin form and the templates (for a page with pageparts the page template
 * configuration too). It never changes an existing class: the page has to be added to the child types of the pages
 * it can be under by hand, and the maker says how.
 */
final class MakePage extends AbstractMaker
{
    /** @var null|list<FieldDefinition> the fields asked in interact() */
    private ?array $fields = null;

    private ?PageKind $kind = null;

    private ?bool $httpCache = null;

    public function __construct(
        private readonly PageScaffolder $scaffolder = new PageScaffolder(),
        private readonly FieldPrompter $prompter = new FieldPrompter(),
    ) {
    }

    public static function getCommandName(): string
    {
        return 'make:hgabka:page';
    }

    public static function getCommandDescription(): string
    {
        return 'Creates a page type: entity, admin form and templates';
    }

    /**
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'The name of the page type, without the "Page" ending (e.g. <fg=yellow>Product</>)')
            ->addOption('kind', 'k', InputOption::VALUE_REQUIRED, 'content (with pageparts), simple (fields and a template, no pageparts) or folder (holds other pages only)', PageKind::Content->value)
            ->addOption('field', 'f', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A field as name:type[:required][:translate], e.g. <fg=yellow>summary:text:translate</>. Without it the fields are asked')
            ->addOption('http-cache', null, InputOption::VALUE_NEGATABLE, 'Put the HttpCache attribute on the page (by default when the HTTP cache bundle is there)')
            ->addOption('pagepart-config', null, InputOption::VALUE_REQUIRED, 'The pagepart configuration the editor of a content page uses (config/pageparts/<name>.yml)', 'main')
            ->addOption('parent', null, InputOption::VALUE_REQUIRED, 'The class of a page the new one can be under, to say where to add it (e.g. <fg=yellow>App\Entity\Pages\HomePage</>)')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'The name of the page type in the "add page" menu of the admin')
            ->addOption('table-prefix', null, InputOption::VALUE_REQUIRED, 'The prefix of the table name', 'app_')
            ->setHelp('Creates src/Entity/Pages/<Name>Page.php, src/Form/Pages/<Name>PageAdminType.php and templates/Pages/<Name>Page/view.html.twig (and, for a content page, pagetemplate.html.twig and config/pagetemplates/<name>page.yml).')
        ;
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    /**
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     * @throws InvalidArgumentException
     */
    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        if (null === $input->getArgument('name')) {
            $input->setArgument('name', $io->ask('The name of the page type, without the "Page" ending (e.g. Product)', null, static function (?string $value): string {
                $name = self::normalizeName((string) $value);
                if ('' === $name) {
                    throw new InvalidArgumentException('Give a name.');
                }

                return $name;
            }));
        }

        // the kind is asked unless it was given
        if (!$input->hasParameterOption(['--kind', '-k'])) {
            $this->kind = PageKind::from((string) $io->choice('The kind of the page', [
                PageKind::Content->value => 'content: with pageparts',
                PageKind::Simple->value => 'simple: fields and a template of its own',
                PageKind::Folder->value => 'folder: only holds other pages',
            ], PageKind::Content->value));
        }

        $kind = $this->kind ?? PageKind::tryFrom((string) $input->getOption('kind'));
        if (null !== $kind && $kind->hasFields() && [] === $input->getOption('field')) {
            $this->fields = $this->prompter->prompt($io, [], class_exists(Translate::class));
        }

        if (null === $input->getOption('http-cache') && class_exists(HttpCache::class)) {
            $this->httpCache = $io->confirm('Put the HttpCache attribute on the page (cached for the visitors)?', true);
        }
    }

    /**
     * @throws RuntimeCommandException
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $kind = $this->kind ?? PageKind::tryFrom((string) $input->getOption('kind'));
        if (null === $kind) {
            throw new RuntimeCommandException(sprintf('Unknown kind "%s". Kinds: %s.', (string) $input->getOption('kind'), implode(', ', PageKind::values())));
        }

        try {
            $fields = $this->fields ?? array_values(array_map(FieldDefinition::parse(...), (array) $input->getOption('field')));
            $spec = new PageSpec(
                $generator->getRootNamespace(),
                self::normalizeName((string) $input->getArgument('name')),
                $kind,
                $fields,
                (string) $input->getOption('table-prefix'),
                $this->httpCache ?? $input->getOption('http-cache') ?? class_exists(HttpCache::class),
                (string) $input->getOption('pagepart-config'),
            );
        } catch (InvalidArgumentException $e) {
            throw new RuntimeCommandException($e->getMessage());
        }

        $root = $generator->getRootDirectory();
        $files = $this->scaffolder->scaffold($spec);
        foreach ($files as $file) {
            if (file_exists($root . '/' . $file->path)) {
                throw new RuntimeCommandException(sprintf('%s is there already: the maker does not overwrite files.', $file->path));
            }
        }

        foreach ($files as $file) {
            $generator->dumpFile($file->path, $file->contents);
        }
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $this->nextSteps($io, $spec, $root, $input);
    }

    /** "product", "ProductPage", "product list" -> "Product", "ProductList" */
    public static function normalizeName(string $value): string
    {
        $value = preg_replace('/Page$/', '', trim($value)) ?? '';
        $parts = preg_split('/[\s_\-]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(static fn (string $part): string => ucfirst($part), $parts));
    }

    /**
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    private function nextSteps(ConsoleStyle $io, PageSpec $spec, string $root, InputInterface $input): void
    {
        $title = $input->getOption('title');
        $title = is_string($title) && '' !== $title ? $title : ucfirst(strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', ' $1', $spec->name)));

        $parent = $input->getOption('parent');
        $where = 'the <fg=yellow>getPossibleChildTypes()</> of the pages it can be under';
        if (is_string($parent) && str_starts_with(ltrim($parent, '\\'), $spec->rootNamespace . '\\')) {
            $where = 'the <fg=yellow>getPossibleChildTypes()</> of <fg=yellow>' . ltrim($parent, '\\') . '</> (src/' . str_replace('\\', '/', substr(ltrim($parent, '\\'), strlen($spec->rootNamespace) + 1)) . '.php)';
        }

        $steps = [
            'Add this to ' . $where . ': <fg=yellow>' . $this->scaffolder->childTypeEntry($spec, $title) . '</> (and <fg=yellow>use ' . $spec->entityClass() . ';</>)',
            'Make the migration: <fg=yellow>bin/console make:migration</> (or doctrine:migrations:diff)',
        ];
        if ('' !== $this->scaffolder->translations($spec)) {
            $steps[] = 'Add the labels to your translations:';
        }

        $io->text('Next steps:');
        $io->listing($steps);

        if ('' !== $this->scaffolder->translations($spec)) {
            $io->writeln('');
            $io->writeln(rtrim($this->scaffolder->translations($spec)));
            $io->writeln('');
        }

        if ($spec->kind->hasPageParts()) {
            $configured = [] !== array_filter(['yml', 'yaml'], static fn (string $extension): bool => is_file($root . '/' . $spec->configDir . '/pageparts/' . $spec->pagePartConfig . '.' . $extension));
            if (!$configured) {
                $io->warning(sprintf('There is no %s/pageparts/%s.yml: the editor of the page has no pageparts to choose from until you make it (the region of the page template is "%s").', $spec->configDir, $spec->pagePartConfig, $spec->pagePartConfig));
            }
        }
        $io->text('The templates are a start: write their markup and style.');
    }
}

<?php

namespace Hgabka\NodeBundle\Tests\Maker;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use FilesystemIterator;
use Hgabka\NodeBundle\Maker\PageKind;
use Hgabka\NodeBundle\Maker\PageScaffolder;
use Hgabka\NodeBundle\Maker\PageSpec;
use Hgabka\PagePartBundle\Maker\FieldDefinition;
use Hgabka\PagePartBundle\Maker\GeneratedFile;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

use function dirname;

use const PHP_BINARY;

/**
 * The files of a new page type. The content is compared with the files in tests/Maker/snapshots: a failing test
 * means the generated code changed. If it is deliberate, regenerate and commit them with the change:
 *
 *     UPDATE_SNAPSHOTS=1 vendor/bin/phpunit tests/Maker
 *
 * @coversNothing
 */
class PageScaffolderTest extends TestCase
{
    private static int $counter = 0;

    /** @var list<string> */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($directory);
        }
    }

    public function testTheFilesOfEachKind(): void
    {
        $this->assertSame(
            ['src/Entity/Pages/ProductPage.php', 'src/Form/Pages/ProductPageAdminType.php', 'templates/Pages/ProductPage/view.html.twig', 'templates/Pages/ProductPage/pagetemplate.html.twig', 'config/pagetemplates/productpage.yml'],
            array_keys($this->scaffold(new PageSpec('App', 'Product', PageKind::Content)))
        );
        $this->assertSame(
            ['src/Entity/Pages/ProductPage.php', 'src/Form/Pages/ProductPageAdminType.php', 'templates/Pages/ProductPage/view.html.twig'],
            array_keys($this->scaffold(new PageSpec('App', 'Product', PageKind::Simple)))
        );
        $this->assertSame(
            ['src/Entity/Pages/ProductPage.php', 'src/Form/Pages/ProductPageAdminType.php'],
            array_keys($this->scaffold(new PageSpec('App', 'Product', PageKind::Folder))),
            'a folder has no template'
        );
    }

    public function testTheContentIsAsTheSnapshots(): void
    {
        $content = $this->scaffold(new PageSpec('App', 'ProjectList', PageKind::Content, $this->fields(), httpCache: true));
        $this->assertMatchesSnapshot('content_entity.php.txt', $content['src/Entity/Pages/ProjectListPage.php']->contents);
        $this->assertMatchesSnapshot('content_form.php.txt', $content['src/Form/Pages/ProjectListPageAdminType.php']->contents);
        $this->assertMatchesSnapshot('content_view.twig.txt', $content['templates/Pages/ProjectListPage/view.html.twig']->contents);
        $this->assertMatchesSnapshot('content_pagetemplate.twig.txt', $content['templates/Pages/ProjectListPage/pagetemplate.html.twig']->contents);
        $this->assertMatchesSnapshot('content_pagetemplate.yml.txt', $content['config/pagetemplates/projectlistpage.yml']->contents);

        $simple = $this->scaffold(new PageSpec('App', 'Article', PageKind::Simple, $this->fields()));
        $this->assertMatchesSnapshot('simple_entity.php.txt', $simple['src/Entity/Pages/ArticlePage.php']->contents);
        $this->assertMatchesSnapshot('simple_view.twig.txt', $simple['templates/Pages/ArticlePage/view.html.twig']->contents);

        $folder = $this->scaffold(new PageSpec('App', 'Section', PageKind::Folder));
        $this->assertMatchesSnapshot('folder_entity.php.txt', $folder['src/Entity/Pages/SectionPage.php']->contents);
        $this->assertMatchesSnapshot('folder_form.php.txt', $folder['src/Form/Pages/SectionPageAdminType.php']->contents);
    }

    /**
     * @return iterable<string, array{PageKind}>
     */
    public static function kinds(): iterable
    {
        foreach (PageKind::cases() as $kind) {
            yield $kind->value => [$kind];
        }
    }

    #[DataProvider('kinds')]
    public function testEveryGeneratedPhpFileIsValid(PageKind $kind): void
    {
        $fields = $kind->hasFields() ? $this->fields() : [];
        foreach ($this->scaffold(new PageSpec('App', 'Product', $kind, $fields, httpCache: true)) as $path => $file) {
            if (str_ends_with($path, '.php')) {
                $this->assertSame(0, $this->lint($file->contents), $path . ' has a syntax error');
            }
        }
    }

    #[DataProvider('kinds')]
    public function testThePageIsMappedAndKnowsItsParts(PageKind $kind): void
    {
        $fields = $kind->hasFields() ? $this->fields() : [];
        [$namespace, $directory] = $this->load(new PageSpec('App', 'Product', $kind, $fields));
        $class = $namespace . '\Entity\Pages\ProductPage';

        $metadata = new ClassMetadata($class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        new AttributeDriver([$directory . '/src/Entity/Pages'])->loadMetadataForClass($class, $metadata);

        $this->assertSame('app_product_pages', $metadata->getTableName());
        foreach ($fields as $field) {
            $this->assertTrue($metadata->hasField($field->name) || $metadata->hasAssociation($field->name), $field->name . ' is mapped');
        }

        $page = new $class();
        $this->assertSame($namespace . '\Form\Pages\ProductPageAdminType', $page->getDefaultAdminType());
        $this->assertSame([], $page->getPossibleChildTypes());
        $this->assertSame(PageKind::Content === $kind, method_exists($page, 'getPageTemplates'));
        if (PageKind::Content === $kind) {
            $this->assertSame(['productpage'], $page->getPageTemplates());
            $this->assertSame(['main'], $page->getPagePartAdminConfigurations());
        }
        $this->assertSame(PageKind::Folder !== $kind ? 'Pages/ProductPage/view.html.twig' : null, method_exists($page, 'getDefaultView') ? $page->getDefaultView() : null);
    }

    public function testTheFormHasTheFieldsOfThePage(): void
    {
        [$namespace] = $this->load(new PageSpec('App', 'Product', PageKind::Simple, $this->fields()));
        $class = $namespace . '\Form\Pages\ProductPageAdminType';

        $added = [];
        $builder = $this->createStub(FormBuilderInterface::class);
        $builder->method('add')->willReturnCallback(static function (string $name, ?string $type = null, array $options = []) use (&$added, $builder) {
            $added[$name] = [null === $type ? null : basename(str_replace('\\', '/', $type)), $options];

            return $builder;
        });

        new $class()->buildForm($builder, []);

        // "id", "title" and "pageTitle" are the ones of the parent form
        $this->assertSame(['id', 'title', 'pageTitle', 'summary', 'liveUrl', 'thumbnail', 'featured', 'publishedAt', 'position'], array_keys($added));
        $this->assertSame(['TextareaType', ['label' => 'page.product.summary', 'required' => false]], $added['summary']);
        $this->assertTrue($added['position'][1]['required']);
    }

    public function testThePageTemplateConfigurationIsValid(): void
    {
        $files = $this->scaffold(new PageSpec('App', 'ProjectList', PageKind::Content, pagePartConfig: 'sidebar'));

        $config = Yaml::parse($files['config/pagetemplates/projectlistpage.yml']->contents);

        $this->assertSame(['name' => 'Project list page', 'rows' => [['regions' => [['name' => 'sidebar', 'span' => 12]]]], 'template' => 'Pages/ProjectListPage/pagetemplate.html.twig'], $config);
        $this->assertStringContainsString("render_pageparts(page, 'sidebar')", $files['templates/Pages/ProjectListPage/pagetemplate.html.twig']->contents);
    }

    public function testTheSimpleTemplateShowsTheFields(): void
    {
        $files = $this->scaffold(new PageSpec('App', 'Article', PageKind::Simple, [FieldDefinition::parse('summary:text'), FieldDefinition::parse('body:wysiwyg:required')]));
        $twig = new Environment(new ArrayLoader([
            'base.html.twig' => '[{% block title %}{% endblock %}]{% block body %}{% endblock %}',
            'view' => str_replace("{% extends 'base.html.twig' %}", "{% extends 'base.html.twig' %}", $files['templates/Pages/ArticlePage/view.html.twig']->contents),
        ]));
        $twig->addFunction(new \Twig\TwigFunction('get_node_translation_for', static fn (): object => new class {
            public string $title = 'Node title';
        }));

        $html = $twig->render('view', ['page' => new class {
            public ?string $pageTitle = null;

            public string $summary = "a\nb";

            public string $body = '<p>Body</p>';
        }]);

        $this->assertStringContainsString('[Node title]', $html);
        $this->assertStringContainsString('<h1 class="article-page__title">Node title</h1>', $html);
        $this->assertStringContainsString('a<br />' . "\nb", $html);
        $this->assertStringContainsString('<div class="article-page__body"><p>Body</p></div>', $html);
    }

    public function testTheTranslationsAndTheChildTypeEntry(): void
    {
        $scaffolder = new PageScaffolder();
        $spec = new PageSpec('App', 'ProjectList', PageKind::Simple, [FieldDefinition::parse('buttonLabel:string')]);

        $this->assertSame("page:\n    project_list:\n        button_label: Button label\n", $scaffolder->translations($spec));
        $this->assertSame('', $scaffolder->translations(new PageSpec('App', 'Section', PageKind::Folder)));
        $this->assertSame("['name' => 'Project list', 'class' => ProjectListPage::class],", $scaffolder->childTypeEntry($spec, 'Project list'));
        $this->assertSame("['name' => 'It\\'s a page', 'class' => ProjectListPage::class],", $scaffolder->childTypeEntry($spec, "It's a page"));
    }

    /**
     * @return iterable<string, array{callable(): PageSpec, string}>
     */
    public static function invalidSpecs(): iterable
    {
        yield 'a lowercase name' => [static fn (): PageSpec => new PageSpec('App', 'product', PageKind::Content), 'not a page name'];
        yield 'fields on a folder' => [static fn (): PageSpec => new PageSpec('App', 'Section', PageKind::Folder, [FieldDefinition::parse('a:string')]), 'no fields'];
        yield 'a field twice' => [static fn (): PageSpec => new PageSpec('App', 'Product', PageKind::Simple, [FieldDefinition::parse('a:string'), FieldDefinition::parse('a:text')]), 'twice'];
        yield 'a bad config name' => [static fn (): PageSpec => new PageSpec('App', 'Product', PageKind::Content, pagePartConfig: '../x'), 'pagepart configuration'];
    }

    /**
     * @param callable(): PageSpec $make
     */
    #[DataProvider('invalidSpecs')]
    public function testInvalidSpecs(callable $make, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $make();
    }

    /**
     * @return list<FieldDefinition>
     */
    private function fields(): array
    {
        return array_map(FieldDefinition::parse(...), ['summary:text:translate', 'liveUrl:url', 'thumbnail:media', 'featured:boolean', 'publishedAt:datetime', 'position:integer:required']);
    }

    /**
     * @return array<string, GeneratedFile> by the path
     */
    private function scaffold(PageSpec $spec): array
    {
        $files = [];
        foreach (new PageScaffolder()->scaffold($spec) as $file) {
            $files[$file->path] = $file;
        }

        return $files;
    }

    /**
     * Writes the files into a temporary project and loads the classes, in a namespace of their own.
     *
     * @return array{string, string} the root namespace, the directory
     */
    private function load(PageSpec $spec): array
    {
        $namespace = 'HgPageMakerTest' . ++self::$counter;
        $spec = new PageSpec($namespace, $spec->name, $spec->kind, $spec->fields, $spec->tablePrefix, $spec->httpCache, $spec->pagePartConfig);
        $directory = sys_get_temp_dir() . '/hg_page_maker_' . bin2hex(random_bytes(4));
        $this->directories[] = $directory;

        $paths = [];
        foreach (new PageScaffolder()->scaffold($spec) as $file) {
            @mkdir(dirname($directory . '/' . $file->path), 0o777, true);
            file_put_contents($directory . '/' . $file->path, $file->contents);
            if (str_ends_with($file->path, '.php')) {
                $paths[] = $directory . '/' . $file->path;
            }
        }
        foreach ($paths as $path) {
            require_once $path;
        }

        return [$namespace, $directory];
    }

    private function lint(string $contents): int
    {
        $file = tempnam(sys_get_temp_dir(), 'hg_lint');
        file_put_contents($file, $contents);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        unlink($file);

        return $code;
    }

    private function assertMatchesSnapshot(string $name, string $actual): void
    {
        $file = __DIR__ . '/snapshots/' . $name;

        if ('' !== (string) getenv('UPDATE_SNAPSHOTS')) {
            file_put_contents($file, $actual);
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertFileExists($file, 'Missing snapshot, generate it with UPDATE_SNAPSHOTS=1');
        $this->assertSame(file_get_contents($file), $actual, 'The generated ' . $name . ' changed (see the class comment).');
    }
}

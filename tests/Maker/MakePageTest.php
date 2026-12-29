<?php

namespace Hgabka\NodeBundle\Tests\Maker;

use FilesystemIterator;
use Hgabka\HttpCacheBundle\Attribute\HttpCache;
use Hgabka\NodeBundle\Maker\MakePage;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @coversNothing
 */
class MakePageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hg_make_page_' . bin2hex(random_bytes(4));
        mkdir($this->root . '/config/pageparts', 0o777, true);
    }

    protected function tearDown(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    public function testItMakesAContentPageFromTheOptions(): void
    {
        file_put_contents($this->root . '/config/pageparts/main.yml', "name: Main\n");

        $result = $this->make(['name' => 'product', '--field' => ['summary:text'], '--parent' => 'App\Entity\Pages\HomePage', '--title' => 'Termék', '--no-http-cache' => true]);

        $this->assertSame(
            ['src/Entity/Pages/ProductPage.php', 'src/Form/Pages/ProductPageAdminType.php', 'templates/Pages/ProductPage/view.html.twig', 'templates/Pages/ProductPage/pagetemplate.html.twig', 'config/pagetemplates/productpage.yml'],
            array_keys($result['files'])
        );
        $this->assertStringContainsString('class ProductPage extends AbstractPage implements HasPageTemplateInterface', $result['files']['src/Entity/Pages/ProductPage.php']);
        $this->assertStringNotContainsString('HttpCache', $result['files']['src/Entity/Pages/ProductPage.php']);

        // the next steps: where to add the page, the migration, the labels
        $this->assertStringContainsString("['name' => 'Termék', 'class' => ProductPage::class],", $result['output']);
        $this->assertStringContainsString('App\Entity\Pages\HomePage (src/Entity/Pages/HomePage.php)', $result['output']);
        $this->assertStringContainsString('make:migration', $result['output']);
        $this->assertStringContainsString("page:\n    product:\n        summary: Summary", $result['output']);
        $this->assertStringNotContainsString('no config/pageparts', $result['output']);
    }

    public function testThePagePartConfigurationIsMissed(): void
    {
        $result = $this->make(['name' => 'Product', '--pagepart-config' => 'sidebar']);

        $this->assertStringContainsString('There is no config/pageparts/sidebar.yml', $result['output']);
    }

    public function testAFolderPageHasNoFieldsOrTemplates(): void
    {
        $result = $this->make(['name' => 'Section', '--kind' => 'folder']);

        $this->assertSame(['src/Entity/Pages/SectionPage.php', 'src/Form/Pages/SectionPageAdminType.php'], array_keys($result['files']));
    }

    public function testTheNameIsNormalized(): void
    {
        $this->assertSame('Product', MakePage::normalizeName('product'));
        $this->assertSame('Product', MakePage::normalizeName('ProductPage'));
        $this->assertSame('ProductList', MakePage::normalizeName('product list'));
        $this->assertSame('ProductList', MakePage::normalizeName('product_list'));
        $this->assertSame('', MakePage::normalizeName('Page'));
    }

    public function testItDoesNotOverwriteAnything(): void
    {
        mkdir($this->root . '/templates/Pages/ProductPage', 0o777, true);
        file_put_contents($this->root . '/templates/Pages/ProductPage/view.html.twig', 'mine');

        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessage('templates/Pages/ProductPage/view.html.twig is there already');

        $this->make(['name' => 'Product']);
    }

    public function testWrongInputIsAnErrorBeforeAnythingIsWritten(): void
    {
        foreach ([
            [['name' => 'Product', '--kind' => 'blog'], 'Unknown kind "blog"'],
            [['name' => 'Product', '--field' => ['a:varchar']], 'Unknown field type'],
            [['name' => 'Section', '--kind' => 'folder', '--field' => ['a:string']], 'no fields'],
        ] as [$arguments, $message]) {
            try {
                $this->make($arguments);
                $this->fail('An error was expected: ' . $message);
            } catch (RuntimeCommandException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testTheKindAndTheFieldsAreAsked(): void
    {
        // the name; the kind (the number of "simple"); a field (name, type, required) and an empty name to stop
        $result = $this->make([], $this->withCacheAnswer(['article', 'simple', 'headline', '', 'yes', '']));

        $this->assertSame(['src/Entity/Pages/ArticlePage.php', 'src/Form/Pages/ArticlePageAdminType.php', 'templates/Pages/ArticlePage/view.html.twig'], array_keys($result['files']));
        $this->assertStringContainsString("#[ORM\\Column(name: 'headline', type: 'string', length: 255, nullable: false)]", $result['files']['src/Entity/Pages/ArticlePage.php']);
    }

    public function testAGivenKindIsNotAsked(): void
    {
        // the name, then straight to the fields: the kind came with the option
        $result = $this->make(['--kind' => 'simple'], $this->withCacheAnswer(['article', 'headline', '', 'no', '']));

        $this->assertCount(3, $result['files']);
    }

    /**
     * Runs the maker as the make command does (interact, then generate) with a generator that only records.
     *
     * @param array<string, mixed> $arguments the arguments and options, as for the command line
     * @param null|list<string>    $answers   the answers to the questions; null: not interactive
     *
     * @return array{files: array<string, string>, output: string}
     */
    private function make(array $arguments, ?array $answers = null): array
    {
        $maker = new MakePage();
        $command = new Command(MakePage::getCommandName());
        $maker->configureCommand($command, new InputConfiguration());

        $input = new ArrayInput($arguments, $command->getDefinition());
        $output = new BufferedOutput();
        if (null !== $answers) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, implode("\n", $answers) . "\n");
            rewind($stream);
            $input->setStream($stream);
        }
        $input->setInteractive(null !== $answers);
        $io = new ConsoleStyle($input, $output);

        $files = [];
        $generator = $this->createStub(Generator::class);
        $generator->method('getRootNamespace')->willReturn('App');
        $generator->method('getRootDirectory')->willReturn($this->root);
        $generator->method('dumpFile')->willReturnCallback(static function (string $path, string $contents) use (&$files): void {
            $files[$path] = $contents;
        });

        if (null !== $answers) {
            $maker->interact($input, $io, $command);
        }
        $maker->generate($input, $io, $generator);

        return ['files' => $files, 'output' => $output->fetch()];
    }

    /**
     * The last question is about the HttpCache attribute, if the HTTP cache bundle is there.
     *
     * @param list<string> $answers
     *
     * @return list<string>
     */
    private function withCacheAnswer(array $answers): array
    {
        return class_exists(HttpCache::class) ? [...$answers, 'yes'] : $answers;
    }
}

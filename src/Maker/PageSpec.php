<?php

namespace Hgabka\NodeBundle\Maker;

use Hgabka\PagePartBundle\Maker\FieldDefinition;
use InvalidArgumentException;

/**
 * What the maker is asked to make: a page type and its fields.
 */
final readonly class PageSpec
{
    /**
     * @param string                $name           the name without the "Page" ending, e.g. "Content", "ProjectList"
     * @param list<FieldDefinition> $fields
     * @param string                $tablePrefix    the table is "<prefix><snake name>_pages"
     * @param string                $pagePartConfig the pagepart configuration the editor of the page uses (config/pageparts/<name>.yml);
     *                                              it is the name of the region of the page template too
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $rootNamespace,
        public string $name,
        public PageKind $kind,
        public array $fields = [],
        public string $tablePrefix = 'app_',
        public bool $httpCache = false,
        public string $pagePartConfig = 'main',
        public string $srcDir = 'src',
        public string $templatesDir = 'templates',
        public string $configDir = 'config',
    ) {
        if (1 !== preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a page name: use UpperCamelCase, e.g. "Content" or "ProjectList".', $name));
        }

        if (!$kind->hasFields() && [] !== $fields) {
            throw new InvalidArgumentException('A folder page has no fields of its own.');
        }

        if (1 !== preg_match('/^[a-z][a-z0-9_]*$/', $pagePartConfig)) {
            throw new InvalidArgumentException(sprintf('"%s" is not the name of a pagepart configuration.', $pagePartConfig));
        }

        $names = [];
        foreach ($fields as $field) {
            if (isset($names[$field->name])) {
                throw new InvalidArgumentException(sprintf('The field "%s" is there twice.', $field->name));
            }
            $names[$field->name] = true;
        }
    }

    /** "Content" -> "content", "ProjectList" -> "project_list" */
    public function snake(): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $this->name));
    }

    public function className(): string
    {
        return $this->name . 'Page';
    }

    public function entityClass(): string
    {
        return $this->rootNamespace . '\Entity\Pages\\' . $this->className();
    }

    public function formClass(): string
    {
        return $this->rootNamespace . '\Form\Pages\\' . $this->className() . 'AdminType';
    }

    /** the template the page is shown with */
    public function view(): string
    {
        return 'Pages/' . $this->className() . '/view.html.twig';
    }

    public function pageTemplateView(): string
    {
        return 'Pages/' . $this->className() . '/pagetemplate.html.twig';
    }

    /** the name of the page template configuration (config/pagetemplates/<name>.yml) */
    public function pageTemplateName(): string
    {
        return strtolower($this->name) . 'page';
    }

    public function table(): string
    {
        return $this->tablePrefix . $this->snake() . '_pages';
    }

    /** "page.project_list.heading" */
    public function translationKey(FieldDefinition $field): string
    {
        return 'page.' . $this->snake() . '.' . $field->snake();
    }

    /** the block of the css classes: "project-list-page" */
    public function cssBlock(): string
    {
        return str_replace('_', '-', $this->snake()) . '-page';
    }
}

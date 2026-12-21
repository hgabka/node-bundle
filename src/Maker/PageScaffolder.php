<?php

namespace Hgabka\NodeBundle\Maker;

use Hgabka\PagePartBundle\Maker\FieldRenderer;
use Hgabka\PagePartBundle\Maker\GeneratedFile;

use function strlen;

/**
 * The files of a new page type: the entity, its admin form, its templates and, for a page with pageparts, the page
 * template configuration. It only builds the content (nothing is written here), so it can be tested without a
 * project.
 */
final class PageScaffolder
{
    public function __construct(private readonly FieldRenderer $renderer = new FieldRenderer())
    {
    }

    /**
     * @return list<GeneratedFile>
     */
    public function scaffold(PageSpec $spec): array
    {
        $files = [
            new GeneratedFile($this->classPath($spec, $spec->entityClass()), $this->entity($spec)),
            new GeneratedFile($this->classPath($spec, $spec->formClass()), $this->form($spec)),
        ];

        if ($spec->kind->hasView()) {
            $files[] = new GeneratedFile($spec->templatesDir . '/' . $spec->view(), $this->view($spec));
        }

        if ($spec->kind->hasPageParts()) {
            $files[] = new GeneratedFile($spec->templatesDir . '/' . $spec->pageTemplateView(), $this->pageTemplate($spec));
            $files[] = new GeneratedFile($spec->configDir . '/pagetemplates/' . $spec->pageTemplateName() . '.yml', $this->pageTemplateConfig($spec));
        }

        return $files;
    }

    /**
     * The labels of the form as a block for the translation file ("page: project: summary: Summary"), empty without fields.
     */
    public function translations(PageSpec $spec): string
    {
        if ([] === $spec->fields) {
            return '';
        }

        $lines = ['page:', '    ' . $spec->snake() . ':'];
        foreach ($spec->fields as $field) {
            $lines[] = '        ' . $field->snake() . ': ' . $this->renderer->humanize($field->name);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * The entry for the getPossibleChildTypes() of the page the new one can be under.
     */
    public function childTypeEntry(PageSpec $spec, string $title): string
    {
        return "['name' => '" . str_replace("'", "\\'", $title) . "', 'class' => " . $spec->className() . '::class],';
    }

    private function classPath(PageSpec $spec, string $class): string
    {
        // App\Entity\Pages\ContentPage -> src/Entity/Pages/ContentPage.php
        return $spec->srcDir . '/' . str_replace('\\', '/', substr($class, strlen($spec->rootNamespace) + 1)) . '.php';
    }

    private function entity(PageSpec $spec): string
    {
        $uses = [$spec->formClass(), 'Doctrine\ORM\Mapping as ORM', $spec->kind->parentClass()];
        if ($spec->httpCache) {
            $uses[] = 'Hgabka\HttpCacheBundle\Attribute\HttpCache';
        }
        if ($spec->kind->hasPageParts()) {
            $uses[] = 'Hgabka\PagePartBundle\Helper\HasPageTemplateInterface';
        }
        foreach ($spec->fields as $field) {
            $uses = [...$uses, ...$this->renderer->entityUses($field)];
        }

        $out = "<?php\n\nnamespace " . $this->renderer->namespaceOf($spec->entityClass()) . ";\n\n" . $this->renderer->uses($uses) . "\n";
        $out .= "#[ORM\\Entity]\n#[ORM\\Table(name: '" . $spec->table() . "')]\n";
        if ($spec->httpCache) {
            $out .= "#[HttpCache]\n";
        }
        $out .= 'class ' . $spec->className() . ' extends ' . $this->renderer->shortName($spec->kind->parentClass());
        $out .= $spec->kind->hasPageParts() ? " implements HasPageTemplateInterface\n{\n" : "\n{\n";

        $properties = [];
        $methods = [];
        foreach ($spec->fields as $field) {
            $properties[] = $this->renderer->property($field);
            $methods[] = $this->renderer->accessors($field);
        }

        $methods[] = "    public function getDefaultAdminType(): string\n    {\n        return " . $spec->className() . "AdminType::class;\n    }";
        $methods[] = "    /**\n     * @return array<array<string, mixed>>\n     */\n    public function getPossibleChildTypes(): array\n    {\n        return [];\n    }";
        if ($spec->kind->hasPageParts()) {
            $methods[] = "    /**\n     * @return string[]\n     */\n    public function getPagePartAdminConfigurations(): array\n    {\n        return ['" . $spec->pagePartConfig . "'];\n    }";
            $methods[] = "    /**\n     * @return string[]\n     */\n    public function getPageTemplates(): array\n    {\n        return ['" . $spec->pageTemplateName() . "'];\n    }";
        }
        if ($spec->kind->hasView()) {
            $methods[] = "    public function getDefaultView(): string\n    {\n        return '" . $spec->view() . "';\n    }";
        }

        return $out . ([] === $properties ? '' : implode("\n\n", $properties) . "\n\n") . implode("\n\n", $methods) . "\n}\n";
    }

    private function form(PageSpec $spec): string
    {
        $uses = [$spec->entityClass(), 'Hgabka\NodeBundle\Form\PageAdminType', 'Symfony\Component\OptionsResolver\OptionsResolver'];
        if ([] !== $spec->fields) {
            $uses[] = 'Symfony\Component\Form\FormBuilderInterface';
        }
        foreach ($spec->fields as $field) {
            $uses[] = $field->type->formType();
        }

        $out = "<?php\n\nnamespace " . $this->renderer->namespaceOf($spec->formClass()) . ";\n\n" . $this->renderer->uses($uses) . "\n";
        $out .= 'class ' . $spec->className() . "AdminType extends PageAdminType\n{\n";

        if ([] !== $spec->fields) {
            $out .= "    public function buildForm(FormBuilderInterface \$builder, array \$options): void\n    {\n        parent::buildForm(\$builder, \$options);\n\n";
            foreach ($spec->fields as $field) {
                $out .= $this->renderer->formField($field, $spec->translationKey($field));
            }
            $out .= "    }\n\n";
        }

        $out .= "    public function configureOptions(OptionsResolver \$resolver): void\n    {\n        \$resolver->setDefaults([\n            'data_class' => " . $spec->className() . "::class,\n        ]);\n    }\n\n";
        $out .= "    public function getBlockPrefix(): string\n    {\n        return '" . strtolower($spec->className()) . "';\n    }\n}\n";

        return $out;
    }

    private function view(PageSpec $spec): string
    {
        $body = $spec->kind->hasPageParts()
            ? "    {{ render_pagetemplate(page) }}\n"
            : $this->simpleBody($spec);

        return "{% extends 'base.html.twig' %}\n\n"
            . "{% block title %}{{ page.pageTitle ?: get_node_translation_for(page).title }}{% endblock %}\n\n"
            . "{% block body %}\n" . $body . "{% endblock %}\n";
    }

    private function simpleBody(PageSpec $spec): string
    {
        $block = $spec->cssBlock();
        $lines = ['    <div class="' . $block . '">', '        <h1 class="' . $block . '__title">{{ page.pageTitle ?: get_node_translation_for(page).title }}</h1>'];
        foreach ($spec->fields as $field) {
            foreach ($this->renderer->markup($field, 'page', $block) as $line) {
                $lines[] = '    ' . $line;
            }
        }
        $lines[] = '    </div>';

        return implode("\n", $lines) . "\n";
    }

    private function pageTemplate(PageSpec $spec): string
    {
        $block = $spec->cssBlock();
        $lines = [
            '{% set nt = get_node_translation_for(page) %}',
            '<div id="page-{{ nt.slug }}" class="' . $block . '">',
            '    <h1 class="' . $block . '__title">{{ page.pageTitle ?: nt.title }}</h1>',
        ];
        foreach ($spec->fields as $field) {
            $lines = [...$lines, ...$this->renderer->markup($field, 'page', $block)];
        }
        $lines[] = '    <div class="' . $block . '__body">';
        $lines[] = "        {{ render_pageparts(page, '" . $spec->pagePartConfig . "') }}";
        $lines[] = '    </div>';
        $lines[] = '</div>';

        return implode("\n", $lines) . "\n";
    }

    private function pageTemplateConfig(PageSpec $spec): string
    {
        return 'name: "' . $this->renderer->humanize($spec->name) . " page\"\n"
            . "rows:\n"
            . "    - regions:\n"
            . '        - { name: "' . $spec->pagePartConfig . "\", span: 12 }\n"
            . 'template: "' . $spec->pageTemplateView() . "\"\n";
    }
}

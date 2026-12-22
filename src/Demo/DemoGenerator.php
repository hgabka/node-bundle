<?php

namespace Hgabka\NodeBundle\Demo;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Exception;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Helper\Services\PageCreatorService;
use Hgabka\PagePartBundle\Helper\HasPagePartsInterface;
use Hgabka\PagePartBundle\Helper\PagePartInterface;
use Hgabka\PagePartBundle\Helper\Services\PagePartCreatorService;
use Hgabka\PagePartBundle\PagePartConfigurationReader\PagePartConfigurationReaderInterface;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;
use Throwable;

use function count;
use function in_array;
use function is_string;

/**
 * Makes demo (test) content: pages of the types of the project with sample content in every language, and
 * pageparts in their regions, under a page of the tree. The pages are marked ("demo-<run>-<n>" internal name), so the
 * DemoPurger can remove exactly them.
 *
 * It uses what the CMS has for it, the PageCreatorService and the PagePartCreatorService, so the pages are as the
 * ones of the admin (versions, ACL, SEO, slugs).
 */
readonly class DemoGenerator
{
    public function __construct(
        private EntityManagerInterface $em,
        private PageCreatorService $pageCreator,
        private PagePartCreatorService $pagePartCreator,
        private PagePartConfigurationReaderInterface $pagePartConfiguration,
        private HgabkaUtils $utils,
        private ?DemoMedia $demoMedia = null,
    ) {
    }

    /**
     * Checks the options against the project and plans the pages with their titles. Writes nothing.
     *
     * @throws DemoException
     * @throws ParameterNotFoundException
     */
    public function plan(DemoOptions $options): DemoPlan
    {
        $available = $this->utils->getAvailableLocales();
        $unknown = array_diff($options->locales, $available);
        if ([] !== $options->locales && [] !== $unknown) {
            throw new DemoException(sprintf('The language "%s" is not enabled (enabled: %s).', reset($unknown), implode(', ', $available)));
        }
        if ([] === $options->locales) {
            throw new DemoException('There is no language to make the pages in.');
        }

        $parent = $this->parentNode($options->parent);
        $allowed = $options->ignoreChildTypes ? null : $this->allowedChildren($parent, $options->locales[0]);

        $lorem = new Lorem($options->seed);
        $pages = [];
        $number = 0;
        foreach ($options->pages as ['class' => $class, 'count' => $count]) {
            $this->assertPageClass($class);
            if (null !== $allowed && !in_array($class, $allowed, true)) {
                throw new DemoException(sprintf('"%s" cannot be under the page "%s" (it allows: %s). Another --parent, or --ignore-child-types.', $class, $parent->getInternalName() ?? '#' . $parent->getId(), [] === $allowed ? 'nothing' : implode(', ', $allowed)));
            }

            for ($i = 0; $i < $count; ++$i) {
                ++$number;
                $titles = [];
                foreach ($options->locales as $locale) {
                    $titles[$locale] = $lorem->title($locale);
                }
                /** @var class-string<HasNodeInterface> $class */
                $pages[] = new PlannedPage($class, $options->prefix() . $number, $titles);
            }
        }

        return new DemoPlan($options, $parent, $pages, $lorem);
    }

    /**
     * Makes the pages of the plan.
     *
     * @param null|callable(string): void $progress
     *
     * @throws DemoException
     * @throws Exception
     * @throws LogicException
     * @throws ORMException
     */
    public function build(DemoPlan $plan, ?callable $progress = null): DemoReport
    {
        $report = new DemoReport();
        $options = $plan->options;
        $images = null;
        $values = new ValueGenerator(
            $plan->lorem,
            function () use (&$images, $plan, $options, $report): ?Media {
                if (!$options->media || null === $this->demoMedia || !$this->demoMedia->isAvailable()) {
                    return null;
                }
                if (null === $images) {
                    $images = $this->demoMedia->images(3);
                    $report->add('images', count($images));
                }

                return [] === $images ? null : $plan->lorem->pick($images);
            },
            function (string $class) use ($plan): ?object {
                try {
                    $existing = $this->em->getRepository($class)->findBy([], null, 25);
                } catch (Throwable) {
                    return null;
                }

                return [] === $existing ? null : $plan->lorem->pick($existing);
            },
        );

        foreach ($plan->pages as $planned) {
            $node = $this->createPage($plan, $planned, $values);
            $report->add('pages');
            $report->add('translations', count($options->locales));

            foreach ($options->locales as $locale) {
                $report->add('pageparts', $this->fillPageParts($node, $locale, $plan, $values));
            }

            if (null !== $progress) {
                $progress(sprintf('%s: %s', $planned->internalName, $planned->titles[$options->locales[0]]));
            }
        }

        return $report;
    }

    /**
     * @throws DemoException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     */
    private function createPage(DemoPlan $plan, PlannedPage $planned, ValueGenerator $values): Node
    {
        $options = $plan->options;
        $class = $planned->class;
        /** @var HasNodeInterface $page */
        $page = new $class();
        $metadata = $this->em->getClassMetadata($class);
        $page->setTitle($planned->titles[$options->locales[0]]);

        $translations = [];
        foreach ($options->locales as $locale) {
            $translations[] = [
                'language' => $locale,
                'callback' => static function (HasNodeInterface $page, $translation, $seo) use ($values, $metadata, $locale, $planned, $plan): void {
                    $values->fill($page, $metadata, $locale);
                    $title = $planned->titles[$locale];
                    $translation->setTitle($title);
                    $translation->setSlug(Lorem::slug($title));
                    $seo?->setMetaTitle($title)->setMetaDescription($plan->lorem->sentence($locale));
                },
            ];
        }

        try {
            return $this->pageCreator->createPage($page, $translations, [
                'parent' => $plan->parent,
                'page_internal_name' => $planned->internalName,
                'set_online' => $options->online,
                'creator' => $options->creator,
            ]);
        } catch (InvalidArgumentException $e) {
            throw new DemoException($e->getMessage() . ' (the user that makes the pages: --creator)', 0, $e);
        }
    }

    /**
     * @throws Exception
     * @throws ORMException
     *
     * @return int the number of pageparts made
     */
    private function fillPageParts(Node $node, string $locale, DemoPlan $plan, ValueGenerator $values): int
    {
        $page = $node->getNodeTranslation($locale, true)?->getRef($this->em);
        if (!$page instanceof HasPagePartsInterface) {
            return 0;
        }

        $made = 0;
        foreach ($this->pagePartConfiguration->getPagePartAdminConfigurators($page) as $configurator) {
            $context = $configurator->getContext();
            $types = array_values(array_filter(
                array_column($configurator->getPossiblePagePartTypes() ?? [], 'class'),
                static fn (mixed $class): bool => is_string($class) && class_exists($class) && is_a($class, PagePartInterface::class, true) && new ReflectionClass($class)->isInstantiable()
            ));
            if (null === $context || [] === $types) {
                continue;
            }

            $count = $plan->lorem->int($plan->options->minParts, $plan->options->maxParts);
            for ($i = 0; $i < $count; ++$i) {
                $class = $plan->lorem->pick($types);
                $pagePart = new $class();
                $values->fill($pagePart, $this->em->getClassMetadata($class), $locale);
                $this->pagePartCreator->addPagePartToPage($node, $pagePart, $locale, $context);
                ++$made;
            }
        }

        return $made;
    }

    /**
     * @throws DemoException
     */
    private function parentNode(int|string|null $parent): Node
    {
        $repository = $this->em->getRepository(Node::class);
        $parent ??= 'homepage';

        $node = is_int($parent) || ctype_digit($parent)
            ? $repository->find((int) $parent)
            : $repository->findOneBy(['internalName' => $parent]);

        if (!$node instanceof Node || $node->isDeleted()) {
            throw new DemoException(sprintf('There is no page "%s" to put the demo pages under (--parent: the id or the internal name of a page).', (string) $parent));
        }

        return $node;
    }

    /**
     * @return null|list<string> the page classes the parent allows; null: unknown (the page of the parent cannot be read)
     */
    private function allowedChildren(Node $parent, string $locale): ?array
    {
        $page = $parent->getNodeTranslation($locale, true)?->getRef($this->em);
        if (!$page instanceof HasNodeInterface) {
            return null;
        }

        $classes = [];
        foreach ($page->getPossibleChildTypes() as $type) {
            if (isset($type['class']) && is_string($type['class'])) {
                $classes[] = ltrim($type['class'], '\\');
            }
        }

        return $classes;
    }

    /**
     * @throws DemoException
     */
    private function assertPageClass(string $class): void
    {
        if (!class_exists($class) || !is_a($class, HasNodeInterface::class, true)) {
            throw new DemoException(sprintf('"%s" is not a page type: it has to be a class implementing HasNodeInterface.', $class));
        }
        if (!new ReflectionClass($class)->isInstantiable()) {
            throw new DemoException(sprintf('"%s" is abstract: name a page type of the project.', $class));
        }
    }
}

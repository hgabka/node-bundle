<?php

namespace Hgabka\NodeBundle\ContentCheck;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function in_array;

/**
 * What is missing from the public pages: meta description, alternative text of the images, translations.
 */
readonly class ContentChecker
{
    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urlGenerator,
        private HgabkaUtils $utils,
        private ImageAltChecker $images,
    ) {
    }

    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ParameterNotFoundException
     *
     * @return list<PageReport>
     */
    public function check(): array
    {
        /** @var array<int, array<string, NodeTranslation>> $nodes the online translations of the nodes */
        $nodes = [];
        foreach ($this->em->getRepository(NodeTranslation::class)->findBy(['online' => true]) as $translation) {
            $node = $translation->getNode();
            if (null !== $node && !$node->isDeleted()) {
                $nodes[(int) $node->getId()][(string) $translation->getLang()] = $translation;
            }
        }

        $locales = array_filter($this->utils->getAvailableLocales());
        $reports = [];

        foreach ($nodes as $nodeId => $translations) {
            $first = true;
            foreach ($translations as $locale => $translation) {
                $page = $translation->getRef($this->em);
                // a structure node has no page of its own
                if (null === $page || $page->isStructureNode()) {
                    continue;
                }

                $issues = $this->checkPage($page);

                // listed once for the node, not for each of its languages
                if ($first) {
                    foreach (array_diff($locales, array_keys($translations)) as $missing) {
                        $issues[] = new ContentIssue(ContentIssue::TRANSLATION, $missing);
                    }
                    $first = false;
                }

                if ([] !== $issues) {
                    $reports[] = new PageReport(
                        (string) $translation->getTitle(),
                        $locale,
                        $this->urlGenerator->generate('HgabkaNodeBundle_nodes_edit', ['id' => $nodeId, '_locale' => $locale]),
                        $issues,
                    );
                }
            }
        }

        usort($reports, static fn (PageReport $a, PageReport $b) => [$a->title, $a->locale] <=> [$b->title, $b->locale]);

        return $reports;
    }

    /**
     * @return list<ContentIssue>
     */
    private function checkPage(HasNodeInterface $page): array
    {
        $issues = [];
        $class = $this->em->getClassMetadata($page::class)->getName();

        $seo = $this->em->getRepository(Seo::class)->findOneBy(['refId' => $page->getId(), 'refEntityName' => $class]);
        // a page kept out of the search engines needs no description
        if (!str_contains((string) $seo?->getMetaRobots(), 'noindex') && '' === trim((string) $seo?->getMetaDescription())) {
            $issues[] = new ContentIssue(ContentIssue::META_DESCRIPTION);
        }

        $files = $this->imagesWithoutAlt($page);
        foreach ($this->em->getRepository(PagePartRef::class)->findBy(['pageId' => $page->getId(), 'pageEntityname' => $class]) as $ref) {
            $pagePart = $ref->getPagePart($this->em);
            if (null === $pagePart) {
                continue;
            }

            // the image page part and the ones like it
            if (method_exists($pagePart, 'getAltText') && method_exists($pagePart, 'getMedia')) {
                $media = $pagePart->getMedia();
                if ($media instanceof Media && '' === trim((string) $pagePart->getAltText())) {
                    $files[] = (string) $media->getOriginalFilename();
                }
            }

            array_push($files, ...$this->imagesWithoutAlt($pagePart));
        }

        foreach (array_unique($files) as $file) {
            $issues[] = new ContentIssue(ContentIssue::IMAGE_ALT, $file);
        }

        return $issues;
    }

    /**
     * @return list<string>
     */
    private function imagesWithoutAlt(object $entity): array
    {
        $metadata = $this->em->getClassMetadata($entity::class);
        $files = [];
        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (in_array($mapping->type, ['string', 'text'], true)) {
                array_push($files, ...$this->images->findInHtml((string) $metadata->getFieldValue($entity, $field)));
            }
        }

        return $files;
    }
}

<?php

namespace Hgabka\NodeBundle\LinkCheck;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * Checks the links which point into the site, without requesting them.
 */
class InternalLinkChecker
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RouterInterface $router,
        private readonly string $publicDir,
    ) {
    }

    public function check(string $link): ?LinkProblem
    {
        if (preg_match('/^\[(?:[a-z_A-Z]+:)?(NT|M)(\d+)\]/', $link, $matches)) {
            return 'M' === $matches[1] ? $this->checkMedia((int) $matches[2]) : $this->checkTranslation($this->em->find(NodeTranslation::class, (int) $matches[2]));
        }

        return $this->checkPath((string) preg_replace('/[?#].*$/', '', $link));
    }

    private function checkMedia(int $id): ?LinkProblem
    {
        $media = $this->em->find(Media::class, $id);

        return match (true) {
            null === $media => LinkProblem::Missing,
            $media->isDeleted() => LinkProblem::Deleted,
            default => null,
        };
    }

    private function checkTranslation(?NodeTranslation $translation): ?LinkProblem
    {
        return match (true) {
            null === $translation => LinkProblem::Missing,
            true === $translation->getNode()?->isDeleted() => LinkProblem::Deleted,
            !$translation->isOnline() => LinkProblem::Offline,
            default => null,
        };
    }

    private function checkPath(string $path): ?LinkProblem
    {
        if ('' === $path || '/' === $path) {
            return null;
        }

        $decoded = rawurldecode($path);
        if (!str_contains($decoded, '..') && file_exists($this->publicDir . $decoded)) {
            return null;
        }

        // the uploads are served by the web server: without the file there is nothing there
        if (str_starts_with($decoded, '/uploads/')) {
            return LinkProblem::Missing;
        }

        try {
            // the redirects of the admin are routes too
            $parameters = $this->router->match($path);
        } catch (MethodNotAllowedException) {
            return null;
        } catch (ResourceNotFoundException) {
            return LinkProblem::Missing;
        }

        if ('_slug' !== ($parameters['_route'] ?? null)) {
            return null;
        }

        // the route of the pages matches every address: there has to be a page behind it
        $criteria = ['url' => trim(rawurldecode((string) ($parameters['url'] ?? '')), '/')];
        if (isset($parameters['_locale'])) {
            $criteria['lang'] = $parameters['_locale'];
        }

        $problem = LinkProblem::Missing;
        foreach ($this->em->getRepository(NodeTranslation::class)->findBy($criteria) as $translation) {
            $problem = $this->checkTranslation($translation);
            if (null === $problem) {
                break;
            }
        }

        return $problem;
    }
}

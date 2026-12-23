<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Compare\FieldChange;
use Hgabka\NodeBundle\Compare\FieldComparer;
use Hgabka\NodeBundle\Compare\HtmlDiffer;
use Hgabka\NodeBundle\Compare\VersionOrder;
use Hgabka\NodeBundle\Compare\VersionRenderer;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;

/**
 * Compares two versions of a page (the routes belong under the admin prefix, behind its login).
 */
class VersionCompareController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly VersionRenderer $renderer,
        private readonly HtmlDiffer $differ,
        private readonly string $contentSelector = 'main',
        private readonly ?LoggerInterface $logger = null,
        private readonly ?FieldComparer $fieldComparer = null,
        private readonly ?string $previewUrl = null,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws LogicException
     */
    #[Route('/{id}', name: 'HgabkaNodeBundle_version_compare', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function compare(Request $request, int $id): Response
    {
        $translation = $this->find($id);
        $current = VersionOrder::current($translation) ?? throw new NotFoundHttpException('The page has no version');
        [$from, $to] = VersionOrder::chronological(
            $this->version($translation, $request->query->getInt('from')) ?? $current,
            $this->version($translation, $request->query->getInt('to')) ?? $current,
        );
        $public = $translation->getPublicNodeVersion();

        return $this->render('@HgabkaNode/VersionCompare/compare.html.twig', [
            'translation' => $translation,
            'versions' => $this->em->getRepository(NodeVersion::class)->findBy(['nodeTranslation' => $translation], ['updated' => 'DESC']),
            // null when the fields could not be read
            'fieldChanges' => $this->fieldChanges($from, $to),
            // a headless frontend renders the pages, they cannot be shown here
            'visual' => !$this->previewUrl,
            // the editor of what was worked on last
            'editor' => $current->getId() === $translation->getDraftNodeVersion()?->getId() ? 'draft' : 'public',
            'from' => $from,
            'to' => $to,
            'revertible' => $from->getId() !== $public?->getId() && $from->getId() !== $translation->getDraftNodeVersion()?->getId(),
        ]);
    }

    /**
     * The page with the differences marked: the content of the frame of the comparison.
     *
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws LogicException
     */
    #[Route('/{id}/result', name: 'HgabkaNodeBundle_version_compare_result', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function result(Request $request, int $id): Response
    {
        $translation = $this->find($id);
        $from = $this->version($translation, $request->query->getInt('from'));
        $to = $this->version($translation, $request->query->getInt('to'));
        if (null === $from || null === $to) {
            throw new NotFoundHttpException('The page has no such version');
        }

        try {
            $html = $this->differ->compare(
                $this->renderer->render($request, $translation, $from),
                $this->renderer->render($request, $translation, $to),
                $this->contentSelector,
            )->html;
            $status = Response::HTTP_OK;
        } catch (Throwable $exception) {
            $this->logger?->error('The versions of a page could not be compared.', ['exception' => $exception]);
            $html = $this->renderView('@HgabkaNode/VersionCompare/error.html.twig');
            $status = Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        $response = new Response($html, $status);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        // nothing of the page runs on the admin's side
        $response->headers->set('Content-Security-Policy', "script-src 'none'; frame-ancestors 'self'");
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }

    /**
     * @return null|list<FieldChange>
     */
    private function fieldChanges(NodeVersion $from, NodeVersion $to): ?array
    {
        try {
            $old = $from->getRef($this->em);
            $new = $to->getRef($this->em);

            return null === $old || null === $new ? null : $this->fieldComparer?->compare($old, $new);
        } catch (Throwable $e) {
            $this->logger?->error('The fields of the versions could not be compared', ['exception' => $e]);

            return null;
        }
    }

    private function version(NodeTranslation $translation, int $id): ?NodeVersion
    {
        $version = $id ? $this->em->getRepository(NodeVersion::class)->find($id) : null;

        return null !== $version && $version->getNodeTranslation()?->getId() === $translation->getId() ? $version : null;
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws LogicException
     */
    private function find(int $id): NodeTranslation
    {
        $translation = $this->em->getRepository(NodeTranslation::class)->find($id);
        if (null === $translation) {
            throw new NotFoundHttpException('No such page.');
        }
        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $translation->getNode());

        return $translation;
    }
}

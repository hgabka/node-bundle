<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\PreviewLink;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

use function in_array;

/**
 * The admin side of the preview (the routes belong under the admin prefix, behind its login).
 */
class PreviewController extends AbstractController
{
    /** the choices of a shareable link, in days */
    private const array SHARE_DAYS = [1, 7, 30];

    private const int EDITOR_LIFETIME = 3600;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PreviewLink $previewLink,
        private readonly ?string $frontendPreviewUrl = null,
    ) {
    }

    /**
     * Opens the preview for the editor.
     *
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws LogicException
     */
    #[Route('/{id}', name: 'HgabkaNodeBundle_preview', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function open(Request $request, int $id): RedirectResponse
    {
        $translation = $this->find($id, PermissionMap::PERMISSION_VIEW);
        $version = $request->query->getInt('version') ?: null;

        return new RedirectResponse($this->link($translation, self::EDITOR_LIFETIME, $version));
    }

    /**
     * A link to show the current draft to somebody without a login. Only for those who may edit the page.
     *
     * @throws BadRequestException
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws LogicException
     */
    #[Route('/{id}/share', name: 'HgabkaNodeBundle_preview_share', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function share(Request $request, int $id): Response
    {
        $translation = $this->find($id, PermissionMap::PERMISSION_EDIT);
        $days = $request->query->getInt('days', 7);
        if (!in_array($days, self::SHARE_DAYS, true)) {
            $days = 7;
        }

        $draft = $translation->getNodeVersion(NodeVersion::DRAFT_VERSION);

        return $this->render('@HgabkaNode/Preview/share.html.twig', [
            'translation' => $translation,
            'days' => $days,
            'choices' => self::SHARE_DAYS,
            'link' => $this->link($translation, $days * 86400, $draft?->getId()),
            'expires' => time() + $days * 86400,
        ]);
    }

    /**
     * The headless frontend shows the preview if it is configured, the Symfony site otherwise.
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws LogicException
     */
    private function link(NodeTranslation $translation, int $lifetime, ?int $version): string
    {
        if (null !== $this->frontendPreviewUrl && '' !== $this->frontendPreviewUrl) {
            return $this->previewLink->generateFrontendUrl($this->frontendPreviewUrl, $translation, $lifetime, $version);
        }

        return $this->previewLink->generate($translation, $lifetime, $version);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     */
    private function find(int $id, string $permission): NodeTranslation
    {
        $translation = $this->em->getRepository(NodeTranslation::class)->find($id);
        if (null === $translation) {
            throw new NotFoundHttpException('No such page.');
        }
        $this->denyAccessUnlessGranted($permission, $translation->getNode());

        return $translation;
    }
}

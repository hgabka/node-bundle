<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\DBAL\Exception;
use Hgabka\NodeBundle\Helper\URLHelper;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Class UrlReplaceController.
 */
readonly class UrlReplaceController
{
    public function __construct(private URLHelper $urlHelper)
    {
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    #[Route('/replace', name: 'HgabkaNodeBundle_urlchooser_replace', condition: 'request.isXmlHttpRequest()')]
    public function replaceURLAction(Request $request): JsonResponse
    {
        $response = new JsonResponse();

        $response->setData(['text' => $this->urlHelper->replaceUrl(RequestHelper::get($request, 'text'))]);

        return $response;
    }
}

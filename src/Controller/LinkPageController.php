<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\DBAL\Exception;
use Hgabka\NodeBundle\Entity\Pages\LinkPage;
use Hgabka\NodeBundle\Helper\URLHelper;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class LinkPageController extends AbstractController
{
    /**
     * LinkPageController constructor.
     */
    public function __construct(protected URLHelper $urlHelper)
    {
    }

    /**
     * @throws Exception
     * @throws NotFoundHttpException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function service(Request $request): RedirectResponse
    {
        $page = $request->attributes->get('_entity');

        if ($page instanceof LinkPage) {
            return $this->redirect($this->urlHelper->replaceUrl($page->getRemoteUrl()));
        }

        throw $this->createNotFoundException();
    }
}

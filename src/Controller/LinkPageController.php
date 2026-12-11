<?php

namespace Hgabka\NodeBundle\Controller;

use Hgabka\NodeBundle\Entity\Pages\LinkPage;
use Hgabka\NodeBundle\Helper\URLHelper;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class LinkPageController extends AbstractController
{
    /**
     * LinkPageController constructor.
     */
    public function __construct(protected URLHelper $urlHelper)
    {
    }

    public function service(Request $request): RedirectResponse
    {
        $page = $request->attributes->get('_entity');

        if ($page instanceof LinkPage) {
            return $this->redirect($this->urlHelper->replaceUrl($page->getRemoteUrl()));
        }

        throw $this->createNotFoundException();
    }
}

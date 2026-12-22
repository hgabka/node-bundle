<?php

namespace Hgabka\NodeBundle\Controller;

use Hgabka\NodeBundle\Admin\NodeAdmin;
use Hgabka\NodeBundle\ContentCheck\ContentChecker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class ContentCheckController extends AbstractController
{
    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ParameterNotFoundException
     */
    #[Route('/content-check', name: 'HgabkaNodeBundle_content_check', methods: ['GET'])]
    public function list(ContentChecker $checker, #[Autowire(service: 'hgabka_node.admin.node')] NodeAdmin $admin): Response
    {
        $admin->checkAccess('list');

        return $this->render('@HgabkaNode/ContentCheck/list.html.twig', ['pages' => $checker->check()]);
    }
}

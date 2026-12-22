<?php

namespace Hgabka\NodeBundle\Controller;

use Hgabka\NodeBundle\Admin\NodeAdmin;
use Hgabka\NodeBundle\LinkCheck\BrokenLinkFinder;
use Psr\Cache\InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class BrokenLinkController extends AbstractController
{
    /**
     * @throws InvalidArgumentException
     * @throws \InvalidArgumentException
     */
    #[Route('/broken-links', name: 'HgabkaNodeBundle_broken_links', methods: ['GET'])]
    public function list(BrokenLinkFinder $finder, #[Autowire(service: 'hgabka_node.admin.node')] NodeAdmin $admin): Response
    {
        $admin->checkAccess('list');

        return $this->render('@HgabkaNode/BrokenLink/list.html.twig', [
            'links' => $finder->find(),
            'external_checked_at' => $finder->getExternalCheckDate(),
        ]);
    }
}

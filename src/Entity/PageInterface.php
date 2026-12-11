<?php

namespace Hgabka\NodeBundle\Entity;

use Hgabka\NodeBundle\Helper\RenderContext;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The Page Interface.
 */
interface PageInterface extends HasNodeInterface
{
    /**
     * @param RenderContext $context The Render context
     *
     * @return RedirectResponse|void
     */
    /**
     * @param ServiceLocator<object> $container
     *
     * @return null|RedirectResponse|void
     */
    public function service(ServiceLocator $container, Request $request, RenderContext $context);
}

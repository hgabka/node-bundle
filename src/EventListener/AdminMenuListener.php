<?php

namespace Hgabka\NodeBundle\EventListener;

use Hgabka\NodeBundle\Admin\NodeAdmin;
use InvalidArgumentException;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;

/**
 * The checks of the content in the group of the pages.
 */
readonly class AdminMenuListener
{
    public function __construct(private NodeAdmin $nodeAdmin)
    {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function addMenuItems(ConfigureMenuEvent $event): void
    {
        $group = $event->getMenu()->getChild('hg_node.group');
        if (null === $group || !$this->nodeAdmin->hasAccess('list')) {
            return;
        }

        $items = [
            'hg_node.broken_links.title' => ['HgabkaNodeBundle_broken_links', 'fa fa-chain-broken'],
            'hg_node.content_check.title' => ['HgabkaNodeBundle_content_check', 'fa fa-check-square-o'],
        ];
        if ($this->nodeAdmin->hasAccess('delete')) {
            $items['hg_node.trash.title'] = ['HgabkaNodeBundle_trash', 'fa fa-trash'];
        }
        foreach ($items as $label => [$route, $icon]) {
            $group->addChild($label, ['route' => $route, 'label' => $label])
                ->setExtra('icon', sprintf('<i class="%s"></i>', $icon))
                ->setExtra('translation_domain', 'messages');
        }
    }
}

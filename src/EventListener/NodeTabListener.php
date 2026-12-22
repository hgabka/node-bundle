<?php

namespace Hgabka\NodeBundle\EventListener;

use Hgabka\NodeBundle\Entity\PageTabInterface;
use Hgabka\NodeBundle\Event\AdaptFormEvent;
use Hgabka\UtilsBundle\Helper\FormWidgets\FormWidget;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\Tab;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\TabPane;
use LogicException;

use function array_key_exists;

/**
 * Adds the tabs of the pages implementing PageTabInterface to the node edit screen.
 */
readonly class NodeTabListener
{
    /**
     * @throws LogicException when the internal name of a tab is already used on the edit screen
     */
    public function adaptForm(AdaptFormEvent $event): void
    {
        $page = $event->getPage();
        if (!$page instanceof PageTabInterface) {
            return;
        }

        $tabPane = $event->getTabPane();
        $usedNames = $this->getFormNames($tabPane);

        foreach ($page->getTabs() as $pageTab) {
            // the sub forms share one form: a second one with the same name would silently replace the first
            if (array_key_exists($pageTab->internalName, $usedNames)) {
                throw new LogicException(sprintf('The tab name "%s" of "%s" is already used on the edit screen.', $pageTab->internalName, $page::class));
            }
            $usedNames[$pageTab->internalName] = true;

            $widget = new FormWidget();
            $widget->addType($pageTab->internalName, $pageTab->formTypeClass, $page);

            $tab = new Tab($pageTab->title, $widget);
            $tab->setIdentifier($pageTab->internalName);
            $tabPane->addTab($tab, $pageTab->position);
        }
    }

    /**
     * @return array<string, mixed> the names of the sub forms of the tabs, as keys
     */
    private function getFormNames(TabPane $tabPane): array
    {
        $names = [];
        foreach ($tabPane->getTabs() as $tab) {
            // The other widgets (permissions, page parts) do not list their sub forms here,
            // and getTypes() fails on those not calling the parent constructor.
            if ($tab instanceof Tab && FormWidget::class === $tab->getWidget()::class) {
                $names += $tab->getWidget()->getTypes();
            }
        }

        return $names;
    }
}

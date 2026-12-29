<?php

namespace Hgabka\NodeBundle\Tests\EventListener;

use Hgabka\NodeBundle\Entity\PageTabInterface;
use Hgabka\NodeBundle\Event\AdaptFormEvent;
use Hgabka\NodeBundle\EventListener\NodeTabListener;
use Hgabka\NodeBundle\ValueObject\PageTab;
use Hgabka\UtilsBundle\Helper\FormWidgets\FormWidget;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\Tab;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\TabPane;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * @coversNothing
 */
class NodeTabListenerTest extends TestCase
{
    public function testTheTabsOfThePageAreAddedAtTheirPosition(): void
    {
        $tabPane = $this->tabPane();
        $page = $this->page(
            new PageTab('extra', 'Extra', TextType::class),
            new PageTab('hero', 'Hero', TextType::class, 1),
        );

        new NodeTabListener()->adaptForm(new AdaptFormEvent(new Request(), $tabPane, $page));

        self::assertSame(['Properties', 'Hero', 'Menu', 'Extra'], $this->titles($tabPane));
        $hero = $tabPane->getTabByPosition(1);
        self::assertInstanceOf(Tab::class, $hero);
        self::assertSame('hero', $hero->getIdentifier());
        self::assertSame(['hero' => TextType::class], $hero->getWidget()->getTypes());
        self::assertSame(['hero' => $page], $hero->getWidget()->getData());
    }

    public function testOtherPagesGetNoTabs(): void
    {
        $tabPane = $this->tabPane();

        new NodeTabListener()->adaptForm(new AdaptFormEvent(new Request(), $tabPane, new stdClass()));

        self::assertSame(['Properties', 'Menu'], $this->titles($tabPane));
    }

    public function testWidgetsWithoutSubFormListAreSkipped(): void
    {
        $tabPane = $this->tabPane();
        // like PermissionsFormWidget, which does not call the parent constructor
        $tabPane->addTab(new Tab('Permissions', new class extends FormWidget {
            public function __construct()
            {
            }
        }));

        new NodeTabListener()->adaptForm(new AdaptFormEvent(new Request(), $tabPane, $this->page(new PageTab('hero', 'Hero', TextType::class))));

        self::assertSame(['Properties', 'Menu', 'Permissions', 'Hero'], $this->titles($tabPane));
    }

    public function testAUsedFormNameIsRefused(): void
    {
        $this->expectException(LogicException::class);

        new NodeTabListener()->adaptForm(new AdaptFormEvent(new Request(), $this->tabPane(), $this->page(new PageTab('main', 'Mine', TextType::class))));
    }

    private function tabPane(): TabPane
    {
        $tabPane = new TabPane('node', new Request(), $this->createStub(FormFactoryInterface::class));
        foreach (['main' => 'Properties', 'menunode' => 'Menu'] as $name => $title) {
            $widget = new FormWidget();
            $widget->addType($name, TextType::class);
            $tabPane->addTab(new Tab($title, $widget));
        }

        return $tabPane;
    }

    private function page(PageTab ...$tabs): PageTabInterface
    {
        $page = $this->createStub(PageTabInterface::class);
        $page->method('getTabs')->willReturn($tabs);

        return $page;
    }

    /** @return list<string> */
    private function titles(TabPane $tabPane): array
    {
        return array_values(array_map(static fn (Tab $tab): string => (string) $tab->getTitle(), $tabPane->getTabs()));
    }
}

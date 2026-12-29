<?php

namespace Hgabka\NodeBundle\Tests\DataCollector;

use Hgabka\NodeBundle\DataCollector\NodeDataCollector;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Tests\Fixtures\ContentPage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @coversNothing
 */
class NodeDataCollectorTest extends TestCase
{
    public function testThePageOfTheRequestIsCollected(): void
    {
        $node = $this->createStub(Node::class);
        $node->method('getId')->willReturn(7);
        $node->method('getInternalName')->willReturn('contact');
        $nodeTranslation = $this->createStub(NodeTranslation::class);
        $nodeTranslation->method('getNode')->willReturn($node);
        $nodeTranslation->method('getTitle')->willReturn('Kapcsolat');
        $nodeTranslation->method('getLang')->willReturn('hu');
        $nodeTranslation->method('isOnline')->willReturn(true);

        $collector = $this->collector();
        $collector->collect(new Request(attributes: ['_nodeTranslation' => $nodeTranslation, '_entity' => new ContentPage()]), new Response());
        // the profiler stores the collectors serialized
        $collector = unserialize(serialize($collector));

        $data = $collector->getNode();
        self::assertSame(7, $data['nodeId']);
        self::assertSame('Kapcsolat', $data['title']);
        self::assertSame('contact', $data['internalName']);
        self::assertSame(ContentPage::class, $data['class']);
        self::assertSame('HgabkaNodeBundle_nodes_edit?id=7&nodeLocale=hu', $data['editUrl']);
    }

    public function testOtherRequestsHaveNoNode(): void
    {
        $collector = $this->collector();
        $collector->collect(new Request(), new Response());

        self::assertSame([], $collector->getNode());
    }

    private function collector(): NodeDataCollector
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => $route . '?' . http_build_query($parameters));

        return new NodeDataCollector($urlGenerator);
    }
}

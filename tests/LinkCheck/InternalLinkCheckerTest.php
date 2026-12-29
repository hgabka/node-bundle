<?php

namespace Hgabka\NodeBundle\Tests\LinkCheck;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\LinkCheck\InternalLinkChecker;
use Hgabka\NodeBundle\LinkCheck\LinkProblem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * @coversNothing
 */
class InternalLinkCheckerTest extends TestCase
{
    public function testAPageLink(): void
    {
        $this->assertNull($this->checker($this->translation(true))->check('[NT1]'));
        $this->assertSame(LinkProblem::Offline, $this->checker($this->translation(false))->check('[hu:NT1]'));
        $this->assertSame(LinkProblem::Deleted, $this->checker($this->translation(true, true))->check('[NT1]'));
        $this->assertSame(LinkProblem::Missing, $this->checker(null)->check('[NT1]'));
    }

    public function testAnAddressOfAPage(): void
    {
        $slug = ['_route' => '_slug', 'url' => 'about', '_locale' => 'hu'];

        $this->assertNull($this->checker($this->translation(true), $slug)->check('/hu/about?x=1#y'));
        $this->assertSame(LinkProblem::Missing, $this->checker(null, $slug)->check('/hu/about'));
    }

    public function testOtherAddresses(): void
    {
        $this->assertNull($this->checker(null, ['_route' => '_redirect_route_3'])->check('/old'));
        $this->assertSame(LinkProblem::Missing, $this->checker(null)->check('/nothing'));
        $this->assertSame(LinkProblem::Missing, $this->checker(null, ['_route' => 'anything'])->check('/uploads/media/gone.jpg'));
        $this->assertNull($this->checker(null)->check('/' . basename(__FILE__)));
    }

    private function translation(bool $online, bool $deleted = false): NodeTranslation
    {
        $node = $this->createStub(Node::class);
        $node->method('isDeleted')->willReturn($deleted);
        $translation = $this->createStub(NodeTranslation::class);
        $translation->method('isOnline')->willReturn($online);
        $translation->method('getNode')->willReturn($node);

        return $translation;
    }

    /**
     * @param null|array<string, string> $route what the router finds, null when nothing
     */
    private function checker(?NodeTranslation $translation, ?array $route = null): InternalLinkChecker
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn(array_filter([$translation]));
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($translation);
        $em->method('getRepository')->willReturn($repository);

        $router = $this->createStub(RouterInterface::class);
        if (null === $route) {
            $router->method('match')->willThrowException(new ResourceNotFoundException());
        } else {
            $router->method('match')->willReturn($route);
        }

        return new InternalLinkChecker($em, $router, __DIR__);
    }
}
